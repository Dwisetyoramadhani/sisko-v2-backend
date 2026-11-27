<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }

        foreach (['admin', 'petugas_piket', 'guru', 'sekretaris_kelas', 'wali_kelas'] as $roleName) {
            $role = Role::firstOrCreate(['name' => $roleName]);
            $user = User::firstOrCreate(['email' => $roleName.'@sisko.local'], [
                'uuid' => (string) Str::uuid(),
                'name' => ucwords(str_replace('_', ' ', $roleName)),
                'password' => Hash::make(env('SISKO_DEMO_PASSWORD', 'password')),
            ]);
            if (! $user->uuid) {
                $user->uuid = (string) Str::uuid();
                $user->save();
            }
            $user->roles()->syncWithoutDetaching([$role->id]);
        }

        $academicYearId = DB::table('academic_years')->where('name', '2026/2027')->value('id');
        if (! $academicYearId) {
            $academicYearId = (string) Str::uuid();
            DB::table('academic_years')->insert(['id' => $academicYearId, 'name' => '2026/2027', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        $classId = DB::table('classes')->where('name', 'VII-A')->where('academic_year_id', $academicYearId)->value('id');
        if (! $classId) {
            $classId = (string) Str::uuid();
            DB::table('classes')->insert(['id' => $classId, 'name' => 'VII-A', 'grade' => 'VII', 'academic_year_id' => $academicYearId, 'created_at' => now(), 'updated_at' => now()]);
        }
        $studentId = DB::table('students')->where('student_number', 'DEMO-001')->value('id');
        if (! $studentId) {
            $studentId = (string) Str::uuid();
            DB::table('students')->insert(['id' => $studentId, 'student_number' => 'DEMO-001', 'name' => 'Siswa Demo', 'gender' => 'M', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        if (! DB::table('class_members')->where('class_id', $classId)->where('student_id', $studentId)->where('starts_on', '2026-07-01')->exists()) {
            DB::table('class_members')->insert(['class_id' => $classId, 'student_id' => $studentId, 'starts_on' => '2026-07-01', 'ends_on' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
        $teacherUser = User::where('email', 'guru@sisko.local')->firstOrFail();
        $teacherId = DB::table('teachers')->where('employee_number', 'DEMO-GURU-001')->value('id');
        if (! $teacherId) {
            $teacherId = (string) Str::uuid();
            DB::table('teachers')->insert(['id' => $teacherId, 'user_id' => $teacherUser->id, 'employee_number' => 'DEMO-GURU-001', 'name' => $teacherUser->name, 'created_at' => now(), 'updated_at' => now()]);
        }
        $subjectId = DB::table('subjects')->where('code', 'MTK')->value('id');
        if (! $subjectId) {
            DB::table('subjects')->insert(['id' => (string) Str::uuid(), 'code' => 'MTK', 'name' => 'Matematika', 'created_at' => now(), 'updated_at' => now()]);
        }
        $roleAssignments = [
            ['user_id' => User::where('email', 'wali_kelas@sisko.local')->value('id'), 'role' => 'wali_kelas'],
            ['user_id' => User::where('email', 'sekretaris_kelas@sisko.local')->value('id'), 'role' => 'sekretaris_kelas'],
        ];
        foreach ($roleAssignments as $assignment) {
            if (! DB::table('class_assignments')->where('class_id', $classId)->where('user_id', $assignment['user_id'])->where('role', $assignment['role'])->where('academic_year_id', $academicYearId)->where('starts_on', '2026-07-01')->exists()) {
                DB::table('class_assignments')->insert(['class_id' => $classId, 'user_id' => $assignment['user_id'], 'role' => $assignment['role'], 'academic_year_id' => $academicYearId, 'starts_on' => '2026-07-01', 'ends_on' => null, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        if (! DB::table('violation_categories')->where('name', 'Terlambat')->exists()) {
            DB::table('violation_categories')->insert(['id' => (string) Str::uuid(), 'name' => 'Terlambat', 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
