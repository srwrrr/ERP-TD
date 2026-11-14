<?php

namespace App\Http\Controllers\Modules\Pos;

use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Models\PosSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Closed sessions grouped by day and outlet, with takings per payment method and cash variance. */
class EndOfDayController extends Controller
{
    public function index(Request $request): Response
    {
        $ids = $request->user()->accessibleWarehouseIds();
        $from = $request->input('from', now()->subDays(14)->toDateString());
        $to = $request->input('to', today()->toDateString());

        $sessions = PosSession::query()->with(['counter.outlet:id,name,warehouse_id', 'user:id,name'])
            ->where('status', 'closed')->whereDate('closed_at', '>=', $from)->whereDate('closed_at', '<=', $to)
            ->whereHas('counter.outlet', fn ($q) => $q->when($ids !== null, fn ($w) => $w->whereIn('warehouse_id', $ids))
                ->when($request->input('outlet_id'), fn ($w, $o) => $w->where('outlets.id', $o)))
            ->orderByDesc('closed_at')->get();

        $byMethod = DB::table('invoice_payments as p')->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->whereIn('i.pos_session_id', $sessions->pluck('id'))->where('i.status', 'approved')
            ->selectRaw('i.pos_session_id as sid, p.method, sum(p.amount) as total')->groupBy('i.pos_session_id', 'p.method')->get()
            ->groupBy('sid');

        $rows = $sessions->map(function (PosSession $s) use ($byMethod) {
            $m = ($byMethod[$s->id] ?? collect())->pluck('total', 'method');

            return [
                'id' => $s->id, 'session_number' => $s->session_number, 'date' => $s->closed_at->toDateString(), 'outlet' => $s->counter->outlet->name,
                'counter' => $s->counter->name, 'user' => $s->user->name, 'opening_cash' => $s->opening_cash,
                'cash' => (float) ($m['cash'] ?? 0), 'card' => (float) ($m['card'] ?? 0), 'mobile' => (float) ($m['mobile'] ?? 0),
                'sales' => (float) $m->sum(), 'expected_cash' => $s->expected_cash, 'closing_cash' => $s->closing_cash, 'variance' => (float) $s->variance,
            ];
        });

        return Inertia::render('pos/end-of-day/Index', [
            'rows' => $rows,
            'totals' => ['sales' => $rows->sum('sales'), 'cash' => $rows->sum('cash'), 'card' => $rows->sum('card'), 'mobile' => $rows->sum('mobile'), 'variance' => $rows->sum('variance')],
            'outlets' => Outlet::when($ids !== null, fn ($q) => $q->whereIn('warehouse_id', $ids))->orderBy('name')->get(['id', 'name']),
            'filters' => ['from' => $from, 'to' => $to, 'outlet_id' => $request->input('outlet_id')],
        ]);
    }
}
