<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreateScheduleRequest;
use App\Models\AuditLog;
use App\Models\Schedule;
use App\Models\TeachingSession;
use App\Models\User;
use App\Notifications\SISKOUpdateNotification;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class OperationsController extends Controller
{
    public function schedules(Request $request)
    {
        $this->authorize('viewAny', Schedule::class);
        $query = DB::table('schedules');
        if (! $request->user()->hasRole('admin')) {
            if ($request->user()->hasRole('guru')) {
                $teacherId = DB::table('teachers')->where('user_id', $request->user()->id)->value('id');
                $classIds = $this->assignedClassIds($request);
                $query->where(function ($scoped) use ($teacherId, $classIds) {
                    $scoped->where('teacher_id', $teacherId);
                    if ($classIds !== []) {
                        $scoped->orWhereIn('class_id', $classIds);
                    }
                });
            } else {
                $query->whereIn('class_id', $this->assignedClassIds($request));
            }
        }

        return $this->ok($query->orderBy('weekday')->orderBy('starts_at')->paginate(50), 'Jadwal');
    }

    public function createSchedule(CreateScheduleRequest $request)
    {
        $data = $request->validated();
        $data['id'] = (string) Str::uuid();
        $data['created_at'] = now();
        $data['updated_at'] = now();
        DB::transaction(function () use ($data, $request) {
            DB::table('academic_years')->where('id', $data['academic_year_id'])->lockForUpdate()->first();
            $overlap = DB::table('schedules')->where('weekday', $data['weekday'])->where('academic_year_id', $data['academic_year_id'])
                ->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])
                ->where(function ($query) use ($data) {
                    $query->where('teacher_id', $data['teacher_id'])->orWhere('class_id', $data['class_id']);
                    if (! empty($data['room'])) {
                        $query->orWhere('room', $data['room']);
                    }
                })->exists();
            abort_if($overlap, 409, 'Guru, kelas, atau ruangan sudah memiliki jadwal pada waktu tersebut.');
            DB::table('schedules')->insert($data);
            AuditLog::record($request->user()->id, 'schedule.created', 'schedule', $data['id'], null, $data);
        });

        return $this->ok(DB::table('schedules')->find($data['id']), 'Jadwal dibuat', 201);
    }

    public function updateSchedule(CreateScheduleRequest $request, string $id)
    {
        $data = $request->validated();
        $existing = Schedule::query()->find($id);
        abort_unless($existing, 404);
        $this->authorize('update', $existing);
        DB::transaction(function () use ($data, $id, $existing, $request) {
            DB::table('academic_years')->where('id', $data['academic_year_id'])->lockForUpdate()->first();
            $overlap = DB::table('schedules')->where('id', '!=', $id)->where('weekday', $data['weekday'])->where('academic_year_id', $data['academic_year_id'])
                ->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])
                ->where(function ($query) use ($data) {
                    $query->where('teacher_id', $data['teacher_id'])->orWhere('class_id', $data['class_id']);
                    if (! empty($data['room'])) {
                        $query->orWhere('room', $data['room']);
                    }
                })->exists();
            abort_if($overlap, 409, 'Guru, kelas, atau ruangan sudah memiliki jadwal pada waktu tersebut.');
            $data['updated_at'] = now();
            DB::table('schedules')->where('id', $id)->update($data);
            AuditLog::record($request->user()->id, 'schedule.updated', 'schedule', $id, (array) $existing, $data, $request->input('reason'));
        });

        return $this->ok(DB::table('schedules')->find($id), 'Jadwal diperbarui; sesi yang sudah dibuat tetap memakai salinan jadwal sebelumnya');
    }

    public function createSession(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'guru']), 403);
        $data = $request->validate(['schedule_id' => 'required|uuid|exists:schedules,id', 'session_date' => 'required|date']);
        $schedule = DB::table('schedules')->join('academic_years', 'academic_years.id', '=', 'schedules.academic_year_id')->select('schedules.*', 'academic_years.starts_on as year_starts_on', 'academic_years.ends_on as year_ends_on')->where('schedules.id', $data['schedule_id'])->first();
        abort_unless($schedule, 404);
        $this->authorize('view', Schedule::make((array) $schedule));
        $this->assertTeacherForSchedule($request, $schedule->teacher_id);
        $weekday = (int) CarbonImmutable::parse($data['session_date'])->dayOfWeekIso;
        abort_unless($weekday === (int) $schedule->weekday && $data['session_date'] >= $schedule->year_starts_on && $data['session_date'] <= $schedule->year_ends_on, 422, 'Tanggal sesi tidak sesuai dengan jadwal atau tahun ajaran.');
        abort_if(DB::table('teaching_sessions')->where('schedule_id', $schedule->id)->where('session_date', $data['session_date'])->exists(), 409, 'Sesi untuk jadwal dan tanggal tersebut sudah dibuat.');
        $id = (string) Str::uuid();
        DB::table('teaching_sessions')->insert(['id' => $id, 'schedule_id' => $schedule->id, 'class_id' => $schedule->class_id, 'teacher_id' => $schedule->teacher_id, 'subject_id' => $schedule->subject_id, 'session_date' => $data['session_date'], 'starts_at' => $schedule->starts_at, 'ends_at' => $schedule->ends_at, 'status' => 'scheduled', 'created_at' => now(), 'updated_at' => now()]);

        return $this->ok(DB::table('teaching_sessions')->find($id), 'Sesi pembelajaran dibuat', 201);
    }

    public function sessions(Request $request)
    {
        $this->authorize('viewAny', TeachingSession::class);
        abort_unless($request->user()->hasAnyRole(['admin', 'guru', 'wali_kelas']), 403);
        $data = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);
        $query = DB::table('teaching_sessions');
        if (! $request->user()->hasRole('admin')) {
            $classIds = $request->user()->hasRole('wali_kelas') ? $this->assignedClassIds($request, 'wali_kelas') : [];
            $query->where(function ($scoped) use ($request, $classIds) {
                if ($request->user()->hasRole('guru')) {
                    $teacherId = DB::table('teachers')->where('user_id', $request->user()->id)->value('id');
                    $scoped->where('teacher_id', $teacherId);
                    if ($classIds !== []) {
                        $scoped->orWhereIn('class_id', $classIds);
                    }
                } else {
                    $scoped->whereIn('class_id', $classIds);
                }
            });
        }
        if (isset($data['from'])) {
            $query->where('session_date', '>=', $data['from']);
        }
        if (isset($data['to'])) {
            $query->where('session_date', '<=', $data['to']);
        }

        return $this->ok($query->orderByDesc('session_date')->paginate(50), 'Sesi pembelajaran');
    }

    public function teacherAttendance(Request $request, string $id)
    {
        $session = DB::table('teaching_sessions')->find($id);
        abort_unless($session, 404);
        $this->authorize('update', TeachingSession::make((array) $session));
        $this->assertTeacherForSchedule($request, $session->teacher_id);
        $data = $request->validate(['status' => 'required|in:present,late,absent,cancelled']);
        $status = $data['status'];
        DB::transaction(function () use ($session, $status, $request) {
            DB::table('teacher_attendances')->updateOrInsert(['teaching_session_id' => $session->id], ['teacher_id' => $session->teacher_id, 'status' => $status, 'checked_in_at' => in_array($status, ['present', 'late'], true) ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('teaching_sessions')->where('id', $session->id)->update(['status' => in_array($status, ['present', 'late'], true) ? 'in_progress' : $status, 'updated_at' => now()]);
            AuditLog::record($request->user()->id, 'teacher_attendance.recorded', 'teaching_session', $session->id, ['status' => $session->status], ['status' => $status]);
        });

        return $this->ok(DB::table('teaching_sessions')->find($id), 'Kehadiran guru dicatat');
    }

    public function dailyAttendance(Request $request)
    {
        abort_unless($request->user()->hasRole('sekretaris_kelas'), 403);
        $data = $request->validate(['class_id' => 'required|uuid|exists:classes,id', 'date' => 'required|date', 'attendance' => 'required|array|min:1', 'attendance.*.student_id' => 'required|uuid|distinct|exists:students,id', 'attendance.*.status' => 'required|in:present,sick,permission,absent,late']);
        abort_unless(in_array($data['class_id'], $this->assignedClassIds($request, 'sekretaris_kelas'), true), 403);
        $classStudentIds = DB::table('class_members')->where('class_id', $data['class_id'])->where('starts_on', '<=', $data['date'])->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $data['date']))->pluck('student_id')->all();
        DB::transaction(function () use ($data, $classStudentIds, $request) {
            foreach ($data['attendance'] as $row) {
                abort_unless(in_array($row['student_id'], $classStudentIds, true), 422, 'Siswa bukan anggota kelas yang ditugaskan.');
                $approvedPermission = DB::table('permission_requests')->where('student_id', $row['student_id'])->where('status', 'approved')->whereDate('starts_on', '<=', $data['date'])->whereDate('ends_on', '>=', $data['date'])->exists();
                abort_if($approvedPermission, 409, 'Presensi siswa dengan izin disetujui tidak dapat ditimpa.');
                $existing = DB::table('daily_attendances')->where('student_id', $row['student_id'])->where('date', $data['date'])->first();
                abort_if($existing, 409, 'Presensi harian sudah dicatat; gunakan alur koreksi dengan alasan.');
                DB::table('daily_attendances')->insert(['id' => (string) Str::uuid(), 'student_id' => $row['student_id'], 'class_id' => $data['class_id'], 'date' => $data['date'], 'status' => $row['status'], 'recorded_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            AuditLog::record($request->user()->id, 'daily_attendance.created', 'class', $data['class_id'], null, ['date' => $data['date'], 'count' => count($data['attendance'])]);
        });

        return $this->ok([], 'Presensi harian dicatat', 201);
    }

    public function correctDailyAttendance(Request $request, string $id)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $data = $request->validate(['status' => 'required|in:present,sick,permission,absent,late', 'reason' => 'required|string|min:5|max:1000']);
        $attendance = DB::table('daily_attendances')->where('id', $id)->first();
        abort_unless($attendance, 404);
        DB::transaction(function () use ($attendance, $data, $request) {
            DB::table('daily_attendances')->where('id', $attendance->id)->update(['status' => $data['status'], 'permission_request_id' => $data['status'] === 'permission' ? $attendance->permission_request_id : null, 'recorded_by' => $request->user()->id, 'updated_at' => now()]);
            AuditLog::record($request->user()->id, 'daily_attendance.corrected', 'daily_attendance', $attendance->id, ['status' => $attendance->status, 'recorded_by' => $attendance->recorded_by], ['status' => $data['status'], 'recorded_by' => $request->user()->id], $data['reason']);
        });

        return $this->ok(DB::table('daily_attendances')->find($id), 'Koreksi presensi disimpan');
    }

    public function correctSubjectAttendance(Request $request, string $id)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $data = $request->validate(['status' => 'required|in:present,sick,permission,absent,late', 'reason' => 'required|string|min:5|max:1000']);
        $attendance = DB::table('subject_attendances')->where('id', $id)->first();
        abort_unless($attendance, 404);
        DB::transaction(function () use ($attendance, $data, $request) {
            DB::table('subject_attendances')->where('id', $attendance->id)->update(['status' => $data['status'], 'recorded_by' => $request->user()->id, 'updated_at' => now()]);
            AuditLog::record($request->user()->id, 'subject_attendance.corrected', 'subject_attendance', $attendance->id, ['status' => $attendance->status, 'recorded_by' => $attendance->recorded_by], ['status' => $data['status'], 'recorded_by' => $request->user()->id], $data['reason']);
        });

        return $this->ok(DB::table('subject_attendances')->find($id), 'Koreksi presensi sesi disimpan');
    }

    public function subjectAttendance(Request $request, string $sessionId)
    {
        $session = DB::table('teaching_sessions')->find($sessionId);
        abort_unless($session, 404);
        $this->authorize('update', TeachingSession::make((array) $session));
        $this->assertTeacherForSchedule($request, $session->teacher_id);
        abort_unless(in_array($session->status, ['in_progress'], true), 409);
        $data = $request->validate(['attendance' => 'required|array|min:1', 'attendance.*.student_id' => 'required|uuid|distinct|exists:students,id', 'attendance.*.status' => 'required|in:present,sick,permission,absent,late']);
        $classIds = DB::table('class_members')->where('class_id', $session->class_id)->where('starts_on', '<=', $session->session_date)->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $session->session_date))->pluck('student_id')->all();
        DB::transaction(function () use ($data, $classIds, $session, $request) {
            foreach ($data['attendance'] as $row) {
                abort_unless(in_array($row['student_id'], $classIds, true), 422);
                DB::table('subject_attendances')->insert(['id' => (string) Str::uuid(), 'teaching_session_id' => $session->id, 'student_id' => $row['student_id'], 'status' => $row['status'], 'recorded_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            AuditLog::record($request->user()->id, 'subject_attendance.created', 'teaching_session', $session->id, null, ['count' => count($data['attendance'])]);
        });

        return $this->ok([], 'Presensi mata pelajaran dicatat', 201);
    }

    public function journal(Request $request, string $sessionId)
    {
        $session = DB::table('teaching_sessions')->find($sessionId);
        abort_unless($session, 404);
        $this->authorize('update', TeachingSession::make((array) $session));
        $this->assertTeacherForSchedule($request, $session->teacher_id);
        abort_unless($session->status === 'in_progress', 409, 'Jurnal hanya dapat dibuat untuk pembelajaran yang berlangsung.');
        $data = $request->validate(['material' => 'required|string|max:10000', 'activities' => 'required|string|max:10000', 'notes' => 'nullable|string|max:10000']);
        $data['id'] = (string) Str::uuid();
        $data['teaching_session_id'] = $sessionId;
        $data['created_at'] = now();
        $data['updated_at'] = now();
        DB::table('teaching_journals')->insert($data);
        DB::table('teaching_sessions')->where('id', $sessionId)->update(['status' => 'completed', 'updated_at' => now()]);

        return $this->ok(DB::table('teaching_journals')->find($data['id']), 'Jurnal pembelajaran disimpan', 201);
    }

    public function assignments(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'guru', 'wali_kelas', 'sekretaris_kelas']), 403);
        $query = DB::table('assignments')->join('teaching_sessions', 'teaching_sessions.id', '=', 'assignments.teaching_session_id')->select('assignments.id', 'assignments.teaching_session_id', 'assignments.title', 'assignments.description', 'assignments.deadline', 'assignments.distribution_status', 'assignments.distributed_at', 'teaching_sessions.class_id', 'teaching_sessions.teacher_id', 'teaching_sessions.subject_id', 'teaching_sessions.session_date');
        if (! $request->user()->hasRole('admin')) {
            $classIds = $this->assignedClassIds($request);
            $query->where(function ($scoped) use ($request, $classIds) {
                if ($request->user()->hasRole('guru')) {
                    $scoped->where('teaching_sessions.teacher_id', DB::table('teachers')->where('user_id', $request->user()->id)->value('id'));
                    if ($classIds !== []) {
                        $scoped->orWhereIn('teaching_sessions.class_id', $classIds);
                    }
                } else {
                    $scoped->whereIn('teaching_sessions.class_id', $classIds);
                }
            });
        }

        return $this->ok($query->paginate(50), 'Tugas pengganti');
    }

    public function journals(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'guru', 'wali_kelas']), 403);
        $query = DB::table('teaching_journals')->join('teaching_sessions', 'teaching_sessions.id', '=', 'teaching_journals.teaching_session_id')->select('teaching_journals.*', 'teaching_sessions.class_id', 'teaching_sessions.teacher_id', 'teaching_sessions.subject_id', 'teaching_sessions.session_date');
        if (! $request->user()->hasRole('admin')) {
            $classIds = $request->user()->hasRole('wali_kelas') ? $this->assignedClassIds($request, 'wali_kelas') : [];
            if ($request->user()->hasRole('guru')) {
                $teacherId = DB::table('teachers')->where('user_id', $request->user()->id)->value('id');
                $query->where(function ($scoped) use ($request, $teacherId) {
                    $scoped->where('teaching_sessions.teacher_id', $teacherId);
                    if ($request->user()->hasRole('wali_kelas')) {
                        $scoped->orWhereIn('teaching_sessions.class_id', $this->assignedClassIds($request, 'wali_kelas'));
                    }
                });
            } else {
                $query->whereIn('teaching_sessions.class_id', $classIds);
            }
        }

        return $this->ok($query->orderByDesc('session_date')->paginate(50), 'Jurnal pembelajaran');
    }

    public function classAttendance(Request $request, string $classId)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'wali_kelas']), 403);
        abort_unless($request->user()->hasRole('admin') || in_array($classId, $this->assignedClassIds($request, 'wali_kelas'), true), 403);
        $data = $request->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);

        return $this->ok([
            'daily' => DB::table('daily_attendances')->join('students', 'students.id', '=', 'daily_attendances.student_id')->where('class_id', $classId)->whereBetween('date', [$data['from'], $data['to']])->select('daily_attendances.id', 'student_id', 'students.name as student_name', 'date', 'status')->orderBy('date')->get(),
            'subject' => DB::table('subject_attendances')->join('students', 'students.id', '=', 'subject_attendances.student_id')->join('teaching_sessions', 'teaching_sessions.id', '=', 'subject_attendances.teaching_session_id')->where('teaching_sessions.class_id', $classId)->whereBetween('session_date', [$data['from'], $data['to']])->select('subject_attendances.id', 'student_id', 'students.name as student_name', 'teaching_session_id', 'session_date', 'subject_attendances.status')->orderBy('session_date')->get(),
        ], 'Detail presensi kelas');
    }

    public function createAssignment(Request $request, string $sessionId)
    {
        $session = DB::table('teaching_sessions')->find($sessionId);
        abort_unless($session, 404);
        $this->authorize('update', TeachingSession::make((array) $session));
        $this->assertTeacherForSchedule($request, $session->teacher_id);
        abort_unless(in_array($session->status, ['absent', 'cancelled'], true), 409, 'Tugas pengganti hanya untuk sesi yang tidak terlaksana.');
        $data = $request->validate(['title' => 'required|string|max:255', 'description' => 'required|string|max:10000', 'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:10240', 'deadline' => 'nullable|date|after:now']);
        $attachmentPath = isset($data['attachment']) ? $data['attachment']->store('assignments', 'local') : null;
        $id = (string) Str::uuid();
        DB::table('assignments')->insert(['id' => $id, 'teaching_session_id' => $sessionId, 'title' => $data['title'], 'description' => $data['description'], 'attachment_path' => $attachmentPath, 'deadline' => $data['deadline'] ?? null, 'distribution_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $secretaryIds = DB::table('class_assignments')->where('class_id', $session->class_id)->where('role', 'sekretaris_kelas')->where('starts_on', '<=', today())->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->pluck('user_id');
        Notification::send(User::query()->whereIn('id', $secretaryIds)->get(), new SISKOUpdateNotification(['event' => 'assignment.created', 'assignment_id' => $id, 'class_id' => $session->class_id]));

        return $this->ok($this->safeAssignment($id), 'Tugas pengganti dibuat', 201);
    }

    public function distributeAssignment(Request $request, string $id)
    {
        abort_unless($request->user()->hasRole('sekretaris_kelas'), 403);
        $assignment = DB::transaction(function () use ($id, $request) {
            $assignment = DB::table('assignments')->join('teaching_sessions', 'teaching_sessions.id', '=', 'assignments.teaching_session_id')->select('assignments.*', 'teaching_sessions.class_id')->where('assignments.id', $id)->lockForUpdate()->first();
            abort_unless($assignment, 404);
            abort_unless(in_array($assignment->class_id, $this->assignedClassIds($request, 'sekretaris_kelas'), true), 403);
            abort_if($assignment->distribution_status === 'distributed', 409);
            DB::table('assignments')->where('id', $id)->update(['distribution_status' => 'distributed', 'distributed_by' => $request->user()->id, 'distributed_at' => now(), 'updated_at' => now()]);
            AuditLog::record($request->user()->id, 'assignment.distributed', 'assignment', $id, ['distribution_status' => 'pending'], ['distribution_status' => 'distributed']);

            return $assignment;
        });
        $teacher = DB::table('teaching_sessions')->where('id', $assignment->teaching_session_id)->value('teacher_id');
        $teacherUserId = DB::table('teachers')->where('id', $teacher)->value('user_id');
        if ($teacherUserId) {
            Notification::send(User::query()->whereKey($teacherUserId)->get(), new SISKOUpdateNotification(['event' => 'assignment.distributed', 'assignment_id' => $id, 'class_id' => $assignment->class_id]));
        }

        return $this->ok($this->safeAssignment($id), 'Tugas ditandai telah didistribusikan');
    }

    public function violations(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'petugas_piket', 'wali_kelas']), 403);
        $query = DB::table('violations')->join('students', 'students.id', '=', 'violations.student_id')->join('users as reporter', 'reporter.id', '=', 'violations.reporter_id')->select('violations.id', 'violations.student_id', 'violations.category_id', 'violations.description', 'violations.occurred_at', 'violations.location', 'violations.follow_up_status', 'reporter.uuid as reporter_uuid', 'violations.created_at', 'students.name as student_name', 'students.student_number');
        if (! $request->user()->hasAnyRole(['admin', 'petugas_piket'])) {
            $query->whereIn('violations.student_id', DB::table('class_members')->whereIn('class_id', $this->assignedClassIds($request, 'wali_kelas'))->whereNull('ends_on')->pluck('student_id'));
        }

        return $this->ok($query->orderByDesc('occurred_at')->paginate(50), 'Riwayat pelanggaran');
    }

    public function createViolation(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'petugas_piket']), 403);
        $data = $request->validate(['student_id' => 'required|uuid|exists:students,id', 'category_id' => 'required|uuid|exists:violation_categories,id', 'description' => 'required|string|max:5000', 'occurred_at' => 'required|date', 'location' => 'nullable|string|max:255', 'evidence' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240']);
        $path = isset($data['evidence']) ? $data['evidence']->store('violations', 'local') : null;
        $id = (string) Str::uuid();
        DB::table('violations')->insert(['id' => $id, 'student_id' => $data['student_id'], 'category_id' => $data['category_id'], 'description' => $data['description'], 'occurred_at' => $data['occurred_at'], 'location' => $data['location'] ?? null, 'evidence_path' => $path, 'reporter_id' => $request->user()->id, 'follow_up_status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        AuditLog::record($request->user()->id, 'violation.created', 'violation', $id, null, ['student_id' => $data['student_id'], 'category_id' => $data['category_id']]);

        return $this->ok(DB::table('violations')->join('users as reporter', 'reporter.id', '=', 'violations.reporter_id')->select('violations.id', 'violations.student_id', 'violations.category_id', 'violations.description', 'violations.occurred_at', 'violations.location', 'reporter.uuid as reporter_uuid', 'violations.follow_up_status', 'violations.created_at')->where('violations.id', $id)->first(), 'Pelanggaran dicatat; tindak lanjut ditetapkan terpisah', 201);
    }

    private function assignedClassIds(Request $request, ?string $onlyRole = null): array
    {
        $roleNames = $onlyRole ? [$onlyRole] : array_values(array_intersect(['wali_kelas', 'sekretaris_kelas'], $request->user()->roles()->pluck('name')->all()));

        return DB::table('class_assignments')->where('user_id', $request->user()->id)->whereIn('role', $roleNames)->where('starts_on', '<=', today())->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->pluck('class_id')->all();
    }

    private function assertTeacherForSchedule(Request $request, string $teacherId): void
    {
        abort_unless($request->user()->hasRole('admin') || ($request->user()->hasRole('guru') && DB::table('teachers')->where('id', $teacherId)->where('user_id', $request->user()->id)->exists()), 403);
    }

    private function safeAssignment(string $id): object
    {
        return DB::table('assignments')->join('teaching_sessions', 'teaching_sessions.id', '=', 'assignments.teaching_session_id')->select('assignments.id', 'assignments.teaching_session_id', 'assignments.title', 'assignments.description', 'assignments.deadline', 'assignments.distribution_status', 'assignments.distributed_at', 'teaching_sessions.class_id', 'teaching_sessions.teacher_id', 'teaching_sessions.subject_id', 'teaching_sessions.session_date')->where('assignments.id', $id)->firstOrFail();
    }

    private function ok(mixed $data, string $message, int $status = 200)
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data, 'meta' => (object) []], $status);
    }
}
