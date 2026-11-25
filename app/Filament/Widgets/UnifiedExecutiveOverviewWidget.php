<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domains\Inventory\Models\AssetLoan;
use App\Domains\Inventory\Models\Item;
use App\Domains\VisualBoard\Models\Abnormality;
use App\Domains\VisualBoard\Models\MonthlySchedule;
use App\Filament\Pages\ApprovalCenter;
use App\Filament\Resources\AssetLoans\AssetLoanResource;
use App\Filament\Resources\Items\ItemResource;
use App\Services\Core\DashboardMetricsService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Gate;

/**
 * Minimalist role-aware executive overview consolidating Inventory & 5R telemetry.
 */
class UnifiedExecutiveOverviewWidget extends BaseWidget
{
    protected static ?int $sort = -3;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '60s';

    /**
     * @return int|array<string, ?int>
     */
    protected function getColumns(): int|array
    {
        $visibleCards = count($this->getCachedStats());

        return [
            'default' => 1,
            'sm' => min(2, max(1, $visibleCards)),
            'xl' => min(4, max(1, $visibleCards)),
        ];
    }

    protected function getStats(): array
    {
        $canViewItems = Gate::allows('viewAny', Item::class);
        $canViewLoans = Gate::allows('viewAny', AssetLoan::class);
        $canViewAbnormalities = Gate::allows('viewAny', Abnormality::class);
        $canViewSchedules = Gate::allows('viewAny', MonthlySchedule::class);

        if (! $canViewItems && ! $canViewLoans && ! $canViewAbnormalities && ! $canViewSchedules) {
            return [];
        }

        $metrics = app(DashboardMetricsService::class)->getExecutiveOverview();
        $stats = [];

        if ($canViewItems) {
            $cabinetMeta = $metrics['total_racks'] > 0
                ? "{$metrics['total_cabinets']} Lemari ({$metrics['total_racks']} Rak)"
                : "{$metrics['total_cabinets']} Lokasi";

            $inventoryDescription = $metrics['critical_stock_items'] > 0
                ? number_format($metrics['critical_stock_items'], 0, ',', '.') . " perlu restock • {$cabinetMeta}"
                : "Semua stok aman • {$cabinetMeta}";

            $stats[] = Stat::make('Katalog Inventaris', number_format($metrics['total_items'], 0, ',', '.') . ' Barang')
                ->description($inventoryDescription)
                ->descriptionIcon($metrics['critical_stock_items'] > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
                ->color($metrics['critical_stock_items'] > 0 ? 'warning' : 'success')
                ->url(ItemResource::getUrl('index'));
        }

        if ($canViewLoans) {
            $loanDescription = $metrics['overdue_loans'] > 0
                ? number_format($metrics['overdue_loans'], 0, ',', '.') . ' transaksi overdue (≥ 7 hari)'
                : 'Tidak ada pinjaman overdue';

            $stats[] = Stat::make('Peminjaman Aset', number_format($metrics['borrowed_units'], 0, ',', '.') . ' Unit')
                ->description($loanDescription)
                ->descriptionIcon($metrics['overdue_loans'] > 0 ? 'heroicon-m-clock' : 'heroicon-m-arrow-up-right')
                ->color($metrics['overdue_loans'] > 0 ? 'danger' : ($metrics['borrowed_units'] > 0 ? 'info' : 'gray'))
                ->url(AssetLoanResource::getUrl('index'));
        }

        if ($canViewAbnormalities) {
            $abnormalityDescription = $metrics['total_abnormalities'] > 0
                ? "{$metrics['in_progress_abnormalities']} diproses • {$metrics['resolved_abnormalities']} selesai ({$metrics['resolution_rate']}%)"
                : 'Area 5R bersih • 0 temuan aktif';

            $stats[] = Stat::make('Temuan 5R Aktif', number_format($metrics['open_abnormalities'], 0, ',', '.') . ' Terbuka')
                ->description($abnormalityDescription)
                ->descriptionIcon($metrics['open_abnormalities'] > 0 ? 'heroicon-m-exclamation-circle' : 'heroicon-m-shield-check')
                ->color($metrics['open_abnormalities'] > 0 ? 'danger' : 'success')
                ->url(route('filament.admin.resources.abnormalities.index'));
        }

        if ($canViewSchedules) {
            $scheduleDescription = $metrics['pending_approval_schedules'] > 0
                ? "{$metrics['in_progress_schedules']} berjalan • {$metrics['pending_approval_schedules']} menunggu approval"
                : "{$metrics['in_progress_schedules']} berjalan • Semua disetujui";

            $scheduleUrl = ($metrics['pending_approval_schedules'] > 0 && ApprovalCenter::canAccess())
                ? ApprovalCenter::getUrl()
                : route('filament.admin.resources.monthly-schedules.index');

            $stats[] = Stat::make('Jadwal 5R', number_format($metrics['completed_schedules'], 0, ',', '.') . ' Selesai')
                ->description($scheduleDescription)
                ->descriptionIcon($metrics['pending_approval_schedules'] > 0 ? 'heroicon-m-clock' : 'heroicon-m-calendar-days')
                ->color($metrics['pending_approval_schedules'] > 0 ? 'warning' : 'primary')
                ->url($scheduleUrl);
        }

        return $stats;
    }
}
