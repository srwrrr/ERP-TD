<?php

namespace App\Quality;

use App\Models\AuditLog;
use App\Models\Item;
use App\Models\ItemPriceChange;
use App\Models\User;
use App\Services\ApprovalService;
use Illuminate\Support\Facades\DB;

/**
 * Sensitive changes (FR-Q7, FR-Q8; fixes Sors weakness IP-3).
 *
 *  - Every change to a price or the status needs a written reason, stored with the change in item history.
 *  - A selling-price change bigger than config('quality.price_approval_percent') is not applied on save. It waits
 *    as an ItemPriceChange until someone other than the requester approves it, through the shared approval engine.
 *
 * Both apply only in Item Quality mode (publish gate on). The Sors baseline lets any price change through silently.
 */
class PriceChangeGate
{
    public const ACTION = 'item.price_change';

    public function __construct(private ApprovalService $approvals, private QualityChecker $checker) {}

    public static function enabled(): bool
    {
        return ReviewWorkflow::enabled();
    }

    /** Sensitive fields whose value differs between the item and the submitted form. */
    public function changedSensitiveFields(Item $item, array $data): array
    {
        return array_values(array_filter(Item::SENSITIVE, function ($field) use ($item, $data) {
            if (! array_key_exists($field, $data)) {
                return false;
            }
            $old = $item->getAttribute($field);
            $new = $data[$field];

            return $field === 'status' ? $old !== $new : $this->money($old) !== $this->money($new);
        }));
    }

    /** True when going from $old to $new needs a second person. A first price (from 0) does not. */
    public function needsApproval(mixed $old, mixed $new): bool
    {
        $limit = config('quality.price_approval_percent');
        $old = (float) $old;
        if (! self::enabled() || $limit === null || $limit === '' || $old <= 0) {
            return false;
        }

        return abs((float) $new - $old) / $old * 100 > (float) $limit;
    }

    /** Park a selling-price change for approval. Replaces any earlier pending change for the item. */
    public function request(Item $item, float $newPrice, string $reason, User $user): ItemPriceChange
    {
        return DB::transaction(function () use ($item, $newPrice, $reason, $user) {
            foreach ($this->pendingQuery($item)->get() as $old) {
                $old->update(['status' => 'cancelled']);
                $old->approval?->update(['status' => 'cancelled', 'comment' => 'Replaced by a newer price change']);
            }
            $approval = $this->approvals->request($item, self::ACTION, $newPrice, $user);

            return ItemPriceChange::create([
                'item_id' => $item->id, 'approval_request_id' => $approval->id, 'old_price' => $item->selling_price,
                'new_price' => $newPrice, 'reason' => $reason, 'requested_by' => $user->id,
            ]);
        });
    }

    public function approve(ItemPriceChange $change, User $user): void
    {
        $this->decide($change, $user, function () use ($change, $user) {
            $this->approvals->approve($change->approval, $user);
            $change->update(['status' => 'approved']);

            $item = $change->item;
            $item->changeReason = mb_substr("{$change->reason} (requested by {$change->requester?->name}, approved by {$user->name})", 0, 255);
            $item->update(['selling_price' => $change->new_price]);
        });
        $this->checker->check($change->item->fresh(), $user->id); // the new price may break a rule (and the gate)
    }

    public function reject(ItemPriceChange $change, User $user, string $comment): void
    {
        if (trim($comment) === '') {
            throw new InvalidTransition('Say why the price change is rejected.');
        }
        $this->decide($change, $user, function () use ($change, $user, $comment) {
            $this->approvals->reject($change->approval, $user, mb_substr($comment, 0, 255));
            $change->update(['status' => 'rejected']);
            AuditLog::record('item.price_change_rejected', $change->item, "Rejected price change for {$change->item->sku}", [
                'old' => $change->old_price, 'new' => $change->new_price,
            ]);
        });
    }

    public function pending(Item $item): ?ItemPriceChange
    {
        return $this->pendingQuery($item)->with('requester:id,name')->latest('id')->first();
    }

    public function blockReason(ItemPriceChange $change, User $user): ?string
    {
        if ($change->status !== 'pending') {
            return 'This price change has already been decided.';
        }

        return $this->approvals->blockReason($user, $change->approval);
    }

    private function decide(ItemPriceChange $change, User $user, \Closure $apply): void
    {
        if ($reason = $this->blockReason($change, $user)) {
            throw new InvalidTransition($reason);
        }
        DB::transaction($apply);
    }

    private function pendingQuery(Item $item)
    {
        return ItemPriceChange::where('item_id', $item->id)->where('status', 'pending');
    }

    private function money(mixed $v): ?string
    {
        return $v === null || $v === '' ? null : number_format((float) $v, 2, '.', '');
    }
}
