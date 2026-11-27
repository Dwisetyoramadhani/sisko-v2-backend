<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PrivateFileController extends Controller
{
    public function assignment(Request $request, string $id)
    {
        $assignment = DB::table('assignments')->join('teaching_sessions', 'teaching_sessions.id', '=', 'assignments.teaching_session_id')->select('assignments.*', 'teaching_sessions.class_id', 'teaching_sessions.teacher_id')->where('assignments.id', $id)->first();
        abort_unless($assignment && $assignment->attachment_path, 404);
        abort_unless($this->canAccessClass($request, $assignment->class_id, $assignment->teacher_id), 403);
        AuditLog::record($request->user()->id, 'assignment.document_accessed', 'assignment', $id);

        return Storage::disk('local')->download($assignment->attachment_path);
    }

    public function violation(Request $request, string $id)
    {
        $item = DB::table('violations')->join('students', 'students.id', '=', 'violations.student_id')->select('violations.*')->where('violations.id', $id)->first();
        abort_unless($item && $item->evidence_path, 404);
        abort_unless($request->user()->hasAnyRole(['admin', 'petugas_piket']) || ($request->user()->hasRole('wali_kelas') && DB::table('class_members')->join('class_assignments', 'class_assignments.class_id', '=', 'class_members.class_id')->where('class_members.student_id', $item->student_id)->where('class_assignments.user_id', $request->user()->id)->where('class_assignments.role', 'wali_kelas')->where('class_assignments.starts_on', '<=', today())->where(fn ($query) => $query->whereNull('class_assignments.ends_on')->orWhere('class_assignments.ends_on', '>=', today()))->where('class_members.starts_on', '<=', today())->where(fn ($query) => $query->whereNull('class_members.ends_on')->orWhere('class_members.ends_on', '>=', today()))->exists()), 403);
        AuditLog::record($request->user()->id, 'violation.document_accessed', 'violation', $id);

        return Storage::disk('local')->download($item->evidence_path);
    }

    private function canAccessClass(Request $request, string $classId, string $teacherId): bool
    {
        if ($request->user()->hasRole('admin')) {
            return true;
        }
        if ($request->user()->hasRole('guru') && DB::table('teachers')->where('id', $teacherId)->where('user_id', $request->user()->id)->exists()) {
            return true;
        }

        return $request->user()->hasAnyRole(['sekretaris_kelas', 'wali_kelas']) && DB::table('class_assignments')->where('class_id', $classId)->where('user_id', $request->user()->id)->whereIn('role', array_values(array_intersect(['sekretaris_kelas', 'wali_kelas'], $request->user()->roles()->pluck('name')->all())))->where('starts_on', '<=', today())->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->exists();
    }
}
