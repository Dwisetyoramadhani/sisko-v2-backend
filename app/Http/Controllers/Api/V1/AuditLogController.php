<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $filters = $request->validate([
            'action' => 'nullable|string|max:100',
            'resource_type' => 'nullable|string|max:100',
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
        ]);
        $query = DB::table('audit_logs')->leftJoin('users as actors', 'actors.id', '=', 'audit_logs.actor_id')
            ->select('audit_logs.id', 'actors.uuid as actor_uuid', 'audit_logs.action', 'audit_logs.resource_type', 'audit_logs.resource_id', 'audit_logs.old_values', 'audit_logs.new_values', 'audit_logs.reason', 'audit_logs.ip_address', 'audit_logs.created_at');
        if (isset($filters['action'])) {
            $query->where('audit_logs.action', $filters['action']);
        }
        if (isset($filters['resource_type'])) {
            $query->where('audit_logs.resource_type', $filters['resource_type']);
        }
        if (isset($filters['from'])) {
            $query->whereDate('audit_logs.created_at', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->whereDate('audit_logs.created_at', '<=', $filters['to']);
        }

        return response()->json(['success' => true, 'message' => 'Audit log', 'data' => $query->orderByDesc('audit_logs.id')->paginate(50)]);
    }
}
