<?php

namespace App\Policies;

use App\Models\TeachingSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TeachingSessionPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'guru', 'wali_kelas']);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TeachingSession $teachingSession): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        if ($user->hasRole('guru') && DB::table('teachers')->where('id', $teachingSession->teacher_id)->where('user_id', $user->id)->exists()) {
            return true;
        }

        return $user->hasRole('wali_kelas') && DB::table('class_assignments')->where('class_id', $teachingSession->class_id)->where('user_id', $user->id)->where('role', 'wali_kelas')->where('starts_on', '<=', today())->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->exists();
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'guru']);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, TeachingSession $teachingSession): bool
    {
        return $user->hasRole('admin') || ($user->hasRole('guru') && DB::table('teachers')->where('id', $teachingSession->teacher_id)->where('user_id', $user->id)->exists());
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TeachingSession $teachingSession): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, TeachingSession $teachingSession): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, TeachingSession $teachingSession): bool
    {
        return false;
    }
}
