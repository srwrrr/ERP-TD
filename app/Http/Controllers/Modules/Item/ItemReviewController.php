<?php

namespace App\Http\Controllers\Modules\Item;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemPriceChange;
use App\Quality\InvalidTransition;
use App\Quality\PriceChangeGate;
use App\Quality\ReviewWorkflow;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Review and publishing actions on the item page (FR-Q6, FR-Q7). */
class ItemReviewController extends Controller
{
    public function __construct(private ReviewWorkflow $review) {}

    public function submit(Request $request, Item $item): RedirectResponse
    {
        return $this->attempt(fn () => $this->review->submit($item, $request->user()), 'Sent for review. Someone who has not edited the item must approve it.');
    }

    public function approve(Request $request, Item $item): RedirectResponse
    {
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:255']]);

        return $this->attempt(fn () => $this->review->approve($item, $request->user(), $data['comment'] ?? null),
            $item->available_in_ecommerce ? 'Approved and published.' : 'Approved. Mark it "Available online" to publish.');
    }

    public function publishDirect(Request $request, Item $item): RedirectResponse
    {
        return $this->attempt(fn () => $this->review->publishDirectly($item, $request->user()),
            $item->available_in_ecommerce ? 'Published.' : 'Approved. Mark it "Available online" to publish.');
    }

    public function requestChanges(Request $request, Item $item): RedirectResponse
    {
        $data = $request->validate(['comment' => ['required', 'string', 'max:255']], ['comment.required' => 'Say what needs to change.']);

        return $this->attempt(fn () => $this->review->requestChanges($item, $request->user(), $data['comment']), 'Sent back for changes.');
    }

    public function publish(Item $item): RedirectResponse
    {
        return $this->attempt(fn () => $this->review->publish($item), 'Published.');
    }

    public function unpublish(Item $item): RedirectResponse
    {
        return $this->attempt(fn () => $this->review->unpublish($item, 'taken down by hand'), 'Taken off the website.');
    }

    public function approvePrice(Request $request, Item $item, ItemPriceChange $change, PriceChangeGate $prices): RedirectResponse
    {
        abort_unless($change->item_id === $item->id, 404);

        return $this->attempt(fn () => $prices->approve($change, $request->user()), 'Price change approved and applied.');
    }

    public function rejectPrice(Request $request, Item $item, ItemPriceChange $change, PriceChangeGate $prices): RedirectResponse
    {
        abort_unless($change->item_id === $item->id, 404);
        $data = $request->validate(['comment' => ['required', 'string', 'max:255']], ['comment.required' => 'Say why the price change is rejected.']);

        return $this->attempt(fn () => $prices->reject($change, $request->user(), $data['comment']), 'Price change rejected. The old price stays.');
    }

    private function attempt(Closure $action, string $done): RedirectResponse
    {
        try {
            $action();
        } catch (InvalidTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $done);
    }
}
