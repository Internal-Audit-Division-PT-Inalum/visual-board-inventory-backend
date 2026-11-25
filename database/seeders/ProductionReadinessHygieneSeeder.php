<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\Core\ProductionHygieneService;
use Illuminate\Database\Seeder;

/**
 * Idempotent production-readiness hygiene seeder:
 * 1. Enforces the 4 canonical RBAC roles and retires deprecated roles (`inventory_admin`).
 * 2. Purges unreferenced UAT/demo accounts created by `InventoryDemoSeeder`.
 * 3. Aligns canonical role assignments for active IIA employees according to hierarchy level.
 */
class ProductionReadinessHygieneSeeder extends Seeder
{
    public function __construct(
        private readonly ProductionHygieneService $hygieneService,
    ) {}

    public function run(): void
    {
        $this->call(RbacSeeder::class);

        $purgeSummary = $this->hygieneService->purgeUatDummyAccounts();
        $roleSummary = $this->hygieneService->alignRealEmployeeRoles();

        if ($this->command !== null) {
            $this->command->info('ProductionReadinessHygieneSeeder selesai dijalankan.');
            $this->command->table(
                ['Metrik Pembersihan & RBAC', 'Jumlah'],
                [
                    ['Pegawai Dummy UAT Dihapus', $purgeSummary['dummy_employees_removed']],
                    ['Akun User Dummy UAT Dihapus', $purgeSummary['dummy_users_removed']],
                    ['Super Admin Dipertahankan', $roleSummary['super_admins_preserved']],
                    ['Role managerial_staff Ditetapkan', $roleSummary['managerial_staff_assigned']],
                    ['Role staff_penyelia Ditetapkan', $roleSummary['staff_penyelia_assigned']],
                    ['Role pelaksana_5r Ditetapkan', $roleSummary['pelaksana_5r_assigned']],
                ]
            );
        }
    }
}
