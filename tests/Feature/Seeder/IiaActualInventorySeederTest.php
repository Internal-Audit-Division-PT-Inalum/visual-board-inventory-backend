<?php

declare(strict_types=1);

namespace Tests\Feature\Seeder;

use App\Domains\Core\Models\User;
use App\Domains\HR\Models\Employee;
use App\Domains\Inventory\Data\IiaActualCatalog;
use App\Domains\Inventory\Models\AssetLoan;
use App\Domains\Inventory\Models\AssetLoanReturn;
use App\Domains\Inventory\Models\InventoryLedger;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\Location;
use App\Domains\VisualBoard\Models\Workstation;
use App\Domains\VisualBoard\Models\Zone;
use App\Exports\StockOpnameExport;
use App\Services\Inventory\ActualInventorySyncService;
use App\Services\Inventory\InventoryService;
use Database\Seeders\IiaActualInventorySeeder;
use Database\Seeders\InventoryDemoSeeder;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

test('canonical IIA actual catalog has exact 2 cabinet locations, 13 racks, 57 unique SKUs, and valid invariants', function (): void {
    $locations = IiaActualCatalog::locations();
    $items = IiaActualCatalog::items();

    expect($locations)->toHaveCount(2)
        ->and($items)->toHaveCount(57);

    $locationCodes = array_column($locations, 'code');
    expect($locationCodes)->toBe(['LEMARI-A', 'LEMARI-B']);

    $skus = array_column($items, 'sku');
    expect(array_unique($skus))->toHaveCount(57);

    $perCabinetCounts = [];
    $perRackCounts = [];

    foreach ($items as $item) {
        expect(in_array($item['location_code'], $locationCodes, true))->toBeTrue()
            ->and(trim($item['rack_code']))->not->toBeEmpty()
            ->and(in_array($item['type'], ['consumable', 'asset'], true))->toBeTrue()
            ->and($item['current_stock'])->toBeGreaterThanOrEqual(0)
            ->and($item['minimum_stock'])->toBeGreaterThanOrEqual(0)
            ->and(trim($item['unit']))->not->toBeEmpty();

        $perCabinetCounts[$item['location_code']] = ($perCabinetCounts[$item['location_code']] ?? 0) + 1;
        $perRackCounts[$item['rack_code']] = ($perRackCounts[$item['rack_code']] ?? 0) + 1;
    }

    expect($perCabinetCounts)->toEqual([
        'LEMARI-A' => 11,
        'LEMARI-B' => 46,
    ])->and($perRackCounts)->toEqual([
        'A1' => 1,
        'A2-I' => 1,
        'A2-A' => 1,
        'A3-I' => 3,
        'A3-A' => 4,
        'A4' => 1,
        'B1-I' => 1,
        'B1-A' => 3,
        'B2-I' => 16,
        'B2-A' => 12,
        'B3-I' => 5,
        'B3-A' => 8,
        'B4' => 1,
    ]);
});

test('seeder replaces legacy dummy inventory with 2 cabinet QR locations while keeping users and employees intact', function (): void {
    $this->seed(InventoryDemoSeeder::class);

    $usersBefore = User::count();
    $employeesBefore = Employee::count();

    expect(Location::count())->toBe(3)
        ->and(Item::count())->toBe(11)
        ->and(AssetLoan::count())->toBe(4);

    Cache::put('inventory:kiosk:locations', ['stale' => true], now()->addMinutes(5));

    $this->seed(IiaActualInventorySeeder::class);

    expect(Location::withTrashed()->count())->toBe(2)
        ->and(Item::withTrashed()->count())->toBe(57)
        ->and(AssetLoan::count())->toBe(0)
        ->and(AssetLoanReturn::count())->toBe(0)
        ->and(InventoryLedger::count())->toBe(57)
        ->and(User::count())->toBe($usersBefore)
        ->and(Employee::count())->toBe($employeesBefore)
        ->and(Cache::has('inventory:kiosk:locations'))->toBeFalse();

    expect(Location::withTrashed()->whereIn('code', ['RAK-ATK-01', 'RAK-ELK-02', 'RAK-K3-03'])->count())->toBe(0)
        ->and(Item::withTrashed()->whereIn('sku', ['ATK-KTS-A4', 'AST-LPT-001', 'K3-MSK-N95'])->count())->toBe(0);
});

test('lemari B min-stock racks strictly match MIN without buffer and stock opname export includes cabinet and rack', function (): void {
    User::factory()->create();

    $this->seed(IiaActualInventorySeeder::class);

    $minStockItems = Item::whereIn('rack_code', ['B2-I', 'B2-A', 'B3-I'])->get();
    expect($minStockItems)->toHaveCount(33);

    foreach ($minStockItems as $item) {
        expect($item->current_stock)->toBe($item->minimum_stock)
            ->and($item->current_stock)->toBeGreaterThan(0);
    }

    $tisu = Item::with('location')->where('sku', 'LMB-TSU-01')->firstOrFail();
    expect($tisu->name)->toBe('Tisu')
        ->and($tisu->type)->toBe('consumable')
        ->and($tisu->current_stock)->toBe(3)
        ->and($tisu->minimum_stock)->toBe(3)
        ->and($tisu->location->code)->toBe('LEMARI-B')
        ->and($tisu->rack_code)->toBe('B3-A')
        ->and($tisu->ledgers()->count())->toBe(1);

    $plakat = Item::with('location')->where('sku', 'LMB-PLK-01')->firstOrFail();
    expect($plakat->current_stock)->toBe(2)
        ->and($plakat->minimum_stock)->toBe(1)
        ->and($plakat->location->code)->toBe('LEMARI-B')
        ->and($plakat->rack_code)->toBe('B1-I');

    $snackA1 = Item::with('location')->where('sku', 'LMA-SNK-A1')->firstOrFail();
    expect($snackA1->location->code)->toBe('LEMARI-A')
        ->and($snackA1->rack_code)->toBe('A1')
        ->and($snackA1->current_stock)->toBe(1)
        ->and($snackA1->minimum_stock)->toBe(0);

    $export = new StockOpnameExport('Auditor Uji');
    $mappedRow = $export->map($tisu);
    expect($mappedRow[4])->toBe('Lemari B — Rak B3-A');
});

