<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function dailyAttendance(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'wali_kelas', 'sekretaris_kelas']), 403);
        $data = $request->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from', 'class_id' => 'nullable|uuid|exists:classes,id', 'export' => 'nullable|in:csv']);
        $classIds = $request->user()->hasRole('admin') ? null : $this->assignedClassIds($request);
        if (isset($data['class_id'])) {
            abort_unless($classIds === null || in_array($data['class_id'], $classIds, true), 403);
            $classIds = [$data['class_id']];
        }
        $query = DB::table('daily_attendances')->join('students', 'students.id', '=', 'daily_attendances.student_id')->select('daily_attendances.date', 'daily_attendances.class_id', 'daily_attendances.status', DB::raw('COUNT(*) as total'))->whereBetween('date', [$data['from'], $data['to']]);
        if ($classIds !== null) {
            $query->whereIn('daily_attendances.class_id', $classIds);
        }
        if (($data['export'] ?? null) === 'csv') {
            $rows = $query->groupBy('daily_attendances.date', 'daily_attendances.class_id', 'daily_attendances.status')->orderBy('daily_attendances.date')->get();

            return response()->streamDownload(function () use ($rows): void {
                $output = fopen('php://output', 'w');
                fputcsv($output, ['date', 'class_id', 'status', 'total']);
                foreach ($rows as $row) {
                    fputcsv($output, [$row->date, $row->class_id, $row->status, $row->total]);
                }
                fclose($output);
            }, 'sisko-attendance.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        $rows = $query->groupBy('daily_attendances.date', 'daily_attendances.class_id', 'daily_attendances.status')->orderBy('daily_attendances.date')->get();

        return response()->json(['success' => true, 'message' => 'Rekap presensi harian', 'data' => $rows, 'meta' => ['from' => $data['from'], 'to' => $data['to']]]);
    }

    public function classActivity(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'wali_kelas']), 403);
        $data = $request->validate(['class_id' => 'required|uuid|exists:classes,id', 'from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);
        if (! $request->user()->hasRole('admin')) {
            abort_unless(in_array($data['class_id'], $this->assignedClassIds($request, 'wali_kelas'), true), 403);
        }
        $sessions = DB::table('teaching_sessions')->where('class_id', $data['class_id'])->whereBetween('session_date', [$data['from'], $data['to']]);

        return response()->json(['success' => true, 'message' => 'Aktivitas kelas', 'data' => [
            'attendance' => DB::table('daily_attendances')->where('class_id', $data['class_id'])->whereBetween('date', [$data['from'], $data['to']])->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->get(),
            'sessions' => (clone $sessions)->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->get(),
            'journals' => DB::table('teaching_journals')->join('teaching_sessions', 'teaching_sessions.id', '=', 'teaching_journals.teaching_session_id')->where('teaching_sessions.class_id', $data['class_id'])->whereBetween('teaching_sessions.session_date', [$data['from'], $data['to']])->count(),
            'assignments' => DB::table('assignments')->join('teaching_sessions', 'teaching_sessions.id', '=', 'assignments.teaching_session_id')->where('teaching_sessions.class_id', $data['class_id'])->whereBetween('teaching_sessions.session_date', [$data['from'], $data['to']])->count(),
            'violations' => DB::table('violations')->join('class_members', 'class_members.student_id', '=', 'violations.student_id')->where('class_members.class_id', $data['class_id'])->whereBetween('occurred_at', [$data['from'].' 00:00:00', $data['to'].' 23:59:59'])->distinct('violations.id')->count('violations.id'),
        ], 'meta' => ['from' => $data['from'], 'to' => $data['to']]]);
    }

    public function teacherAttendance(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'guru']), 403);
        $data = $request->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);
        $query = DB::table('teacher_attendances')->join('teaching_sessions', 'teaching_sessions.id', '=', 'teacher_attendances.teaching_session_id')->join('teachers', 'teachers.id', '=', 'teacher_attendances.teacher_id')->select('teacher_attendances.*', 'teachers.name as teacher_name', 'teaching_sessions.session_date');
        if (! $request->user()->hasRole('admin')) {
            $query->where('teacher_attendances.teacher_id', DB::table('teachers')->where('user_id', $request->user()->id)->value('id'));
        }

        return response()->json(['success' => true, 'message' => 'Rekap kehadiran guru', 'data' => $query->whereBetween('teaching_sessions.session_date', [$data['from'], $data['to']])->orderBy('session_date')->paginate(50)]);
    }

    private function assignedClassIds(Request $request, ?string $role = null): array
    {
        $roles = $role ? [$role] : array_values(array_intersect(['wali_kelas', 'sekretaris_kelas'], $request->user()->roles()->pluck('name')->all()));

        return DB::table('class_assignments')->where('user_id', $request->user()->id)->whereIn('role', $roles)->where('starts_on', '<=', today())->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->pluck('class_id')->all();
    }
}
