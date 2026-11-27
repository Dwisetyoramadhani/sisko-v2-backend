<?php

namespace App\Policies;

use App\Models\PermissionRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PermissionRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'petugas_piket', 'wali_kelas', 'sekretaris_kelas']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'petugas_piket']);
    }

    public function verify(User $user, PermissionRequest $permissionRequest): bool
    {
        return $permissionRequest->status === 'pending' && $user->hasAnyRole(['admin', 'petugas_piket']);
    }

    public function view(User $user, PermissionRequest $permissionRequest): bool
    {
        if ($user->hasAnyRole(['admin', 'petugas_piket'])) {
            return true;
        }

        if (! $user->hasAnyRole(['wali_kelas', 'sekretaris_kelas'])) {
            return false;
        }

        $roles = array_values(array_intersect(['wali_kelas', 'sekretaris_kelas'], $user->roles()->pluck('name')->all()));

        return DB::table('class_members')->join('class_assignments', 'class_assignments.class_id', '=', 'class_members.class_id')
            ->where('class_members.student_id', $permissionRequest->student_id)
            ->where('class_assignments.user_id', $user->id)
            ->whereIn('class_assignments.role', $roles)
            ->where('class_assignments.starts_on', '<=', today())->where(fn ($query) => $query->whereNull('class_assignments.ends_on')->orWhere('class_assignments.ends_on', '>=', today()))
            ->where('class_members.starts_on', '<=', today())->where(fn ($query) => $query->whereNull('class_members.ends_on')->orWhere('class_members.ends_on', '>=', today()))->exists();
    }
}
