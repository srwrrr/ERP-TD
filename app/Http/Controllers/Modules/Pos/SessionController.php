<?php

namespace App\Http\Controllers\Modules\Pos;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Counter;
use App\Models\InvoicePayment;
use App\Models\PosSession;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** A cashier opens a session on a counter with a starting float, sells, then closes it by counting the cash. */
class SessionController extends Controller
{
    public function index(Request $request): Response
    {
        $ids = $request->user()->accessibleWarehouseIds();
        $outletScope = fn ($q) => $q->when($ids !== null, fn ($w) => $w->whereIn('warehouse_id', $ids));

        $sessions = PosSession::query()->with(['counter.outlet:id,name', 'user:id,name'])
            ->whereHas('counter.outlet', $outletScope)
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('pos/sessions/Index', [
            'sessions' => $sessions->through(fn (PosSession $s) => [
                ...$s->only('id', 'session_number', 'status', 'opening_cash', 'expected_cash', 'closing_cash', 'variance'),
                'counter' => $s->counter->name, 'outlet' => $s->counter->outlet->name, 'user' => $s->user->name,
                'opened_at' => $s->opened_at?->toIso8601String(), 'closed_at' => $s->closed_at?->toIso8601String(),
                'cash_sales' => $s->status === 'open' ? $this->cashSales($s) : null,
                'mine' => $s->user_id === $request->user()->id,
            ]),
            'counters' => Counter::with('outlet:id,name')->where('is_active', true)->whereHas('outlet', fn ($q) => $outletScope($q->where('is_active', true)))->orderBy('outlet_id')->get()
                ->map(fn ($c) => ['id' => $c->id, 'name' => "{$c->outlet->name} — {$c->name}"]),
            'myOpenSession' => PosSession::where('user_id', $request->user()->id)->where('status', 'open')->value('id'),
            'can' => ['close' => $request->user()->hasPermission('pos.sessions.close'), 'terminal' => $request->user()->hasPermission('pos.terminal.view')],
            'filters' => $request->only('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['counter_id' => ['required', 'exists:counters,id'], 'opening_cash' => ['required', 'numeric', 'min:0']]);

        $ids = $request->user()->accessibleWarehouseIds();
        $counter = Counter::with('outlet')->findOrFail($data['counter_id']);
        if (! $counter->is_active || ! $counter->outlet->is_active || ($ids !== null && ! in_array($counter->outlet->warehouse_id, $ids, true))) {
            throw ValidationException::withMessages(['counter_id' => 'You cannot open this counter.']);
        }
        if (PosSession::where('counter_id', $counter->id)->where('status', 'open')->exists()) {
            throw ValidationException::withMessages(['counter_id' => 'This counter already has an open session.']);
        }
        if (PosSession::where('user_id', $request->user()->id)->where('status', 'open')->exists()) {
            throw ValidationException::withMessages(['counter_id' => 'You already have an open session. Close it first.']);
        }

        $session = PosSession::create([
            'session_number' => StockService::reference('SES', 'pos_sessions'), 'counter_id' => $counter->id,
            'user_id' => $request->user()->id, 'opening_cash' => $data['opening_cash'], 'opened_at' => now(),
        ]);
        AuditLog::record('pos.session.opened', $session, "Session {$session->session_number} opened", ['opening_cash' => $data['opening_cash']]);

        return to_route('pos.terminal')->with('success', "Session {$session->session_number} opened.");
    }

    public function close(Request $request, PosSession $session): RedirectResponse
    {
        if ($session->status !== 'open') {
            return back()->with('error', 'This session is already closed.');
        }

        $data = $request->validate(['closing_cash' => ['required', 'numeric', 'min:0'], 'close_notes' => ['nullable', 'string', 'max:500']]);

        $expected = round((float) $session->opening_cash + $this->cashSales($session), 2);
        $variance = round((float) $data['closing_cash'] - $expected, 2);

        $session->update([
            'status' => 'closed', 'closed_at' => now(), 'expected_cash' => $expected,
            'closing_cash' => $data['closing_cash'], 'variance' => $variance, 'close_notes' => $data['close_notes'] ?? null,
        ]);
        AuditLog::record('pos.session.closed', $session, "Session {$session->session_number} closed", ['expected' => $expected, 'counted' => $data['closing_cash'], 'variance' => $variance]);

        return back()->with('success', $variance == 0 ? 'Session closed. Cash matches.' : "Session closed with a variance of {$variance}.");
    }

    private function cashSales(PosSession $session): float
    {
        return (float) InvoicePayment::query()->where('method', 'cash')
            ->whereHas('invoice', fn ($q) => $q->where('pos_session_id', $session->id)->where('status', 'approved'))->sum('amount');
    }
}
