<?php

namespace Tests\Feature\Filament;

use App\Domains\Core\Models\User;
use App\Domains\Inventory\Models\AssetLoan;
use App\Domains\Inventory\Models\InventoryLedger;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\Location;
use App\Domains\VisualBoard\Models\Abnormality;
use App\Domains\VisualBoard\Models\MonthlySchedule;
use App\Domains\VisualBoard\Models\Zone;
use App\Filament\Pages\CustomDashboard;
use App\Filament\Resources\Items\Pages\ListItems;
use App\Filament\Widgets\CriticalStockAlertTableWidget;
use App\Filament\Widgets\DashboardHeaderWidget;
use App\Filament\Widgets\MyWorkListWidget;
use App\Filament\Widgets\PendingAbnormalitiesTable;
use App\Filament\Widgets\PendingMonthlySchedulesTable;
use App\Filament\Widgets\UnifiedExecutiveOverviewWidget;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
});

test('unified executive overview widget displays accurate 4-card metrics across inventory and 5r domains', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $cabinet = Location::factory()->create(['name' => 'Lemari B', 'code' => 'LEMARI-B', 'is_active' => true]);

    Item::factory()->create([
        'location_id' => $cabinet->id,
        'rack_code' => 'B2-I',
        'is_active' => true,
        'current_stock' => 2,
        'minimum_stock' => 5,
    ]);

    $safeItem = Item::factory()->create([
        'location_id' => $cabinet->id,
        'rack_code' => 'B2-A',
        'type' => 'asset',
        'is_active' => true,
        'current_stock' => 15,
        'minimum_stock' => 5,
    ]);

    $borrowLedger = InventoryLedger::factory()->create([
        'item_id' => $safeItem->id,
        'type' => 'borrow',
    ]);

    AssetLoan::factory()->overdue()->create([
        'item_id' => $safeItem->id,
        'borrow_ledger_id' => $borrowLedger->id,
        'quantity' => 3,
        'returned_quantity' => 1,
        'borrowed_at' => now()->subDays(9),
        'fully_returned_at' => null,
    ]);

    $zone = Zone::factory()->create();

    Abnormality::factory()->create(['zone_id' => $zone->id, 'status' => 'open']);
    Abnormality::factory()->create(['zone_id' => $zone->id, 'status' => 'resolved']);

    MonthlySchedule::factory()->create(['zone_id' => $zone->id, 'period_month' => '2026-08-01', 'status' => 'completed']);
    MonthlySchedule::factory()->create(['zone_id' => $zone->id, 'period_month' => '2026-09-01', 'status' => 'completed']);
    MonthlySchedule::factory()->create(['zone_id' => $zone->id, 'period_month' => '2026-10-01', 'status' => 'in_progress']);
    MonthlySchedule::factory()->create(['zone_id' => $zone->id, 'period_month' => '2026-11-01', 'status' => 'draft']);

    $this->actingAs($admin);

    Livewire::test(UnifiedExecutiveOverviewWidget::class)
        ->assertSuccessful()
        ->assertSee('Katalog Inventaris')
        ->assertSee('2 Barang')
        ->assertSee('1 perlu restock')
        ->assertSee('1 Lemari (2 Rak)')
        ->assertSee('Peminjaman Aset')
        ->assertSee('2 Unit')
        ->assertSee('1 transaksi overdue')
        ->assertSee('Temuan 5R Aktif')
        ->assertSee('1 Terbuka')
        ->assertSee('50%')
        ->assertSee('Jadwal 5R')
        ->assertSee('2 Selesai')
        ->assertSee('1 berjalan')
        ->assertSee('1 menunggu approval');
});

