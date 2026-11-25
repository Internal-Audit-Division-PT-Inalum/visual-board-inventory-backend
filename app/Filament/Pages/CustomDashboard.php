<?php

namespace App\Filament\Pages;

use App\Domains\Core\Models\User;
use App\Filament\Widgets\CriticalStockAlertTableWidget;
use App\Filament\Widgets\DashboardHeaderWidget;
use App\Filament\Widgets\MyWorkListWidget;
use App\Filament\Widgets\PendingAbnormalitiesTable;
use App\Filament\Widgets\PendingMonthlySchedulesTable;
use App\Filament\Widgets\UnifiedExecutiveOverviewWidget;
use App\Services\Core\DashboardMetricsService;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;

class CustomDashboard extends BaseDashboard
{
    public function getHeading(): string|Htmlable
    {
        return '';
    }

    public function getColumns(): int|array
    {
        return 12;
    }

    public function getWidgets(): array
    {
        $widgets = [
            DashboardHeaderWidget::class,
            UnifiedExecutiveOverviewWidget::class,
        ];

        if (CriticalStockAlertTableWidget::canView()) {
            $widgets[] = CriticalStockAlertTableWidget::class;
        }

        $user = Auth::user();
        $visibility = app(DashboardMetricsService::class)->getActionQueueVisibility(
            $user instanceof User ? $user : null
        );

        if ($visibility['my_work'] && MyWorkListWidget::canView()) {
            $widgets[] = MyWorkListWidget::class;
        }

        if ($visibility['pending_schedules'] && PendingMonthlySchedulesTable::canView()) {
            $widgets[] = PendingMonthlySchedulesTable::class;
        }

        if ($visibility['pending_abnormalities'] && PendingAbnormalitiesTable::canView()) {
            $widgets[] = PendingAbnormalitiesTable::class;
        }

        return $widgets;
    }
}