test('re-running seeder is idempotent and preserves live operational stock and ledger history', function (): void {
    $this->seed(InventoryDemoSeeder::class);
    $this->seed(IiaActualInventorySeeder::class);

    $actor = User::where('email', '101001@inalum.id')->firstOrFail();
    $inventoryService = app(InventoryService::class);

    $inventoryService->takeItem('LMB-TPX-01', 1, $actor->id, 'Dipakai ruang audit');
    $inventoryService->borrowItem('LMA-APD-A4', 2, $actor->id, 'Inspeksi lapangan smelter');

    $tipexBefore = Item::where('sku', 'LMB-TPX-01')->firstOrFail()->current_stock;
    $apdBefore = Item::where('sku', 'LMA-APD-A4')->firstOrFail()->current_stock;
    $ledgersBefore = InventoryLedger::count();
    $loansBefore = AssetLoan::count();

    expect($tipexBefore)->toBe(2)
        ->and($apdBefore)->toBe(2)
        ->and($loansBefore)->toBe(1);

    $this->seed(IiaActualInventorySeeder::class);

    expect(Location::count())->toBe(2)
        ->and(Item::count())->toBe(57)
        ->and(Item::where('sku', 'LMB-TPX-01')->firstOrFail()->current_stock)->toBe(2)
        ->and(Item::where('sku', 'LMA-APD-A4')->firstOrFail()->current_stock)->toBe(2)
        ->and(InventoryLedger::count())->toBe($ledgersBefore)
        ->and(AssetLoan::count())->toBe($loansBefore);
});

test('sync service aborts atomically if a legacy item is referenced by visual board workstation_items', function (): void {
    $legacyLocation = Location::factory()->create(['code' => 'LEGACY-LOC']);
    $legacyItem = Item::factory()->create([
        'location_id' => $legacyLocation->id,
        'sku' => 'LEGACY-ITEM-001',
    ]);

    $zone = Zone::create([
        'name' => 'Zona Audit Test',
        'area' => 'Area Uji Coba',
        'is_active' => true,
    ]);

    $workstation = Workstation::create([
        'zone_id' => $zone->id,
        'name' => 'Meja Kerja Auditor 1',
        'is_active' => true,
    ]);

    DB::table('workstation_items')->insert([
        'workstation_id' => $workstation->id,
        'item_id' => $legacyItem->id,
        'standard_quantity' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => app(ActualInventorySyncService::class)->sync())
        ->toThrow(DomainException::class);

    expect(Item::where('sku', 'LEGACY-ITEM-001')->exists())->toBeTrue()
        ->and(Item::where('sku', 'LMB-PLK-01')->exists())->toBeFalse();
});

test('kiosk and pwa catalog endpoints serve 2 cabinets with 57 items and rack_code metadata', function (): void {
    $this->seed(InventoryDemoSeeder::class);
    $this->seed(IiaActualInventorySeeder::class);

    $user = User::where('email', '101001@inalum.id')->firstOrFail();

    $kioskResponse = $this->getJson('/api/v1/inventory/kiosk/locations');
    $kioskResponse->assertOk();

    /** @var array<int, array<string, mixed>> $kioskLocations */
    $kioskLocations = $kioskResponse->json('data');
    expect($kioskLocations)->toHaveCount(2)
        ->and($kioskLocations[0]['code'])->toBe('LEMARI-A')
        ->and($kioskLocations[1]['code'])->toBe('LEMARI-B');

    $kioskItems = collect($kioskLocations)->flatMap(fn (array $loc) => $loc['items']);
    expect($kioskItems)->toHaveCount(57);

    $tisuKiosk = $kioskItems->firstWhere('name', 'Tisu');
    expect($tisuKiosk)->not->toBeNull()
        ->and($tisuKiosk['rack_code'])->toBe('B3-A')
        ->and($tisuKiosk['stock_status'])->toBe('low')
        ->and($tisuKiosk['current_stock'])->toBe(3);

    $catalogResponse = $this->actingAs($user, 'sanctum')->getJson('/api/v1/inventory/catalog');
    $catalogResponse->assertOk();

    /** @var array<int, array<string, mixed>> $catalogItems */
    $catalogItems = $catalogResponse->json('data');
    expect($catalogItems)->toHaveCount(57);

    $catalogTisu = collect($catalogItems)->firstWhere('sku', 'LMB-TSU-01');
    expect($catalogTisu)->not->toBeNull()
        ->and($catalogTisu['rack_code'])->toBe('B3-A');
});
