<?php

declare(strict_types=1);

namespace App\Services\Core;

use App\Domains\Core\Models\User;
use App\Domains\Inventory\Models\AssetLoan;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\Location;
use App\Domains\VisualBoard\Models\Abnormality;
use App\Domains\VisualBoard\Models\MonthlySchedule;
use Illuminate\Database\Eloquent\Builder;

/**
 * Aggregates executive KPI metrics and user-scoped pending action-queue visibility
 * for the Filament admin dashboard without triggering lazy-loading violations.
 */
class DashboardMetricsService
{
    /**
     * @return array{
     *     total_items: int,
     *     critical_stock_items: int,
     *     total_cabinets: int,
     *     total_racks: int,
     *     borrowed_units: int,
     *     overdue_loans: int,
     *     open_abnormalities: int,
     *     in_progress_abnormalities: int,
     *     resolved_abnormalities: int,
     *     total_abnormalities: int,
     *     resolution_rate: int,
     *     completed_schedules: int,
     *     in_progress_schedules: int,
     *     pending_approval_schedules: int
     * }
     */
    public function getExecutiveOverview(): array
    {
        // Single-pass conditional aggregation reduces 12 SQL roundtrips down to 5.
        $itemStats = Item::query()
            ->where('is_active', true)
            ->selectRaw("
                COUNT(*) as total_items,
                COALESCE(SUM(CASE WHEN current_stock <= minimum_stock THEN 1 ELSE 0 END), 0) as critical_stock_items,
                COUNT(DISTINCT CASE WHEN rack_code IS NOT NULL AND rack_code != '' THEN CONCAT(location_id, ':', rack_code) END) as total_racks
            ")
            ->toBase()
            ->first();

        $totalItems = (int) ($itemStats->total_items ?? 0);
        $criticalStockItems = (int) ($itemStats->critical_stock_items ?? 0);
        $totalRacks = (int) ($itemStats->total_racks ?? 0);
        $totalCabinets = Location::where('is_active', true)->count();

        $overdueThreshold = now()->subDays(7)->toDateTimeString();
        $loanStats = AssetLoan::query()
            ->whereNull('fully_returned_at')
            ->selectRaw(
                'COALESCE(SUM(quantity - returned_quantity), 0) as borrowed_units, COALESCE(SUM(CASE WHEN borrowed_at <= ? THEN 1 ELSE 0 END), 0) as overdue_loans',
                [$overdueThreshold]
            )
            ->toBase()
            ->first();

        $borrowedUnits = (int) ($loanStats->borrowed_units ?? 0);
        $overdueLoans = (int) ($loanStats->overdue_loans ?? 0);

        $abnormalityStats = Abnormality::query()
            ->selectRaw("
                COALESCE(SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END), 0) as open_count,
                COALESCE(SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END), 0) as in_progress_count,
                COALESCE(SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END), 0) as resolved_count
            ")
            ->toBase()
            ->first();

        $openAbnormalities = (int) ($abnormalityStats->open_count ?? 0);
        $inProgressAbnormalities = (int) ($abnormalityStats->in_progress_count ?? 0);
        $resolvedAbnormalities = (int) ($abnormalityStats->resolved_count ?? 0);
        $totalAbnormalities = $openAbnormalities + $inProgressAbnormalities + $resolvedAbnormalities;
        $resolutionRate = $totalAbnormalities > 0
            ? (int) round(($resolvedAbnormalities / $totalAbnormalities) * 100)
            : 0;

        $scheduleStats = MonthlySchedule::query()
            ->selectRaw("
                COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) as completed_count,
                COALESCE(SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END), 0) as in_progress_count,
                COALESCE(SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END), 0) as draft_count
            ")
            ->toBase()
            ->first();

        $completedSchedules = (int) ($scheduleStats->completed_count ?? 0);
        $inProgressSchedules = (int) ($scheduleStats->in_progress_count ?? 0);
        $pendingApprovalSchedules = (int) ($scheduleStats->draft_count ?? 0);

        return [
            'total_items' => $totalItems,
            'critical_stock_items' => $criticalStockItems,
            'total_cabinets' => $totalCabinets,
            'total_racks' => $totalRacks,
            'borrowed_units' => $borrowedUnits,
            'overdue_loans' => $overdueLoans,
            'open_abnormalities' => $openAbnormalities,
            'in_progress_abnormalities' => $inProgressAbnormalities,
            'resolved_abnormalities' => $resolvedAbnormalities,
            'total_abnormalities' => $totalAbnormalities,
            'resolution_rate' => $resolutionRate,
            'completed_schedules' => $completedSchedules,
            'in_progress_schedules' => $inProgressSchedules,
            'pending_approval_schedules' => $pendingApprovalSchedules,
        ];
    }

    /**
     * Determines which action-queue table widgets currently have actionable records
     * for the authenticated user so empty tables never clutter the dashboard.
     *
     * @return array{my_work: bool, pending_schedules: bool, pending_abnormalities: bool}
     */
    public function getActionQueueVisibility(?User $user): array
    {
        if (! $user instanceof User) {
            return [
                'my_work' => false,
                'pending_schedules' => false,
                'pending_abnormalities' => false,
            ];
        }

        $hasMyWork = Abnormality::query()
            ->where('status', '!=', 'resolved')
            ->where(function (Builder $query) use ($user): void {
                $query->where('pic_id', $user->id)
                    ->orWhere('reported_by_id', $user->id);
            })
            ->exists();

        $hasPendingSchedules = MonthlySchedule::query()
            ->pendingApproval($user)
            ->visibleForApprovalQueue($user)
            ->exists();

        $hasPendingAbnormalities = Abnormality::query()
            ->pendingVerification()
            ->visibleForVerificationQueue($user)
            ->exists();

        return [
            'my_work' => $hasMyWork,
            'pending_schedules' => $hasPendingSchedules,
            'pending_abnormalities' => $hasPendingAbnormalities,
        ];
    }
}
