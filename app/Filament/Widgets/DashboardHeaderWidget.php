<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domains\Core\Models\User;
use App\Domains\Inventory\Models\Location;
use App\Filament\Pages\ApprovalCenter;
use App\Filament\Resources\Locations\LocationResource;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class DashboardHeaderWidget extends Widget
{
    protected string $view = 'filament.widgets.dashboard-header';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -4;

    private ?string $cachedRoleName = null;

    public function getUserName(): string
    {
        $user = Auth::user();

        return $user instanceof User ? $user->name : 'User';
    }

    public function getRoleName(): string
    {
        if ($this->cachedRoleName !== null) {
            return $this->cachedRoleName;
        }

        $user = Auth::user();
        if (! $user instanceof User) {
            return $this->cachedRoleName = 'Guest';
        }

        $role = $user->relationLoaded('roles')
            ? $user->getRoleNames()->first()
            : $user->roles()->value('name');

        return $this->cachedRoleName = ucwords(str_replace('_', ' ', is_string($role) ? $role : 'Guest'));
    }

    public function hasDistinctRole(): bool
    {
        return strtolower(trim($this->getUserName())) !== strtolower(trim($this->getRoleName()));
    }

    public function canAccessApprovalCenter(): bool
    {
        return ApprovalCenter::canAccess();
    }

    public function canAccessLocations(): bool
    {
        return Gate::allows('viewAny', Location::class);
    }

    public function getApprovalCenterUrl(): string
    {
        return ApprovalCenter::getUrl();
    }

    public function getLocationsUrl(): string
    {
        return LocationResource::getUrl('index');
    }
}
