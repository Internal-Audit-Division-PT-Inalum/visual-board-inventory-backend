<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Policies;

use App\Domains\Inventory\Models\InventoryLedger;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class InventoryLedgerPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:InventoryLedger');
    }

    public function view(AuthUser $authUser, InventoryLedger $inventoryLedger): bool
    {
        return $authUser->can('View:InventoryLedger');
    }

    public function create(AuthUser $authUser): bool
    {
        return false;
    }

    public function update(AuthUser $authUser, InventoryLedger $inventoryLedger): bool
    {
        return false;
    }

    public function delete(AuthUser $authUser, InventoryLedger $inventoryLedger): bool
    {
        return false;
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return false;
    }

    public function restore(AuthUser $authUser, InventoryLedger $inventoryLedger): bool
    {
        return false;
    }

    public function forceDelete(AuthUser $authUser, InventoryLedger $inventoryLedger): bool
    {
        return false;
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return false;
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return false;
    }

    public function replicate(AuthUser $authUser, InventoryLedger $inventoryLedger): bool
    {
        return false;
    }

    public function reorder(AuthUser $authUser): bool
    {
        return false;
    }
}
