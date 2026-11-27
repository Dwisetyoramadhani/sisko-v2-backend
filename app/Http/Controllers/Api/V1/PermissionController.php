<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PermissionRequest as PermissionRequestModel;
use App\Models\User;
use App\Notifications\SISKOUpdateNotification;
use App\Services\SchoolCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PermissionController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', PermissionRequestModel::class);
        $query = DB::table('permission_requests')->join('students', 'students.id', '=', 'permission_requests.student_id')->join('users as receiving_staff', 'receiving_staff.id', '=', 'permission_requests.receiving_staff_id')->leftJoin('users as verifier', 'verifier.id', '=', 'permission_requests.verified_by')->select('permission_requests.id', 'permission_requests.student_id', 'permission_requests.type', 'permission_requests.reason', 'permission_requests.submitter_name', 'permission_requests.submitter_relationship', 'receiving_staff.uuid as receiving_staff_uuid', 'permission_requests.received_at', 'permission_requests.starts_on', 'permission_requests.ends_on', 'permission_requests.school_days', 'permission_requests.status', 'verifier.uuid as verified_by_uuid', 'permission_requests.verified_at', 'permission_requests.rejection_reason', 'students.name as student_name', 'students.student_number');
        if (! $request->user()->hasAnyRole(['admin', 'petugas_piket'])) {
            $query->whereIn('permission_requests.student_id', $this->studentsForAssignedClasses($request));
        }
        if ($request->user()->hasRole('sekretaris_kelas') && ! $request->user()->hasRole('wali_kelas')) {
            $query->where('permission_requests.status', 'approved');
        }

        return response()->json(['success' => true, 'message' => 'Daftar izin', 'data' => $query->orderByDesc('received_at')->paginate(25)]);
    }

    public function store(Request $request, SchoolCalendar $calendar)
    {
        $this->authorize('create', PermissionRequestModel::class);
        $data = $request->validate(['student_id' => 'required|uuid|exists:students,id', 'type' => 'required|in:parent,medical', 'reason' => 'required|string|max:5000', 'document' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240', 'submitter_name' => 'required|string|max:255', 'submitter_relationship' => 'required|string|max:100', 'starts_on' => 'required|date', 'ends_on' => 'required|date|after_or_equal:starts_on']);
        $path = isset($data['document']) ? $data['document']->store('permissions', 'local') : null;
        $days = $calendar->countSchoolDays($data['starts_on'], $data['ends_on']);
        $id = (string) Str::uuid();
        DB::table('permission_requests')->insert(['id' => $id, 'student_id' => $data['student_id'], 'type' => $data['type'], 'reason' => $data['reason'], 'document_path' => $path, 'submitter_name' => $data['submitter_name'], 'submitter_relationship' => $data['submitter_relationship'], 'receiving_staff_id' => $request->user()->id, 'received_at' => now(), 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'school_days' => $days, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        AuditLog::record($request->user()->id, 'permission.received', 'permission_request', $id, null, ['student_id' => $data['student_id'], 'type' => $data['type'], 'status' => 'pending']);

        return response()->json(['success' => true, 'message' => 'Surat fisik dicatat; izin menunggu verifikasi petugas', 'data' => $this->safePermission($id)], 201);
    }

    public function verify(Request $request, string $id)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'petugas_piket']), 403);
        $data = $request->validate(['status' => 'required|in:approved,rejected', 'rejection_reason' => 'required_if:status,rejected|nullable|string|max:1000']);
        DB::transaction(function () use ($id, $data, $request) {
            $item = DB::table('permission_requests')->where('id', $id)->lockForUpdate()->first();
            abort_unless($item, 404);
            abort_if($item->status !== 'pending', 409, 'Permohonan sudah diverifikasi.');
            $this->authorize('verify', PermissionRequestModel::make((array) $item));
            DB::table('permission_requests')->where('id', $item->id)->update(['status' => $data['status'], 'verified_by' => $request->user()->id, 'verified_at' => now(), 'rejection_reason' => $data['rejection_reason'] ?? null, 'updated_at' => now()]);
            if ($data['status'] === 'approved') {
                $this->populatePermissionAttendance($item);
            }
            $classIds = DB::table('class_members')->where('student_id', $item->student_id)->where('starts_on', '<=', today())->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->pluck('class_id');
            $recipientIds = DB::table('class_assignments')->whereIn('class_id', $classIds)->where('role', 'wali_kelas')->where('starts_on', '<=', today())->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->pluck('user_id');
            Notification::send(User::query()->whereIn('id', $recipientIds)->get(), new SISKOUpdateNotification(['event' => 'permission.'.$data['status'], 'permission_id' => $item->id, 'student_id' => $item->student_id, 'status' => $data['status']]));
            AuditLog::record($request->user()->id, 'permission.'.$data['status'], 'permission_request', $item->id, ['status' => $item->status], ['status' => $data['status'], 'rejection_reason' => $data['rejection_reason'] ?? null]);
        });

        return response()->json(['success' => true, 'message' => 'Verifikasi izin tersimpan', 'data' => $this->safePermission($id)]);
    }

    public function document(Request $request, string $id)
    {
        $item = DB::table('permission_requests')->find($id);
        abort_unless($item && $item->document_path, 404);
        abort_unless(! $request->user()->hasRole('sekretaris_kelas') || $request->user()->hasRole('wali_kelas') || $item->status === 'approved', 403);
        $this->authorize('view', PermissionRequestModel::make((array) $item));
        $allowed = $request->user()->hasAnyRole(['admin', 'petugas_piket']) || ($request->user()->hasAnyRole(['wali_kelas', 'sekretaris_kelas']) && in_array($item->student_id, $this->studentsForAssignedClasses($request), true));
        abort_unless($allowed, 403);
        AuditLog::record($request->user()->id, 'permission.document_accessed', 'permission_request', $id);

        return Storage::disk('local')->download($item->document_path);
    }

    private function studentsForAssignedClasses(Request $request): array
    {
        $roles = array_values(array_intersect(['wali_kelas', 'sekretaris_kelas'], $request->user()->roles()->pluck('name')->all()));

        return DB::table('class_members')->join('class_assignments', 'class_assignments.class_id', '=', 'class_members.class_id')->where('class_assignments.user_id', $request->user()->id)->whereIn('class_assignments.role', $roles)->where('class_assignments.starts_on', '<=', today())->where(fn ($query) => $query->whereNull('class_assignments.ends_on')->orWhere('class_assignments.ends_on', '>=', today()))->where('class_members.starts_on', '<=', today())->where(fn ($query) => $query->whereNull('class_members.ends_on')->orWhere('class_members.ends_on', '>=', today()))->pluck('class_members.student_id')->all();
    }

    private function populatePermissionAttendance(object $permission): void
    {
        $holidayDates = DB::table('school_holidays')->whereBetween('date', [$permission->starts_on, $permission->ends_on])->pluck('date')->all();
        $holidays = array_fill_keys($holidayDates, true);
        $memberships = DB::table('class_members')->where('student_id', $permission->student_id)
            ->where('starts_on', '<=', $permission->ends_on)
            ->where(function ($query) use ($permission) {
                $query->whereNull('ends_on')->orWhere('ends_on', '>=', $permission->starts_on);
            })->get();

        for ($date = CarbonImmutable::parse($permission->starts_on); $date->lte(CarbonImmutable::parse($permission->ends_on)); $date = $date->addDay()) {
            if (! $date->isWeekday() || isset($holidays[$date->toDateString()])) {
                continue;
            }

            $membership = $memberships->first(fn ($row) => $row->starts_on <= $date->toDateString() && (! $row->ends_on || $row->ends_on >= $date->toDateString()));
            if (! $membership) {
                continue;
            }

            DB::table('daily_attendances')->insertOrIgnore([
                'id' => (string) Str::uuid(), 'student_id' => $permission->student_id, 'class_id' => $membership->class_id,
                'date' => $date->toDateString(), 'status' => 'permission', 'recorded_by' => $permission->receiving_staff_id,
                'permission_request_id' => $permission->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('daily_attendances')->where('student_id', $permission->student_id)->where('date', $date->toDateString())
                ->update(['class_id' => $membership->class_id, 'status' => 'permission', 'recorded_by' => $permission->receiving_staff_id, 'permission_request_id' => $permission->id, 'updated_at' => now()]);
        }
    }

    private function safePermission(string $id): object
    {
        return DB::table('permission_requests')->join('users as receiving_staff', 'receiving_staff.id', '=', 'permission_requests.receiving_staff_id')->leftJoin('users as verifier', 'verifier.id', '=', 'permission_requests.verified_by')->select('permission_requests.id', 'permission_requests.student_id', 'permission_requests.type', 'permission_requests.reason', 'permission_requests.submitter_name', 'permission_requests.submitter_relationship', 'receiving_staff.uuid as receiving_staff_uuid', 'permission_requests.received_at', 'permission_requests.starts_on', 'permission_requests.ends_on', 'permission_requests.school_days', 'permission_requests.status', 'verifier.uuid as verified_by_uuid', 'permission_requests.verified_at', 'permission_requests.rejection_reason')->where('permission_requests.id', $id)->firstOrFail();
    }
}
