<?php

declare(strict_types=1);

namespace Tests\Feature\VisualBoard;

use App\Domains\VisualBoard\Models\InspectionCriteria;
use App\Domains\VisualBoard\Models\MonthlySchedule;
use App\Domains\VisualBoard\Models\ScheduleRecord;
use App\Domains\VisualBoard\Models\Zone;
use App\Services\VisualBoard\ChecklistBackfillService;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

test('checklist backfill fills only Mon-Fri weekdays at 80/20 ok ratio, preserves existing data, and marks completed past months', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-23 13:00:00'));

    try {
        $zone = Zone::factory()->create(['name' => 'Zona 1']);
        $criteriaA = InspectionCriteria::create([
            'zone_id' => $zone->id,
            'item_group' => 'Dinding',
            'criteria_code' => 'R-2',
            'description' => 'Kabel tertata rapi',
            'is_active' => true,
        ]);
        $criteriaB = InspectionCriteria::create([
            'zone_id' => $zone->id,
            'item_group' => 'Kursi',
            'criteria_code' => 'R-3',
            'description' => 'Bersih dari debu',
            'is_active' => true,
        ]);

        // September 2026: weekdays 1..25 already filled; 28..30 missing
        $sepSchedule = MonthlySchedule::factory()->create([
            'zone_id' => $zone->id,
            'period_month' => '2026-09-01',
            'status' => 'in_progress',
        ]);
        $sepExisting = [];
        foreach ([1, 2, 3, 4, 7, 8, 9, 10, 11, 14, 15, 16, 17, 18, 21, 22, 23, 24, 25] as $day) {
            $sepExisting[(string) $day] = ChecklistBackfillService::STATUS_OK_TANPA_5R;
        }
        $sepRecA = ScheduleRecord::create([
            'monthly_schedule_id' => $sepSchedule->id,
            'inspection_criteria_id' => $criteriaA->id,
            'days_data' => $sepExisting,
        ]);
        $sepRecB = ScheduleRecord::create([
            'monthly_schedule_id' => $sepSchedule->id,
            'inspection_criteria_id' => $criteriaB->id,
            'days_data' => $sepExisting,
        ]);

        // October 2026: days 1 & 2 manually pre-filled with specific values to verify preservation
        $octSchedule = MonthlySchedule::factory()->create([
            'zone_id' => $zone->id,
            'period_month' => '2026-10-01',
            'status' => 'in_progress',
        ]);
        $octRecA = ScheduleRecord::create([
            'monthly_schedule_id' => $octSchedule->id,
            'inspection_criteria_id' => $criteriaA->id,
            'days_data' => ['1' => 'ok_dengan_5r', '2' => 'ok_tanpa_5r'],
        ]);
        $octRecB = ScheduleRecord::create([
            'monthly_schedule_id' => $octSchedule->id,
            'inspection_criteria_id' => $criteriaB->id,
            'days_data' => [],
        ]);

        // November 2026 (current active month): completely empty
        $novSchedule = MonthlySchedule::factory()->create([
            'zone_id' => $zone->id,
            'period_month' => '2026-11-01',
            'status' => 'in_progress',
        ]);
        $novRecA = ScheduleRecord::create([
            'monthly_schedule_id' => $novSchedule->id,
            'inspection_criteria_id' => $criteriaA->id,
            'days_data' => [],
        ]);
        $novRecB = ScheduleRecord::create([
            'monthly_schedule_id' => $novSchedule->id,
            'inspection_criteria_id' => $criteriaB->id,
            'days_data' => [],
        ]);

        $service = app(ChecklistBackfillService::class);
        $summary = $service->backfill(
            from: Carbon::parse('2026-09-28'),
            to: Carbon::parse('2026-11-22'),
            okTanpaPercentage: 80,
            markCompletedPastMonths: true,
            overwriteExisting: false,
            seed: 20261123,
        );

        // Total weekdays: Sep (3) + Oct (22) + Nov (15) = 40 weekdays × 2 records = 80 slots minus 2 preserved Oct slots = 78 filled
        expect($summary['schedules_processed'])->toBe(3)
            ->and($summary['cells_preserved'])->toBe(2)
            ->and($summary['cells_filled'])->toBe(78)
            ->and($summary['schedules_marked_completed'])->toBe(2);

        $tanpaRatio = $summary['ok_tanpa_5r_count'] / $summary['cells_filled'];
        expect($tanpaRatio)->toBeGreaterThanOrEqual(0.75)
            ->and($tanpaRatio)->toBeLessThanOrEqual(0.85)
            ->and($summary['ok_tanpa_5r_count'] + $summary['ok_dengan_5r_count'])->toBe(78);

        // Verify preservation & weekend exclusion & zero abnormal
        $octRecA->refresh();
        expect($octRecA->days_data['1'])->toBe('ok_dengan_5r')
            ->and($octRecA->days_data['2'])->toBe('ok_tanpa_5r')
            ->and($octRecA->days_data)->not->toHaveKey('3') // Saturday Oct 3
            ->and($octRecA->days_data)->not->toHaveKey('4'); // Sunday Oct 4

        $novRecA->refresh();
        expect($novRecA->days_data)->not->toHaveKey('1')  // Sunday Nov 1
            ->and($novRecA->days_data)->not->toHaveKey('21') // Saturday Nov 21
            ->and($novRecA->days_data)->not->toHaveKey('22') // Sunday Nov 22
            ->and($novRecA->days_data)->not->toHaveKey('23') // Monday Nov 23 (today, outside range)
            ->and(array_keys($novRecA->days_data))->toHaveCount(15);

        foreach ([$sepRecA->refresh(), $sepRecB->refresh(), $octRecA, $octRecB->refresh(), $novRecA, $novRecB->refresh()] as $record) {
            foreach ($record->days_data as $status) {
                expect($status)->toBeIn([
                    ChecklistBackfillService::STATUS_OK_TANPA_5R,
                    ChecklistBackfillService::STATUS_OK_DENGAN_5R,
                ]);
            }
        }

        // Past full months marked completed; current month remains in_progress
        expect($sepSchedule->refresh()->status)->toBe('completed')
            ->and($octSchedule->refresh()->status)->toBe('completed')
            ->and($novSchedule->refresh()->status)->toBe('in_progress');

        // Re-running must be strictly idempotent
        $secondRun = $service->backfill(
            from: Carbon::parse('2026-09-28'),
            to: Carbon::parse('2026-11-22'),
        );
        expect($secondRun['cells_filled'])->toBe(0)
            ->and($secondRun['schedules_marked_completed'])->toBe(0);
    } finally {
        Carbon::setTestNow();
    }
});

test('checklist backfill rejects invalid date range and out-of-bounds ratio', function (): void {
    $service = app(ChecklistBackfillService::class);

    expect(fn () => $service->backfill(Carbon::parse('2026-11-22'), Carbon::parse('2026-09-28')))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $service->backfill(Carbon::parse('2026-09-28'), Carbon::parse('2026-11-22'), 105))
        ->toThrow(InvalidArgumentException::class);
});
