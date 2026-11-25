<?php

declare(strict_types=1);

namespace Tests\Feature\Seeder;

use App\Domains\Core\Models\User;
use App\Domains\HR\Models\Department;
use App\Domains\HR\Models\Employee;
use App\Services\Core\ProductionHygieneService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\IiaActualInventorySeeder;
use Database\Seeders\InventoryDemoSeeder;
use Database\Seeders\ProductionReadinessHygieneSeeder;
use DomainException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

test('production hygiene seeder removes all UAT dummy accounts, retires inventory_admin, and aligns real IIA roles', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(InventoryDemoSeeder::class);
    $this->seed(IiaActualInventorySeeder::class);

    $legacyRole = Role::firstOrCreate(['name' => 'inventory_admin', 'guard_name' => 'web']);
    $dept = Department::firstOrFail();

    // Seed legacy letter-code dummy account as well as real IIA employees across hierarchy levels.
    $legacyDummyUser = User::factory()->create(['email' => 'mra@inalum.id', 'name' => 'Muhammad Ridwan Auditor']);
    $legacyDummyUser->assignRole($legacyRole);
    Employee::create([
        'user_id' => $legacyDummyUser->id,
        'department_id' => $dept->id,
        'namecode' => 'MRA',
        'name' => 'Muhammad Ridwan Auditor',
        'position_title' => 'Staff',
        'hierarchy_level' => 6,
        'is_active' => true,
    ]);

    $kadepUser = User::factory()->create(['email' => '38626004@inalum.id', 'name' => 'Hafidz Arif Purwanto']);
    $kadepUser->assignRole($legacyRole);
    Employee::create([
        'user_id' => $kadepUser->id,
        'department_id' => $dept->id,
        'namecode' => '38626004',
        'name' => 'Hafidz Arif Purwanto',
        'position_title' => 'Kepala Departemen',
        'hierarchy_level' => 4,
        'is_active' => true,
    ]);

    $kasiUser = User::factory()->create(['email' => '39000001@inalum.id', 'name' => 'Kepala Seksi Uji']);
    $kasiUser->assignRole($legacyRole);
    Employee::create([
        'user_id' => $kasiUser->id,
        'department_id' => $dept->id,
        'namecode' => '39000001',
        'name' => 'Kepala Seksi Uji',
        'position_title' => 'Kepala Seksi',
        'hierarchy_level' => 5,
        'is_active' => true,
    ]);

    $staffUser = User::factory()->create(['email' => '39014148@inalum.id', 'name' => 'Arrye Genap Parhusip']);
    $staffUser->assignRole($legacyRole);
    Employee::create([
        'user_id' => $staffUser->id,
        'department_id' => $dept->id,
        'namecode' => '39014148',
        'name' => 'Arrye Genap Parhusip',
        'position_title' => 'Staff',
        'hierarchy_level' => 6,
        'is_active' => true,
    ]);

    $admin = User::with('roles')->where('email', 'admin@admin.com')->firstOrFail();
    $admin->assignRole($legacyRole);

    // Run hygiene seeder twice to prove full idempotency.
    $this->seed(ProductionReadinessHygieneSeeder::class);
    $this->seed(ProductionReadinessHygieneSeeder::class);

    expect(Role::pluck('name')->sort()->values()->all())->toBe([
        'managerial_staff',
        'pelaksana_5r',
        'staff_penyelia',
        'super_admin',
    ]);

    expect(Employee::withTrashed()->whereIn('namecode', ProductionHygieneService::UAT_DUMMY_NAMECODES)->count())->toBe(0)
        ->and(User::whereIn('email', ProductionHygieneService::UAT_DUMMY_EMAILS)->count())->toBe(0)
        ->and(Employee::count())->toBe(3)
        ->and(User::count())->toBe(4);

    $admin->refresh()->load('roles');
    $kadepUser->refresh()->load('roles');
    $kasiUser->refresh()->load('roles');
    $staffUser->refresh()->load('roles');

    expect($admin->getRoleNames()->all())->toBe(['super_admin'])
        ->and($kadepUser->getRoleNames()->all())->toBe(['managerial_staff'])
        ->and($kasiUser->getRoleNames()->all())->toBe(['staff_penyelia'])
        ->and($staffUser->getRoleNames()->all())->toBe(['pelaksana_5r']);
});

test('production hygiene service aborts atomically if a dummy employee holds operational attendance records', function (): void {
    $this->seed(DatabaseSeeder::class);

    $dept = Department::create([
        'name' => 'SIA',
        'division' => 'IIA',
        'is_active' => true,
    ]);

    $dummyUser = User::factory()->create(['email' => '101001@inalum.id']);
    $dummyEmployee = Employee::create([
        'user_id' => $dummyUser->id,
        'department_id' => $dept->id,
        'namecode' => '101001',
        'name' => 'Muhammad Ridwan Auditor',
        'position_title' => 'Lead Auditor Operasional',
        'hierarchy_level' => 2,
        'is_active' => true,
    ]);

    DB::table('employee_attendances')->insert([
        'id' => '01h00000000000000000000001',
        'employee_id' => $dummyEmployee->id,
        'date' => now()->toDateString(),
        'status' => 'present',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => app(ProductionHygieneService::class)->purgeUatDummyAccounts())
        ->toThrow(DomainException::class);

    expect(Employee::where('namecode', '101001')->exists())->toBeTrue()
        ->and(User::where('email', '101001@inalum.id')->exists())->toBeTrue();
});
