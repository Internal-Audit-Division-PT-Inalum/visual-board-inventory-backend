<?php

declare(strict_types=1);

namespace App\Services\Core;

use App\Domains\Core\Models\User;
use App\Domains\HR\Models\Employee;
use App\Domains\Inventory\Models\AssetLoan;
use App\Domains\Inventory\Models\InventoryLedger;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Contracts\Role as RoleContract;
use Spatie\Permission\PermissionRegistrar;

/**
 * Atomic, idempotent production-readiness hygiene service for Divisi Internal Audit PT INALUM.
 *
 * Responsibilities:
 * 1. Safely purges legacy UAT/demo accounts created by `InventoryDemoSeeder` only when they have
 *    zero operational references across HR, Visual Board 5R, and Inventory audit tables.
 * 2. Aligns canonical RBAC roles (`managerial_staff`, `staff_penyelia`, `pelaksana_5r`) for active
 *    non-super_admin IIA employees strictly according to their organizational hierarchy level.
 *
 * @phpstan-type PurgeSummary array{
 *     dummy_employees_removed: int,
 *     dummy_users_removed: int,
 * }
 * @phpstan-type RoleAlignmentSummary array{
 *     managerial_staff_assigned: int,
 *     staff_penyelia_assigned: int,
 *     pelaksana_5r_assigned: int,
 *     super_admins_preserved: int,
 * }
 */
class ProductionHygieneService
{
    /**
     * Known UAT/demo employee namecodes seeded by legacy and numeric `InventoryDemoSeeder` runs.
     *
     * @var list<string>
     */
    public const UAT_DUMMY_NAMECODES = [
        '101001',
        '101002',
        '101003',
        '101004',
        '101005',
        'AUD',
        'BAM',
        'MRA',
        'RDY',
        'SIT',
    ];

    /**
     * Known UAT/demo user emails seeded by legacy and numeric `InventoryDemoSeeder` runs.
     *
     * @var list<string>
     */
    public const UAT_DUMMY_EMAILS = [
        '101001@inalum.id',
        '101002@inalum.id',
        '101003@inalum.id',
        '101004@inalum.id',
        '101005@inalum.id',
        'aud@inalum.id',
        'bam@inalum.id',
        'mra@inalum.id',
        'rdy@inalum.id',
        'sit@inalum.id',
    ];

