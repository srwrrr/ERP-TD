<?php

namespace App\Http\Controllers\Modules\Acl;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $logs = AuditLog::query()
            ->with('user:id,name')
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('description', 'ilike', "%{$s}%")->orWhere('event', 'ilike', "%{$s}%")))
            ->when($request->input('event'), fn ($q, $e) => $q->where('event', 'like', $e.'%'))
            ->when($request->input('user_id'), fn ($q, $u) => $q->where('user_id', $u))
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return Inertia::render('acl/audit/Index', [
            'logs' => $logs->through(fn (AuditLog $l) => [
                'id' => $l->id, 'event' => $l->event, 'description' => $l->description,
                'subject' => $l->subject_type ? "{$l->subject_type} #{$l->subject_id}" : null,
                'properties' => $l->properties, 'ip' => $l->ip_address,
                'user' => $l->user?->name, 'at' => $l->created_at->toIso8601String(),
            ]),
            'events' => AuditLog::query()->selectRaw("split_part(event, '.', 1) as group_name")->distinct()->pluck('group_name'),
            'filters' => $request->only('search', 'event', 'user_id'),
        ]);
    }
}
