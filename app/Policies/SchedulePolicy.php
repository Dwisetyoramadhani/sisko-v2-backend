<?php

namespace App\Policies;

use App\Models\Schedule;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SchedulePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'guru', 'wali_kelas', 'sekretaris_kelas']);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Schedule $schedule): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        if ($user->hasRole('guru') && DB::table('teachers')->where('id', $schedule->teacher_id)->where('user_id', $user->id)->exists()) {
            return true;
        }

        return $user->hasAnyRole(['wali_kelas', 'sekretaris_kelas']) && DB::table('class_assignments')
            ->where('class_id', $schedule->class_id)->where('user_id', $user->id)
            ->whereIn('role', array_values(array_intersect(['wali_kelas', 'sekretaris_kelas'], $user->roles()->pluck('name')->all())))
            ->where('starts_on', '<=', today())->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', today()))->exists();
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Schedule $schedule): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Schedule $schedule): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Schedule $schedule): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Schedule $schedule): bool
    {
        return false;
    }
}
