<?php

declare(strict_types=1);

namespace App\Observers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the Visual Board TV Kiosk HR Attendance Summary cache (`hr:kiosk:attendance_summary:{today}`)
 * coherent whenever HR domain records (EmployeeAttendance, Employee, Department, Position) are
 * mutated via Filament Admin or Services.
 */
class HrKioskCacheObserver
{
    private function invalidateTodayAttendanceSummary(): void
    {
        $today = now()->toDateString();

        DB::afterCommit(static function () use ($today): void {
            Cache::forget("hr:kiosk:attendance_summary:{$today}");
        });
    }

    public function saved(Model $model): void
    {
        $this->invalidateTodayAttendanceSummary();
    }

    public function deleted(Model $model): void
    {
        $this->invalidateTodayAttendanceSummary();
    }

    public function restored(Model $model): void
    {
        $this->invalidateTodayAttendanceSummary();
    }

    public function forceDeleted(Model $model): void
    {
        $this->invalidateTodayAttendanceSummary();
    }
}
