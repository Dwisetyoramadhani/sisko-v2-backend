<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SchoolCalendar
{
    public function countSchoolDays(string $start, string $end): int
    {
        $holidays = DB::table('school_holidays')->whereBetween('date', [$start, $end])->pluck('date')->all();
        $holidaySet = array_fill_keys($holidays, true);
        $days = 0;
        for ($date = CarbonImmutable::parse($start); $date->lte(CarbonImmutable::parse($end)); $date = $date->addDay()) {
            if ($date->isWeekday() && ! isset($holidaySet[$date->toDateString()])) {
                $days++;
            }
        }

        return $days;
    }
}
