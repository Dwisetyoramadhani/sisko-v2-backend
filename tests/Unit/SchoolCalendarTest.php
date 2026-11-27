<?php

namespace Tests\Unit;

use App\Services\SchoolCalendar;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class SchoolCalendarTest extends TestCase
{
    public function test_school_days_exclude_weekends_and_configured_holidays(): void
    {
        $query = Mockery::mock();
        DB::shouldReceive('table')->once()->with('school_holidays')->andReturn($query);
        $query->shouldReceive('whereBetween')->once()->with('date', ['2026-01-05', '2026-01-11'])->andReturnSelf();
        $query->shouldReceive('pluck')->once()->with('date')->andReturn(collect(['2026-01-07']));

        $this->assertSame(4, (new SchoolCalendar)->countSchoolDays('2026-01-05', '2026-01-11'));
    }
}
