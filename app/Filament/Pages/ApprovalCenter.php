<?php

namespace App\Filament\Pages;

use App\Domains\Core\Models\User;
use App\Domains\VisualBoard\Models\Abnormality;
use App\Domains\VisualBoard\Models\MonthlySchedule;
use App\Domains\VisualBoard\Models\Zone;
use App\Filament\Widgets\PendingAbnormalitiesTable;
use App\Filament\Widgets\PendingMonthlySchedulesTable;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class ApprovalCenter extends Page
{
    public static function isApproverOrZonePic(?User $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if ($user->hasAnyRole(['super_admin', 'managerial_staff', 'staff_penyelia'])) {
            return true;
        }

        $employeeId = $user->employee()->value('id');
        if ($employeeId === null) {
            return false;
        }

        return Zone::query()
            ->where(function ($query) use ($employeeId): void {
                $query->where('pic_utama_id', $employeeId)
                    ->orWhere('pic_pengganti_id', $employeeId);
            })
            ->exists();
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && self::isApproverOrZonePic($user);
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        if (! $user instanceof User || ! self::isApproverOrZonePic($user)) {
            return null;
        }

        $pendingCount = MonthlySchedule::query()
            ->pendingApproval($user)
            ->visibleForApprovalQueue($user)
            ->count();

        $pendingCount += Abnormality::query()
            ->pendingVerification()
            ->visibleForVerificationQueue($user)
            ->count();

        return $pendingCount > 0 ? (string) $pendingCount : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public function getTitle(): string|Htmlable
    {
        return 'Approval Center';
    }

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-check-badge';
    }

    public static function getNavigationLabel(): string
    {
        return 'Approval Center';
    }

    public static function getNavigationSort(): ?int
    {
        return 6;
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Visual Board 5R';
    }

    public function getHeading(): string|Htmlable
    {
        return 'Approval Center';
    }

    protected function getHeaderWidgets(): array
    {
        return [
            PendingMonthlySchedulesTable::class,
            PendingAbnormalitiesTable::class,
        ];
    }
}