test('critical stock alert table widget displays cabinet with rack code and excludes safe or inactive items', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $location = Location::factory()->create(['name' => 'Lemari B', 'code' => 'LEMARI-B']);

    $criticalItemA = Item::factory()->create([
        'name' => 'Kabel UTP Cat 6',
        'location_id' => $location->id,
        'rack_code' => 'B2-I',
        'current_stock' => 1,
        'minimum_stock' => 10,
        'is_active' => true,
    ]);

    $criticalItemB = Item::factory()->create([
        'name' => 'RJ-45 Modular Plug',
        'location_id' => $location->id,
        'rack_code' => 'B3-A',
        'current_stock' => 5,
        'minimum_stock' => 20,
        'is_active' => true,
    ]);

    $safeItem = Item::factory()->create([
        'name' => 'Kertas A4 Sinar Dunia',
        'location_id' => $location->id,
        'rack_code' => 'B2-A',
        'current_stock' => 50,
        'minimum_stock' => 10,
        'is_active' => true,
    ]);

    $inactiveCriticalItem = Item::factory()->create([
        'name' => 'Barang Usang Non-Aktif',
        'location_id' => $location->id,
        'rack_code' => 'B1-A',
        'current_stock' => 0,
        'minimum_stock' => 5,
        'is_active' => false,
    ]);

    $this->actingAs($admin);

    Livewire::test(CriticalStockAlertTableWidget::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$criticalItemA, $criticalItemB])
        ->assertCanNotSeeTableRecords([$safeItem, $inactiveCriticalItem])
        ->assertSee('Lemari B • Rak B2-I');
});

test('critical stock alert table widget allows authorized admin to adjust stock with audit trail', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $item = Item::factory()->create([
        'name' => 'Harddisk Eksternal 2TB',
        'current_stock' => 1,
        'minimum_stock' => 5,
        'unit' => 'Unit',
        'is_active' => true,
    ]);

    $this->actingAs($admin);

    Livewire::test(CriticalStockAlertTableWidget::class)
        ->callTableAction('adjust_stock', $item, [
            'counted_quantity' => 12,
            'reason' => 'Stock opname kuartal 4 hasil verifikasi fisik',
        ])
        ->assertHasNoTableActionErrors();

    $item->refresh();
    expect($item->current_stock)->toBe(12);

    $this->assertDatabaseHas('inventory_ledgers', [
        'item_id' => $item->id,
        'type' => 'adjustment',
        'quantity' => 11,
        'stock_before' => 1,
        'stock_after' => 12,
    ]);
});

test('items table can filter by critical stock using ternary filter', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $criticalItem = Item::factory()->create([
        'current_stock' => 2,
        'minimum_stock' => 10,
        'is_active' => true,
    ]);

    $safeItem = Item::factory()->create([
        'current_stock' => 30,
        'minimum_stock' => 5,
        'is_active' => true,
    ]);

    $this->actingAs($admin);

    Livewire::test(ListItems::class)
        ->filterTable('critical_stock', '1')
        ->assertCanSeeTableRecords([$criticalItem])
        ->assertCanNotSeeTableRecords([$safeItem]);
});

test('custom dashboard renders minimalist layout and only surfaces non-empty action queue widgets', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $this->actingAs($admin);

    $dashboard = new CustomDashboard;

    // 1. Clean baseline: no pending queues -> only Header + Unified 4-Card KPI + Critical Stock table
    $emptyStateWidgets = $dashboard->getWidgets();
    expect($emptyStateWidgets)->toBe([
        DashboardHeaderWidget::class,
        UnifiedExecutiveOverviewWidget::class,
        CriticalStockAlertTableWidget::class,
    ]);

    Livewire::test(CustomDashboard::class)
        ->assertSuccessful();

    // 2. When actionable queues exist -> pending schedule, abnormality, and my-work widgets appear automatically
    $zone = Zone::factory()->create();
    MonthlySchedule::factory()->create([
        'zone_id' => $zone->id,
        'status' => 'draft',
    ]);
    Abnormality::factory()->create([
        'zone_id' => $zone->id,
        'pic_id' => $admin->id,
        'status' => 'open',
        'verified_by_staff_id' => null,
        'verified_by_ms_id' => null,
    ]);

    $activeStateWidgets = $dashboard->getWidgets();
    expect($activeStateWidgets)->toContain(MyWorkListWidget::class)
        ->and($activeStateWidgets)->toContain(PendingMonthlySchedulesTable::class)
        ->and($activeStateWidgets)->toContain(PendingAbnormalitiesTable::class);

    Livewire::test(CustomDashboard::class)
        ->assertSuccessful();
});
