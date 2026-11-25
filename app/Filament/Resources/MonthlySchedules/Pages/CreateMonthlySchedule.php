<?php

namespace App\Filament\Resources\MonthlySchedules\Pages;

use App\Domains\VisualBoard\Models\InspectionCriteria;
use App\Domains\VisualBoard\Models\MonthlySchedule;
use App\Domains\VisualBoard\Models\ScheduleRecord;
use App\Filament\Resources\MonthlySchedules\MonthlyScheduleResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\DB;

class CreateMonthlySchedule extends CreateRecord
{
    protected static string $resource = MonthlyScheduleResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        $monthlySchedule = $this->record;
        if (! $monthlySchedule instanceof MonthlySchedule) {
            return;
        }

        DB::transaction(function () use ($monthlySchedule): void {
            $activeCriteria = InspectionCriteria::where('zone_id', $monthlySchedule->zone_id)
                ->where('is_active', true)
                ->get();

            foreach ($activeCriteria as $criteria) {
                ScheduleRecord::firstOrCreate(
                    [
                        'monthly_schedule_id' => $monthlySchedule->id,
                        'inspection_criteria_id' => $criteria->id,
                    ],
                    [
                        'days_data' => [],
                    ]
                );
            }
        });
    }
}
