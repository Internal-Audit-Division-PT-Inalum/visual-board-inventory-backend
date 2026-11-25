<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domains\Core\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Spatie\Permission\Models\Role;

class RolePolicy
{
    use HandlesAuthorization;

    /**
     * Canonical 4-role RBAC system roles that must never be deleted or force-deleted.
     *
     * @var list<string>
     */
    public const CANONICAL_ROLES = [
        'super_admin',
        'managerial_staff',
        'staff_penyelia',
        'pelaksana_5r',
    ];

    public function viewAny(User $authUser): bool
    {
        return $authUser->hasRole('super_admin');
    }

    public function view(User $authUser, Role $role): bool
    {
        return $authUser->hasRole('super_admin');
    }

    public function create(User $authUser): bool
    {
        return $authUser->hasRole('super_admin');
    }

    public function update(User $authUser, Role $role): bool
    {
        return $authUser->hasRole('super_admin');
    }

    public function delete(User $authUser, Role $role): bool
    {
        if (in_array($role->name, self::CANONICAL_ROLES, true)) {
            return false;
        }

        return $authUser->hasRole('super_admin');
    }

    public function deleteAny(User $authUser): bool
    {
        return $authUser->hasRole('super_admin');
    }

    public function restore(User $authUser, Role $role): bool
    {
        return $authUser->hasRole('super_admin');
    }

    public function forceDelete(User $authUser, Role $role): bool
    {
        if (in_array($role->name, self::CANONICAL_ROLES, true)) {
            return false;
        }

        return $authUser->hasRole('super_admin');
    }

    public function forceDeleteAny(User $authUser): bool
    {
        return $authUser->hasRole('super_admin');
    }

    public function restoreAny(User $authUser): bool
    {
        return $authUser->hasRole('super_admin');
    }

    public function replicate(User $authUser, Role $role): bool
    {
        return $authUser->hasRole('super_admin');
    }

    public function reorder(User $authUser): bool
    {
        return $authUser->hasRole('super_admin');
    }
}
