<?php

declare(strict_types=1);

namespace App\Services\VisualBoard;

use App\Domains\VisualBoard\Models\MonthlySchedule;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Atomically backfills weekday (Mon–Fri) 5R daily checklist entries across zones
 * with an exact balanced random ratio of `ok_tanpa_5r` vs `ok_dengan_5r` (zero `abnormal`),
 * preserving existing entries by default and marking fully-covered past months as `completed`.
 */
class ChecklistBackfillService
{
    public const STATUS_OK_TANPA_5R = 'ok_tanpa_5r';

    public const STATUS_OK_DENGAN_5R = 'ok_dengan_5r';

    /**
     * Groups all Monday–Friday day numbers inside [$from, $to] by `YYYY-MM-01` period key.
     *
     * @return array<string, array<int, int>>
     */
    public function resolveWeekdaysByMonth(CarbonInterface $from, CarbonInterface $to): array
    {
        $start = Carbon::instance($from)->startOfDay();
        $end = Carbon::instance($to)->startOfDay();

        if ($start->gt($end)) {
            throw new InvalidArgumentException('Tanggal mulai tidak boleh lebih besar dari tanggal akhir.');
        }

        $grouped = [];
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            if ($cursor->isWeekday()) {
                $periodKey = $cursor->copy()->startOfMonth()->toDateString();
                $grouped[$periodKey][] = $cursor->day;
            }
            $cursor->addDay();
        }

