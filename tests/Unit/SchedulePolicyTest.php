<?php

namespace Tests\Unit;

use App\Models\Schedule;
use App\Models\TeachingSession;
use App\Models\User;
use App\Policies\SchedulePolicy;
use App\Policies\TeachingSessionPolicy;
use Mockery;
use Tests\TestCase;

class SchedulePolicyTest extends TestCase
{
    public function test_admin_can_manage_schedules_and_teaching_sessions(): void
    {
        $admin = Mockery::mock(User::class);
        $admin->shouldReceive('hasRole')->with('admin')->andReturn(true);

        $this->assertTrue((new SchedulePolicy)->create($admin));
        $this->assertTrue((new SchedulePolicy)->update($admin, new Schedule));
        $this->assertTrue((new TeachingSessionPolicy)->update($admin, new TeachingSession));
    }

    public function test_users_without_operations_roles_cannot_view_schedules(): void
    {
        $user = Mockery::mock(User::class);
        $user->shouldReceive('hasRole')->andReturn(false);
        $user->shouldReceive('hasAnyRole')->andReturn(false);

        $this->assertFalse((new SchedulePolicy)->viewAny($user));
        $this->assertFalse((new SchedulePolicy)->view($user, new Schedule));
    }
}