    /**
     * Atomically purge all known UAT/demo employees and users if and only if they hold zero
     * operational or audit-trail references.
     *
     * @return PurgeSummary
     */
    public function purgeUatDummyAccounts(): array
    {
        /** @var PurgeSummary $summary */
        $summary = DB::transaction(function (): array {
            $dummyEmployees = Employee::withTrashed()
                ->whereIn('namecode', self::UAT_DUMMY_NAMECODES)
                ->get();

            $dummyUsers = User::query()
                ->with('roles')
                ->whereIn('email', self::UAT_DUMMY_EMAILS)
                ->get();

            // Safety guard #1: Never touch super_admin accounts under any circumstance.
            foreach ($dummyUsers as $user) {
                if ($user->hasRole('super_admin')) {
                    throw new DomainException(
                        "Akun {$user->email} memiliki peran super_admin dan dilindungi dari penghapusan otomatis."
                    );
                }
            }

            /** @var list<string> $dummyEmployeeIds */
            $dummyEmployeeIds = $dummyEmployees
                ->pluck('id')
                ->map(static fn (mixed $id): string => (string) $id)
                ->all();

            /** @var list<string> $dummyUserIds */
            $dummyUserIds = $dummyUsers
                ->pluck('id')
                ->map(static fn (mixed $id): string => (string) $id)
                ->all();

            // Safety guard #2: Abort atomically if any operational/audit table still references these accounts.
            $this->assertNoOperationalReferences($dummyEmployeeIds, $dummyUserIds);

            $employeesRemoved = 0;
            foreach ($dummyEmployees as $employee) {
                $employee->forceDelete();
                $employeesRemoved++;
            }

            $usersRemoved = 0;
            foreach ($dummyUsers as $user) {
                $user->tokens()->delete();
                $user->roles()->detach();
                $user->permissions()->detach();
                $user->delete();
                $usersRemoved++;
            }

            return [
                'dummy_employees_removed' => $employeesRemoved,
                'dummy_users_removed' => $usersRemoved,
            ];
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::forget('inventory:kiosk:locations');

        return $summary;
    }

    /**
     * Align canonical RBAC role assignments for active non-super_admin employees based on hierarchy level:
     * - Level 1..4 (Direksi, Komisaris, Kepala Grup, Kepala Divisi, Kepala Departemen) => `managerial_staff`
     * - Level 5 (Kepala Seksi) => `staff_penyelia`
     * - Level 6..7 (Staff, Operator, Administrasi) => `pelaksana_5r`
     *
     * Super admin accounts are strictly preserved untouched.
     *
     * @return RoleAlignmentSummary
     */
    public function alignRealEmployeeRoles(): array
    {
        /** @var RoleAlignmentSummary $summary */
        $summary = DB::transaction(function (): array {
            $managerialAssigned = 0;
            $penyeliaAssigned = 0;
            $pelaksanaAssigned = 0;
            $superAdminsPreserved = 0;

            $users = User::query()
                ->with(['employee', 'roles'])
                ->get();

            foreach ($users as $user) {
                if ($user->hasRole('super_admin')) {
                    foreach ($user->roles as $assignedRole) {
                        if ($assignedRole instanceof RoleContract && $assignedRole->name !== 'super_admin') {
                            $user->removeRole($assignedRole);
                        }
                    }
                    $superAdminsPreserved++;

                    continue;
                }

                $employee = $user->employee;
                if ($employee === null) {
                    continue;
                }

                $targetRole = $this->resolveCanonicalRoleForHierarchyLevel((int) $employee->hierarchy_level);

                $currentRoleNames = [];
                foreach ($user->roles as $assignedRole) {
                    if ($assignedRole instanceof RoleContract) {
                        $currentRoleNames[] = (string) $assignedRole->name;
                    }
                }

                if ($currentRoleNames !== [$targetRole]) {
                    foreach ($user->roles as $assignedRole) {
                        if ($assignedRole instanceof RoleContract && $assignedRole->name !== $targetRole) {
                            $user->removeRole($assignedRole);
                        }
                    }

                    $user->load('roles');

                    if (! $user->hasRole($targetRole)) {
                        $user->assignRole($targetRole);
                    }
                }

                match ($targetRole) {
                    'managerial_staff' => $managerialAssigned++,
                    'staff_penyelia' => $penyeliaAssigned++,
                    default => $pelaksanaAssigned++,
                };
            }

            return [
                'managerial_staff_assigned' => $managerialAssigned,
                'staff_penyelia_assigned' => $penyeliaAssigned,
                'pelaksana_5r_assigned' => $pelaksanaAssigned,
                'super_admins_preserved' => $superAdminsPreserved,
            ];
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $summary;
    }

    private function resolveCanonicalRoleForHierarchyLevel(int $hierarchyLevel): string
    {
        if ($hierarchyLevel <= 4) {
            return 'managerial_staff';
        }

        if ($hierarchyLevel === 5) {
            return 'staff_penyelia';
        }

        return 'pelaksana_5r';
    }

    /**
     * @param  list<string>  $employeeIds
     * @param  list<string>  $userIds
     */
    private function assertNoOperationalReferences(array $employeeIds, array $userIds): void
    {
        if ($employeeIds !== []) {
            $employeeChecks = [
                'employee_attendances' => DB::table('employee_attendances')->whereIn('employee_id', $employeeIds)->count(),
                'zones (PIC)' => DB::table('zones')
                    ->whereIn('pic_utama_id', $employeeIds)
                    ->orWhereIn('pic_pengganti_id', $employeeIds)
                    ->count(),
                'workstations' => DB::table('workstations')->whereIn('employee_id', $employeeIds)->count(),
                'asset_loans' => AssetLoan::query()->whereIn('employee_id', $employeeIds)->count(),
            ];

            foreach ($employeeChecks as $source => $count) {
                if ($count > 0) {
                    throw new DomainException(
                        "Pembersihan dibatalkan: ditemukan {$count} rekaman aktif pada tabel {$source} yang merujuk ke pegawai dummy UAT."
                    );
                }
            }
        }

        if ($userIds !== []) {
            $userChecks = [
                'inventory_ledgers' => InventoryLedger::query()->whereIn('user_id', $userIds)->count(),
                'monthly_schedules' => DB::table('monthly_schedules')->whereIn('created_by', $userIds)->count(),
                'schedule_pics' => DB::table('schedule_pics')->whereIn('pic_id', $userIds)->count(),
                'abnormalities' => DB::table('abnormalities')
                    ->whereIn('pic_id', $userIds)
                    ->orWhereIn('reported_by_id', $userIds)
                    ->orWhereIn('verified_by_staff_id', $userIds)
                    ->orWhereIn('verified_by_ms_id', $userIds)
                    ->count(),
            ];

            foreach ($userChecks as $source => $count) {
                if ($count > 0) {
                    throw new DomainException(
                        "Pembersihan dibatalkan: ditemukan {$count} rekaman aktif pada tabel {$source} yang merujuk ke akun user dummy UAT."
                    );
                }
            }
        }
    }
}
