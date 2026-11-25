<?php

namespace Tests\Feature\Filament;

use App\Domains\Core\Models\User;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\Location;
use App\Filament\Resources\Items\Pages\ListItems;
use App\Filament\Resources\Locations\Pages\ListLocations;
use App\Services\Inventory\QrCodeService;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
});

test('unauthenticated user cannot access sticker print routes', function () {
    $this->get(route('filament.admin.print.locations'))
        ->assertRedirect('/login');

    $this->get(route('filament.admin.print.items'))
        ->assertRedirect('/login');
});

test('qr code service produces valid svg and pwa-compliant url payload', function () {
    $service = app(QrCodeService::class);

    $location = Location::factory()->create([
        'name' => 'Rak ATK Lantai 2',
        'code' => 'RAK-ATK-02',
    ]);

    $item = Item::factory()->create([
        'name' => 'Safety Helmet Merah',
        'sku' => 'SAF-HLM-001',
    ]);

    $locationSvg = $service->generateLocationQrSvg($location);
    $itemSvg = $service->generateItemQrSvg($item);

    expect($locationSvg)->toContain('<svg')
        ->and($locationSvg)->toContain('</svg>')
        ->and($itemSvg)->toContain('<svg')
        ->and($itemSvg)->toContain('</svg>');
});

test('authorized user can view rack location qr sticker print page with single and bulk records', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $locA = Location::factory()->create([
        'name' => 'Rak Arsip Dokumen',
        'code' => 'RAK-ARSIP-01',
    ]);

    $locB = Location::factory()->create([
        'name' => 'Rak Perangkat TI',
        'code' => 'RAK-TI-02',
    ]);

    $this->actingAs($admin);

    $this->get(route('filament.admin.print.locations', ['ids' => $locA->id]))
        ->assertOk()
        ->assertViewIs('filament.print.location-qr-sticker')
        ->assertSee('RAK-ARSIP-01')
        ->assertSee('Rak Arsip Dokumen')
        ->assertSee('PT INALUM')
        ->assertSee('<svg', false);

    $this->get(route('filament.admin.print.locations', ['ids' => "{$locA->id},{$locB->id}"]))
        ->assertOk()
        ->assertSee('RAK-ARSIP-01')
        ->assertSee('RAK-TI-02')
        ->assertSee('Total: 2 Label');
});

test('authorized user can view item asset qr sticker print page with single and bulk records', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $itemA = Item::factory()->create([
        'name' => 'Multimeter Digital Fluke',
        'sku' => 'TOOL-FLK-001',
    ]);

    $itemB = Item::factory()->create([
        'name' => 'Kabel Tester RJ45',
        'sku' => 'TOOL-TST-002',
    ]);

    $this->actingAs($admin);

    $this->get(route('filament.admin.print.items', ['ids' => $itemA->id]))
        ->assertOk()
        ->assertViewIs('filament.print.item-qr-sticker')
        ->assertSee('TOOL-FLK-001')
        ->assertSee('PROPERTY OF PT INALUM')
        ->assertSee('<svg', false);

    $this->get(route('filament.admin.print.items', ['ids' => "{$itemA->id},{$itemB->id}"]))
        ->assertOk()
        ->assertSee('TOOL-FLK-001')
        ->assertSee('TOOL-TST-002')
        ->assertSee('Total: 2 Label');
});

test('locations and items tables render print actions', function () {
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $location = Location::factory()->create();
    $item = Item::factory()->create();

    $this->actingAs($admin);

    Livewire::test(ListLocations::class)
        ->assertTableActionExists('print_sticker')
        ->assertTableBulkActionExists('print_selected_stickers');

    Livewire::test(ListItems::class)
        ->assertTableActionExists('print_label')
        ->assertTableBulkActionExists('print_selected_labels');
});

test('cabinet qr placard renders physical rack coverage in order, respects inventory frontend url, and supports thermal format', function () {
    Config::set('app.inventory_frontend_url', 'http://172.18.128.133:5174/');

    $admin = User::factory()->create();
    $admin->assignRole('super_admin');

    $cabinet = Location::factory()->create([
        'name' => 'Lemari A',
        'code' => 'LEMARI-A',
    ]);

    Item::factory()->create(['location_id' => $cabinet->id, 'rack_code' => 'A3-A', 'is_active' => true]);
    Item::factory()->create(['location_id' => $cabinet->id, 'rack_code' => 'A2-I', 'is_active' => true]);
    Item::factory()->create(['location_id' => $cabinet->id, 'rack_code' => 'A2-A', 'is_active' => true]);
    Item::factory()->create(['location_id' => $cabinet->id, 'rack_code' => 'A1', 'is_active' => true]);
    Item::factory()->create(['location_id' => $cabinet->id, 'rack_code' => 'A3-I', 'is_active' => true]);

    $service = app(QrCodeService::class);
    expect($service->buildLocationQrUrl($cabinet))
        ->toBe('http://172.18.128.133:5174/?src=qr&location_id=' . urlencode($cabinet->id));

    $this->actingAs($admin);

    $plakatResponse = $this->get(route('filament.admin.print.locations', ['ids' => $cabinet->id]));
    $plakatResponse->assertOk()
        ->assertSee('Plakat QR Pintu Lemari 5R')
        ->assertSee('Target PWA: http://172.18.128.133:5174')
        ->assertSee('Cakupan 5 Rak')
        ->assertSeeInOrder(['A1', 'A2-I', 'A2-A', 'A3-I', 'A3-A'])
        ->assertDontSee('Target URL QR saat ini menggunakan localhost');

    $thermalResponse = $this->get(route('filament.admin.print.locations', ['ids' => $cabinet->id, 'format' => 'thermal']));
    $thermalResponse->assertOk()
        ->assertSee('Pratinjau Stiker Thermal')
        ->assertSee('LEMARI-A');

    Config::set('app.inventory_frontend_url', 'http://localhost:5174');
    $localhostWarningResponse = $this->get(route('filament.admin.print.locations', ['ids' => $cabinet->id]));
    $localhostWarningResponse->assertOk()
        ->assertSee('Target URL QR saat ini menggunakan localhost');
});
