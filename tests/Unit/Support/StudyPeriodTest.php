<?php

namespace Tests\Unit\Support;

use App\Support\StudyPeriod;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the months of a study (round 3, the user's decision: as Vero)
//  Location: tests/Unit/Support/StudyPeriodTest.php
//
//  A study ends in December of the year in which start + years × 12 − 1 months falls: 12 × years months from January,
//  12 × years + 13 − start month otherwise. It used to be 12 × years months from any start (a July study ended in June).
// ══════════════════════════════════════════════════════════════════
class StudyPeriodTest extends TestCase
{
    /** start, years, months, end date, calendar years, first and last month */
    public static function studies(): array
    {
        return [
            'January, 1 year'   => ['2026-01-01', 1, 12, '2026-12-31', 1, '2026-12'],
            'January, 3 years'  => ['2026-01-01', 3, 36, '2028-12-31', 3, '2028-12'],
            'January, 5 years'  => ['2026-01-01', 5, 60, '2030-12-31', 5, '2030-12'],
            'July, 1 year'      => ['2026-07-01', 1, 18, '2027-12-31', 2, '2027-12'],   // it was 12 months, to June 2027
            'July, 3 years'     => ['2026-07-01', 3, 42, '2029-12-31', 4, '2029-12'],
            'July, 5 years'     => ['2026-07-01', 5, 66, '2031-12-31', 6, '2031-12'],
            'March, 1 year'     => ['2026-03-01', 1, 22, '2027-12-31', 2, '2027-12'],
            'March, 3 years'    => ['2026-03-01', 3, 46, '2029-12-31', 4, '2029-12'],
            'March, 5 years'    => ['2026-03-01', 5, 70, '2031-12-31', 6, '2031-12'],
            'December, 1 year'  => ['2026-12-01', 1, 13, '2027-12-31', 2, '2027-12'],
        ];
    }

    #[DataProvider('studies')]
    public function test_a_study_ends_in_december(string $start, int $years, int $months, string $end, int $calendarYears, string $lastMonth): void
    {
        $study = (object) ['study_start_date' => $start, 'duration_years' => $years];

        $this->assertSame($months, StudyPeriod::monthsFor($start, $years));
        $this->assertSame($months, StudyPeriod::months($study));
        $this->assertSame($end, StudyPeriod::endDateFor($start, $years));
        $this->assertSame((int) substr($end, 0, 4), StudyPeriod::endYear($study));
        $this->assertSame($calendarYears, StudyPeriod::yearsFor($start, $years));
        $this->assertSame($calendarYears, StudyPeriod::years($study));
        $keys = StudyPeriod::monthKeys($study);
        $this->assertCount($months, $keys);
        $this->assertSame(substr($start, 0, 7), $keys[0]);
        $this->assertSame($lastMonth, end($keys));
    }

    public function test_a_january_study_is_as_before(): void
    {
        // the old rule, 12 × years months from the start, for 1 to 20 years
        foreach (range(1, 20) as $years) {
            $old = [];
            $current = Carbon::parse('2026-01-01');
            for ($i = 0; $i < $years * 12; $i++) {
                $old[] = $current->format('Y-m');
                $current->addMonth();
            }
            $this->assertSame($old, StudyPeriod::monthKeys((object) ['study_start_date' => '2026-01-01', 'duration_years' => $years]), "{$years} years");
        }
    }

    public function test_the_model_dates_and_a_missing_start_are_read(): void
    {
        $this->assertSame(18, StudyPeriod::months((object) ['study_start_date' => Carbon::parse('2026-07-01'), 'duration_years' => 1]));
        $this->assertSame(18, StudyPeriod::monthsFor('2026-07', 1), 'a YYYY-MM start');
        $this->assertSame(0, StudyPeriod::months((object) ['study_start_date' => null, 'duration_years' => 3]));
        $this->assertSame([], StudyPeriod::monthKeys((object) ['study_start_date' => '', 'duration_years' => 3]));
        $this->assertSame(0, StudyPeriod::monthsFor('2026-07-01', 0));
    }
}
