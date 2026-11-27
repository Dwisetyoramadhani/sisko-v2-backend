<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminController extends Controller
{
    private const ROLES = ['admin', 'petugas_piket', 'guru', 'sekretaris_kelas', 'wali_kelas'];

    public function users(Request $request)
    {
        $this->assertAdmin($request);

        $users = User::query()->with('roles:id,name')->paginate(50);
        $users->through(fn (User $user): array => (new UserResource($user))->resolve());

        return $this->response($users, 'Akun pengguna');
    }

    public function storeUser(Request $request)
    {
        $this->assertAdmin($request);
        $data = $request->validate(['name' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:users,email', 'password' => 'required|string|min:12', 'roles' => 'required|array|min:1', 'roles.*' => 'required|string|distinct|in:'.implode(',', self::ROLES)]);
        $user = DB::transaction(function () use ($data, $request) {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($data['password'])]);
            $user->roles()->sync(Role::query()->whereIn('name', $data['roles'])->pluck('id'));
            AuditLog::record($request->user()->id, 'user.created', 'user', $user->uuid, null, ['name' => $user->name, 'email' => $user->email, 'roles' => $data['roles']]);

            return $user;
        });

        return $this->response((new UserResource($user->load('roles:id,name')))->resolve(), 'Akun dibuat', 201);
    }

    public function updateUser(Request $request, string $uuid)
    {
        $this->assertAdmin($request);
        $user = User::query()->where('uuid', $uuid)->firstOrFail();
        $data = $request->validate(['name' => 'sometimes|required|string|max:255', 'email' => 'sometimes|required|email|max:255|unique:users,email,'.$user->id, 'password' => 'sometimes|required|string|min:12', 'roles' => 'sometimes|required|array|min:1', 'roles.*' => 'required|string|distinct|in:'.implode(',', self::ROLES)]);
        abort_if($data === [], 422, 'Kirim setidaknya satu field untuk diperbarui.');
        $old = ['name' => $user->name, 'email' => $user->email, 'roles' => $user->roles()->pluck('name')->all()];
        if ($user->hasRole('admin') && isset($data['roles']) && ! in_array('admin', $data['roles'], true)) {
            abort_if(User::query()->whereHas('roles', fn ($query) => $query->where('name', 'admin'))->count() <= 1, 409, 'Sistem harus menyisakan setidaknya satu admin.');
        }
        DB::transaction(function () use ($data, $user, $request, $old) {
            $user->fill(array_intersect_key($data, array_flip(['name', 'email'])));
            if (isset($data['password'])) {
                $user->password = Hash::make($data['password']);
            }
            $user->save();
            if (isset($data['roles'])) {
                $user->roles()->sync(Role::query()->whereIn('name', $data['roles'])->pluck('id'));
            }
            AuditLog::record($request->user()->id, 'user.updated', 'user', $user->uuid, $old, ['name' => $user->name, 'email' => $user->email, 'roles' => $user->roles()->pluck('name')->all()]);
        });

        return $this->response((new UserResource($user->fresh()->load('roles:id,name')))->resolve(), 'Akun diperbarui');
    }

    public function changeClassAssignment(Request $request, string $classId, string $role)
    {
        $this->assertAdmin($request);
        abort_unless(in_array($role, ['wali_kelas', 'sekretaris_kelas'], true), 404);
        $data = $request->validate(['user_uuid' => 'required|uuid|exists:users,uuid', 'academic_year_id' => 'required|uuid|exists:academic_years,id', 'starts_on' => 'required|date', 'reason' => 'nullable|string|max:1000']);
        $assignee = User::query()->where('uuid', $data['user_uuid'])->firstOrFail();
        $class = DB::table('classes')->where('id', $classId)->first();
        abort_unless($class, 404);
        abort_unless($assignee->hasRole($role), 422, 'Pengguna belum memiliki role penugasan tersebut.');
        abort_unless($class->academic_year_id === $data['academic_year_id'], 422, 'Tahun ajaran tidak sesuai dengan kelas.');
        abort_unless($data['starts_on'] >= today()->toDateString(), 422, 'Penugasan baru tidak boleh dimulai pada tanggal lampau.');
        DB::transaction(function () use ($classId, $role, $data, $request, $assignee) {
            $oldAssignments = DB::table('class_assignments')->join('users', 'users.id', '=', 'class_assignments.user_id')->select('class_assignments.id', 'class_assignments.class_id', 'users.uuid as user_uuid', 'class_assignments.role', 'class_assignments.academic_year_id', 'class_assignments.starts_on', 'class_assignments.ends_on')->where('class_assignments.class_id', $classId)->where('class_assignments.role', $role)->where('class_assignments.academic_year_id', $data['academic_year_id'])->whereNull('class_assignments.ends_on')->get();
            $oldEndDate = CarbonImmutable::parse($data['starts_on'])->subDay()->toDateString();
            abort_if($oldAssignments->contains(fn ($assignment) => $assignment->starts_on >= $data['starts_on']), 409, 'Penugasan bertanggal sama atau lebih baru sudah ada.');
            DB::table('class_assignments')->where('class_id', $classId)->where('role', $role)->where('academic_year_id', $data['academic_year_id'])->whereNull('ends_on')->update(['ends_on' => $oldEndDate, 'updated_at' => now()]);
            DB::table('class_assignments')->insert(['class_id' => $classId, 'user_id' => $assignee->id, 'role' => $role, 'academic_year_id' => $data['academic_year_id'], 'starts_on' => $data['starts_on'], 'created_at' => now(), 'updated_at' => now()]);
            AuditLog::record($request->user()->id, 'class_assignment.changed', 'class', $classId, ['assignments' => $oldAssignments->toArray()], ['user_uuid' => $assignee->uuid, 'role' => $role, 'academic_year_id' => $data['academic_year_id']], $data['reason'] ?? null);
        });

        return $this->response([], 'Penugasan kelas diperbarui');
    }

    public function enrollStudent(Request $request)
    {
        $this->assertAdmin($request);
        $data = $request->validate(['student_id' => 'required|uuid|exists:students,id', 'class_id' => 'required|uuid|exists:classes,id', 'starts_on' => 'required|date', 'ends_on' => 'nullable|date|after_or_equal:starts_on', 'reason' => 'nullable|string|max:1000']);
        $id = DB::transaction(function () use ($data, $request) {
            DB::table('students')->where('id', $data['student_id'])->lockForUpdate()->first();
            $duplicateMembership = DB::table('class_members')->where('student_id', $data['student_id'])->where('class_id', $data['class_id'])->where('starts_on', '<=', $data['starts_on'])->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $data['starts_on']))->exists();
            abort_if($duplicateMembership, 409, 'Siswa sudah terdaftar di kelas ini pada tanggal tersebut.');
            $oldMemberships = DB::table('class_members')->where('student_id', $data['student_id'])->where('class_id', '!=', $data['class_id'])->where('starts_on', '<=', $data['starts_on'])->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $data['starts_on']))->get();
            $endDate = CarbonImmutable::parse($data['starts_on'])->subDay()->toDateString();
            foreach ($oldMemberships as $membership) {
                abort_if($membership->starts_on >= $data['starts_on'], 409, 'Pendaftaran kelas bertanggal sama atau lebih baru sudah ada.');
                DB::table('class_members')->where('id', $membership->id)->update(['ends_on' => $endDate, 'updated_at' => now()]);
            }
            $id = DB::table('class_members')->insertGetId(['student_id' => $data['student_id'], 'class_id' => $data['class_id'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            AuditLog::record($request->user()->id, 'student.enrolled', 'student', $data['student_id'], ['previous_memberships' => $oldMemberships->toArray()], $data, $data['reason'] ?? null);

            return $id;
        });

        return $this->response(DB::table('class_members')->select('class_id', 'student_id', 'starts_on', 'ends_on')->where('id', $id)->first(), 'Siswa ditambahkan ke kelas', 201);
    }

    public function storeMasterData(Request $request, string $resource)
    {
        $this->assertAdmin($request);
        $rules = $this->rules($resource);
        abort_unless($rules, 404);
        $data = $request->validate($rules);
        $table = $this->table($resource);
        if ($resource === 'teachers' && array_key_exists('user_uuid', $data)) {
            $data['user_id'] = $data['user_uuid'] ? User::query()->where('uuid', $data['user_uuid'])->value('id') : null;
            unset($data['user_uuid']);
            abort_if($data['user_id'] !== null && DB::table('teachers')->where('user_id', $data['user_id'])->exists(), 422, 'Akun tersebut sudah terhubung ke data guru lain.');
        }
        $id = (string) Str::uuid();
        DB::transaction(function () use ($resource, $table, $id, $data, $request) {
            $data['id'] = $id;
            $data['created_at'] = now();
            $data['updated_at'] = now();
            if ($resource === 'academic-years' && ($data['is_active'] ?? false)) {
                DB::table($table)->update(['is_active' => false]);
            }
            DB::table($table)->insert($data);
            AuditLog::record($request->user()->id, $resource.'.created', $table, $id, null, $data);
        });

        return $this->response($this->masterRecord($resource, $id), 'Data dibuat', 201);
    }

    public function masterData(Request $request, string $resource)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'guru', 'wali_kelas', 'sekretaris_kelas', 'petugas_piket']), 403);
        abort_unless(in_array($resource, ['students', 'teachers', 'classes', 'subjects', 'academic-years', 'holidays', 'violation-categories'], true), 404);
        if ($resource === 'teachers') {
            abort_unless($request->user()->hasAnyRole(['admin', 'guru']), 403);
        }
        $query = $resource === 'teachers'
            ? DB::table('teachers')->leftJoin('users', 'users.id', '=', 'teachers.user_id')->select('teachers.id', 'users.uuid as user_uuid', 'teachers.employee_number', 'teachers.name', 'teachers.created_at', 'teachers.updated_at')
            : DB::table($this->table($resource));
        if (! $request->user()->hasAnyRole(['admin', 'petugas_piket']) && in_array($resource, ['students', 'classes'], true)) {
            $classIds = collect();
            $roleNames = array_values(array_intersect(['wali_kelas', 'sekretaris_kelas'], $request->user()->roles()->pluck('name')->all()));
            if ($roleNames !== []) {
                $classIds = $classIds->merge(DB::table('class_assignments')->where('user_id', $request->user()->id)->whereIn('role', $roleNames)->where('starts_on', '<=', today())->where(fn ($builder) => $builder->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->pluck('class_id'));
            }
            if ($request->user()->hasRole('guru')) {
                $teacherId = DB::table('teachers')->where('user_id', $request->user()->id)->value('id');
                $classIds = $classIds->merge(DB::table('schedules')->where('teacher_id', $teacherId)->pluck('class_id'));
            }
            $classIds = $classIds->unique()->values();
            if ($resource === 'classes') {
                $query->whereIn('id', $classIds);
            } else {
                $studentIds = DB::table('class_members')->whereIn('class_id', $classIds)->where('starts_on', '<=', today())->where(fn ($builder) => $builder->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->pluck('student_id');
                $query->whereIn('id', $studentIds);
            }
        } elseif (! $request->user()->hasAnyRole(['admin', 'petugas_piket', 'guru', 'wali_kelas', 'sekretaris_kelas'])) {
            abort(403);
        }

        return $this->response($query->paginate(50), 'Data '.str_replace('-', ' ', $resource));
    }

    public function updateMasterData(Request $request, string $resource, string $id)
    {
        $this->assertAdmin($request);
        $rules = $this->rules($resource);
        abort_unless($rules, 404);
        $table = $this->table($resource);
        $item = DB::table($table)->where('id', $id)->first();
        abort_unless($item, 404);
        foreach ($rules as &$ruleSet) {
            $ruleSet = array_map(static function (string $rule) use ($id): string {
                $parts = explode('|', $rule);
                $parts = array_map(static function (string $part) use ($id): string {
                    if ($part === 'required') {
                        return 'sometimes|required';
                    }

                    return preg_replace('/^unique:([^,]+),([^,]+)$/', 'unique:$1,$2,'.$id.',id', $part) ?? $part;
                }, $parts);

                return implode('|', $parts);
            }, (array) $ruleSet);
        }
        unset($ruleSet);
        $updates = $request->validate($rules);
        abort_if($updates === [], 422, 'Tidak ada perubahan yang dikirim.');
        if ($resource === 'teachers' && array_key_exists('user_uuid', $updates)) {
            $updates['user_id'] = $updates['user_uuid'] ? User::query()->where('uuid', $updates['user_uuid'])->value('id') : null;
            unset($updates['user_uuid']);
            abort_if($updates['user_id'] !== null && DB::table('teachers')->where('user_id', $updates['user_id'])->where('id', '!=', $id)->exists(), 422, 'Akun tersebut sudah terhubung ke data guru lain.');
        }
        $updates['updated_at'] = now();
        DB::transaction(function () use ($resource, $updates, $table, $id, $item, $request) {
            if ($resource === 'academic-years' && ($updates['is_active'] ?? false)) {
                DB::table('academic_years')->where('id', '!=', $id)->update(['is_active' => false]);
            }
            DB::table($table)->where('id', $id)->update($updates);
            AuditLog::record($request->user()->id, $resource.'.updated', $table, $id, (array) $item, $updates, $request->input('reason'));
        });

        return $this->response($this->masterRecord($resource, $id), 'Data diperbarui');
    }

    public function deleteMasterData(Request $request, string $resource, string $id)
    {
        $this->assertAdmin($request);
        $dependencies = [
            'students' => ['class_members' => 'student_id', 'permission_requests' => 'student_id', 'daily_attendances' => 'student_id', 'subject_attendances' => 'student_id', 'violations' => 'student_id'],
            'teachers' => ['schedules' => 'teacher_id', 'teaching_sessions' => 'teacher_id'],
            'classes' => ['class_members' => 'class_id', 'class_assignments' => 'class_id', 'schedules' => 'class_id', 'teaching_sessions' => 'class_id', 'daily_attendances' => 'class_id'],
            'subjects' => ['schedules' => 'subject_id', 'teaching_sessions' => 'subject_id'],
            'academic-years' => ['classes' => 'academic_year_id', 'class_assignments' => 'academic_year_id', 'schedules' => 'academic_year_id'],
            'violation-categories' => ['violations' => 'category_id'],
            'holidays' => [],
        ];
        abort_unless(array_key_exists($resource, $dependencies), 404);
        $table = $this->table($resource);
        $item = DB::table($table)->where('id', $id)->first();
        abort_unless($item, 404);
        $data = $request->validate(['reason' => 'required|string|min:3|max:1000']);
        foreach ($dependencies[$resource] as $childTable => $foreignKey) {
            abort_if(DB::table($childTable)->where($foreignKey, $id)->exists(), 409, 'Data masih direferensikan dan tidak dapat dihapus.');
        }
        DB::transaction(function () use ($table, $id, $item, $request, $data, $resource) {
            AuditLog::record($request->user()->id, $resource.'.deleted', $table, $id, (array) $item, null, $data['reason']);
            DB::table($table)->where('id', $id)->delete();
        });

        return $this->response(null, 'Data dihapus');
    }

    private function rules(string $resource): array
    {
        $map = [
            'students' => ['student_number' => 'required|string|max:50|unique:students,student_number', 'name' => 'required|string|max:255', 'date_of_birth' => 'nullable|date', 'gender' => 'nullable|in:M,F', 'active' => 'boolean'],
            'teachers' => ['user_uuid' => 'nullable|uuid|exists:users,uuid', 'employee_number' => 'required|string|max:50|unique:teachers,employee_number', 'name' => 'required|string|max:255'],
            'classes' => ['name' => 'required|string|max:100', 'grade' => 'nullable|string|max:20', 'academic_year_id' => 'required|uuid|exists:academic_years,id'],
            'subjects' => ['code' => 'required|string|max:30|unique:subjects,code', 'name' => 'required|string|max:100|unique:subjects,name'],
            'academic-years' => ['name' => 'required|string|max:50|unique:academic_years,name', 'starts_on' => 'required|date', 'ends_on' => 'required|date|after:starts_on', 'is_active' => 'boolean'],
            'holidays' => ['date' => 'required|date|unique:school_holidays,date', 'name' => 'required|string|max:255'],
            'violation-categories' => ['name' => 'required|string|max:100|unique:violation_categories,name'],
        ];

        return $map[$resource] ?? [];
    }

    private function table(string $resource): string
    {
        return ['students' => 'students', 'teachers' => 'teachers', 'classes' => 'classes', 'subjects' => 'subjects', 'academic-years' => 'academic_years', 'holidays' => 'school_holidays', 'violation-categories' => 'violation_categories'][$resource] ?? abort(404);
    }

    private function assertAdmin(Request $request): void
    {
        abort_unless($request->user()->hasRole('admin'), 403);
    }

    private function masterRecord(string $resource, string $id): ?object
    {
        if ($resource === 'teachers') {
            return DB::table('teachers')->leftJoin('users', 'users.id', '=', 'teachers.user_id')->select('teachers.id', 'users.uuid as user_uuid', 'teachers.employee_number', 'teachers.name', 'teachers.created_at', 'teachers.updated_at')->where('teachers.id', $id)->first();
        }

        return DB::table($this->table($resource))->where('id', $id)->first();
    }

    private function response(mixed $data, string $message, int $status = 200)
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data, 'meta' => (object) []], $status);
    }
}