        return $grouped;
    }

    /**
     * Backfills weekday 5R daily checklists atomically.
     *
     * @return array{
     *     schedules_processed: int,
     *     records_updated: int,
     *     cells_filled: int,
     *     cells_preserved: int,
     *     ok_tanpa_5r_count: int,
     *     ok_dengan_5r_count: int,
     *     schedules_marked_completed: int
     * }
     */
    public function backfill(
        CarbonInterface $from,
        CarbonInterface $to,
        int $okTanpaPercentage = 80,
        bool $markCompletedPastMonths = true,
        bool $overwriteExisting = false,
        ?int $seed = null,
    ): array {
        if ($okTanpaPercentage < 0 || $okTanpaPercentage > 100) {
            throw new InvalidArgumentException('Persentase ok_tanpa_5r harus berada pada rentang 0 sampai 100.');
        }

        $weekdaysByMonth = $this->resolveWeekdaysByMonth($from, $to);
        $randomizer = $seed !== null
            ? new Randomizer(new Mt19937($seed))
            : new Randomizer;

        $summary = [
            'schedules_processed' => 0,
            'records_updated' => 0,
            'cells_filled' => 0,
            'cells_preserved' => 0,
            'ok_tanpa_5r_count' => 0,
            'ok_dengan_5r_count' => 0,
            'schedules_marked_completed' => 0,
        ];

        if ($weekdaysByMonth === []) {
            return $summary;
        }

        $currentMonthStart = Carbon::now()->startOfMonth();

        DB::transaction(function () use (
            $weekdaysByMonth,
            $okTanpaPercentage,
            $markCompletedPastMonths,
            $overwriteExisting,
            $randomizer,
            $currentMonthStart,
            &$summary
        ): void {
            $periods = array_keys($weekdaysByMonth);

            $schedules = MonthlySchedule::query()
                ->whereIn('period_month', $periods)
                ->with(['zone', 'scheduleRecords'])
                ->orderBy('period_month')
                ->get();

            foreach ($schedules as $schedule) {
                $periodKey = $schedule->period_month->toDateString();
                $targetDays = $weekdaysByMonth[$periodKey] ?? [];
                if ($targetDays === []) {
                    continue;
                }

                $summary['schedules_processed']++;
                $records = $schedule->scheduleRecords;

                /** @var array<string, array<int|string, string>> $recordDaysMap */
                $recordDaysMap = [];
                /** @var array<int, array{record_id: string, day: int}> $slotsToFill */
                $slotsToFill = [];

                foreach ($records as $record) {
                    $existing = $this->normalizeDaysData($record->days_data);
                    $recordDaysMap[$record->id] = $existing;

                    foreach ($targetDays as $dayNum) {
                        $alreadyFilled = isset($existing[$dayNum]) && $existing[$dayNum] !== '';

                        if ($alreadyFilled && ! $overwriteExisting) {
                            $summary['cells_preserved']++;

                            continue;
                        }

                        $slotsToFill[] = [
                            'record_id' => $record->id,
                            'day' => $dayNum,
                        ];
                    }
                }

                $fillCount = count($slotsToFill);
                if ($fillCount > 0) {
                    $pool = $this->buildShuffledStatusPool($fillCount, $okTanpaPercentage, $randomizer);
                    /** @var array<string, bool> $dirtyRecordIds */
                    $dirtyRecordIds = [];

                    foreach ($slotsToFill as $index => $slot) {
                        $status = $pool[$index];
                        $recordId = $slot['record_id'];
                        $dayNum = $slot['day'];

                        $recordDaysMap[$recordId][$dayNum] = $status;
                        $dirtyRecordIds[$recordId] = true;
                        $summary['cells_filled']++;

                        if ($status === self::STATUS_OK_TANPA_5R) {
                            $summary['ok_tanpa_5r_count']++;
                        } else {
                            $summary['ok_dengan_5r_count']++;
                        }
                    }

                    foreach ($records as $record) {
                        if (! isset($dirtyRecordIds[$record->id])) {
                            continue;
                        }

                        $sortedDays = $recordDaysMap[$record->id];
                        ksort($sortedDays, SORT_NUMERIC);

                        $record->update(['days_data' => $sortedDays]);
                        $summary['records_updated']++;
                    }
                }

                if ($markCompletedPastMonths
                    && $schedule->status !== 'completed'
                    && $schedule->period_month->lt($currentMonthStart)
                    && $records->isNotEmpty()
                    && $this->isFullMonthWeekdaysFilled($schedule->period_month, $recordDaysMap)
                ) {
                    $schedule->update(['status' => 'completed']);
                    $summary['schedules_marked_completed']++;
                }
            }
        });

        return $summary;
    }

    /**
     * @return array<int, string>
     */
    private function buildShuffledStatusPool(int $totalSlots, int $okTanpaPercentage, Randomizer $randomizer): array
    {
        $okTanpaCount = (int) round($totalSlots * ($okTanpaPercentage / 100));
        $okDenganCount = $totalSlots - $okTanpaCount;

        $pool = array_merge(
            array_fill(0, $okTanpaCount, self::STATUS_OK_TANPA_5R),
            array_fill(0, $okDenganCount, self::STATUS_OK_DENGAN_5R),
        );

        /** @var array<int, string> $shuffled */
        $shuffled = $randomizer->shuffleArray($pool);

        return $shuffled;
    }

    /**
     * @return array<int|string, string>
     */
    private function normalizeDaysData(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $normalized = [];
        foreach ($raw as $day => $value) {
            if (is_string($value) && trim($value) !== '') {
                $key = is_numeric($day) ? (int) $day : (string) $day;
                $normalized[$key] = trim($value);
            }
        }

        return $normalized;
    }

    /**
     * @param  array<string, array<int|string, string>>  $recordDaysMap
     */
    private function isFullMonthWeekdaysFilled(CarbonInterface $periodMonth, array $recordDaysMap): bool
    {
        $monthStart = Carbon::instance($periodMonth)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $allMonthWeekdays = $this->resolveWeekdaysByMonth($monthStart, $monthEnd);
        $expectedDays = $allMonthWeekdays[$monthStart->toDateString()] ?? [];

        if ($expectedDays === [] || $recordDaysMap === []) {
            return false;
        }

        foreach ($recordDaysMap as $daysData) {
            foreach ($expectedDays as $dayNum) {
                if (! isset($daysData[$dayNum]) || $daysData[$dayNum] === '') {
                    return false;
                }
            }
        }

        return true;
    }
}
