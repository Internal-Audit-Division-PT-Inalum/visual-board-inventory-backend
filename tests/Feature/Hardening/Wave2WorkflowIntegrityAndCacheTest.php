<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use App\Domains\Core\Models\User;
use App\Domains\HR\Models\Department;
use App\Domains\HR\Models\Employee;
use App\Domains\HR\Models\Position;
use App\Domains\Inventory\Exceptions\InvalidItemOperationException;
use App\Domains\Inventory\Models\AssetLoan;
use App\Domains\Inventory\Models\InventoryLedger;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\Location;
use App\Domains\Portal\Models\Bulletin;
use App\Domains\Portal\Models\QuickLink;
use App\Domains\VisualBoard\Exceptions\UnauthorizedVerificationException;
use App\Domains\VisualBoard\Models\Abnormality;
use App\Domains\VisualBoard\Models\MonthlySchedule;
use App\Domains\VisualBoard\Models\Zone;
use App\Filament\Resources\EmployeeAttendances\Pages\CreateEmployeeAttendance;
use App\Filament\Resources\Locations\Pages\EditLocation;
use App\Filament\Resources\MonthlySchedules\Pages\CreateMonthlySchedule;
use App\Filament\Resources\MonthlySchedules\Pages\ListMonthlySchedules;
use App\Filament\Widgets\PendingAbnormalitiesTable;
use App\Filament\Widgets\PendingMonthlySchedulesTable;
use App\Services\Core\DashboardMetricsService;
use App\Services\Inventory\InventoryService;
use App\Services\VisualBoard\AbnormalityService;
use App\Services\VisualBoard\MonthlyScheduleService;
use Database\Seeders\RbacSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class Wave2WorkflowIntegrityAndCacheTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected User $managerialStaff;

    protected User $staffPenyeliaZoneA;

    protected User $staffPenyeliaZoneB;

    protected User $pelaksana5R;

    protected Zone $zoneA;

    protected Zone $zoneB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);

        $this->superAdmin = User::factory()->create(['email' => 'sa.w2@inalum.id']);
        $this->superAdmin->assignRole('super_admin');

        $this->managerialStaff = User::factory()->create(['email' => 'ms.w2@inalum.id']);
        $this->managerialStaff->assignRole('managerial_staff');

        $this->staffPenyeliaZoneA = User::factory()->create(['email' => 'sp.a.w2@inalum.id']);
        $this->staffPenyeliaZoneA->assignRole('staff_penyelia');
        $empA = Employee::factory()->create(['user_id' => $this->staffPenyeliaZoneA->id]);

        $this->staffPenyeliaZoneB = User::factory()->create(['email' => 'sp.b.w2@inalum.id']);
        $this->staffPenyeliaZoneB->assignRole('staff_penyelia');
        $empB = Employee::factory()->create(['user_id' => $this->staffPenyeliaZoneB->id]);

        $this->pelaksana5R = User::factory()->create(['email' => 'p5r.w2@inalum.id']);
        $this->pelaksana5R->assignRole('pelaksana_5r');

        $this->zoneA = Zone::factory()->create(['name' => 'Zona A', 'pic_utama_id' => $empA->id]);
        $this->zoneB = Zone::factory()->create(['name' => 'Zona B', 'pic_utama_id' => $empB->id]);
    }

    public function test_monthly_schedule_normalizes_period_month_validates_uniqueness_and_filters_accurately(): void
    {
        $this->actingAs($this->superAdmin->fresh());

        // Mid-month date (2026-11-24) MUST be normalized to 2026-11-01
        Livewire::test(CreateMonthlySchedule::class)
            ->fillForm([
                'zone_id' => $this->zoneA->id,
                'period_month' => '2026-11-24',
                'status' => 'draft',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = MonthlySchedule::where('zone_id', $this->zoneA->id)->firstOrFail();
        $this->assertSame('2026-11-01', $created->period_month->toDateString());
        $this->assertSame($this->superAdmin->id, $created->created_by);

        // Duplicate (zone_id, period_month) even with a different day of same month MUST fail validation cleanly
        Livewire::test(CreateMonthlySchedule::class)
            ->fillForm([
                'zone_id' => $this->zoneA->id,
                'period_month' => '2026-11-10',
                'status' => 'draft',
            ])
            ->call('create')
            ->assertHasFormErrors(['period_month']);

        $inProgress = MonthlySchedule::factory()->create([
            'zone_id' => $this->zoneB->id,
            'period_month' => '2026-11-01',
            'status' => 'in_progress',
        ]);
        $completed = MonthlySchedule::factory()->create([
            'zone_id' => $this->zoneB->id,
            'period_month' => '2026-10-01',
            'status' => 'completed',
        ]);

        Livewire::test(ListMonthlySchedules::class)
            ->filterTable('status', 'in_progress')
            ->assertCanSeeTableRecords([$inProgress])
            ->assertCanNotSeeTableRecords([$created, $completed])
            ->filterTable('status', 'completed')
            ->assertCanSeeTableRecords([$completed])
            ->assertCanNotSeeTableRecords([$created, $inProgress]);
    }

    public function test_approval_queue_visibility_and_strict_sequential_flow_pic_staff_manager_vp(): void
    {
        $scheduleA = MonthlySchedule::factory()->create([
            'zone_id' => $this->zoneA->id,
            'created_by' => $this->pelaksana5R->id,
            'status' => 'draft',
            'approval_data' => [],
        ]);
        $scheduleB = MonthlySchedule::factory()->create([
            'zone_id' => $this->zoneB->id,
            'created_by' => $this->pelaksana5R->id,
            'status' => 'draft',
            'approval_data' => [],
        ]);

        // Staff Penyelia Zone A sees ONLY Zone A
        $this->actingAs($this->staffPenyeliaZoneA->fresh());
        Livewire::test(PendingMonthlySchedulesTable::class)
            ->assertCanSeeTableRecords([$scheduleA])
            ->assertCanNotSeeTableRecords([$scheduleB]);

        // Managerial Staff sees ALL zones (cross-zone per user confirmation #2)
        $this->actingAs($this->managerialStaff->fresh());
        Livewire::test(PendingMonthlySchedulesTable::class)
            ->assertCanSeeTableRecords([$scheduleA, $scheduleB]);

        $metrics = app(DashboardMetricsService::class)->getActionQueueVisibility($this->managerialStaff->fresh());
        $this->assertTrue($metrics['pending_schedules']);

        $service = app(MonthlyScheduleService::class);

        // Out-of-order blocked: Staff cannot sign before PIC
        $outOfOrderStaff = $service->approveSchedule($scheduleA->id, $this->staffPenyeliaZoneA->fresh());
        $this->assertFalse($outOfOrderStaff['success']);

        // Out-of-order blocked: Manager cannot sign before PIC & Staff
        $outOfOrderManager = $service->approveSchedule($scheduleA->id, $this->managerialStaff->fresh());
        $this->assertFalse($outOfOrderManager['success']);

        // Stage 1: PIC signs
        $resPic = $service->approveSchedule($scheduleA->id, $this->pelaksana5R->fresh());
        $this->assertTrue($resPic['success']);
        $this->assertSame('pic', $resPic['level']);

        // Cross-zone blocked: Staff Penyelia Zone B cannot sign Zone A schedule
        $wrongZoneStaff = $service->approveSchedule($scheduleA->id, $this->staffPenyeliaZoneB->fresh());
        $this->assertFalse($wrongZoneStaff['success']);

        // Stage 2: Staff Penyelia Zone A signs
        $resStaff = $service->approveSchedule($scheduleA->id, $this->staffPenyeliaZoneA->fresh());
        $this->assertTrue($resStaff['success']);
        $this->assertSame('staff', $resStaff['level']);

        // Stage 3: Managerial Staff signs (cross-zone allowed) -> status flips to in_progress
        $resManager = $service->approveSchedule($scheduleA->id, $this->managerialStaff->fresh());
        $this->assertTrue($resManager['success']);
        $this->assertSame('manager', $resManager['level']);
        $this->assertSame('in_progress', $scheduleA->fresh()->status);

        // Still visible to Super Admin (VP stage pending!)
        $this->actingAs($this->superAdmin->fresh());
        Livewire::test(PendingMonthlySchedulesTable::class)
            ->assertCanSeeTableRecords([$scheduleA]);

        // Stage 4: VP (Super Admin) signs -> exits pending queue
        $resVp = $service->approveSchedule($scheduleA->id, $this->superAdmin->fresh());
        $this->assertTrue($resVp['success']);
        $this->assertSame('vp', $resVp['level']);

        Livewire::test(PendingMonthlySchedulesTable::class)
            ->assertCanNotSeeTableRecords([$scheduleA]);
    }

    public function test_abnormality_verification_visibility_sequential_order_date_sync_and_single_db_notification(): void
    {
        $service = app(AbnormalityService::class);
        $abnormalityA = $service->createAbnormality([
            'zone_id' => $this->zoneA->id,
            'date_found' => now()->toDateString(),
            'problem_description' => 'Kabel longgar di zona A',
            'reported_by_id' => $this->pelaksana5R->id,
            'planned_date' => '2026-11-30',
        ]);
        $abnormalityB = Abnormality::factory()->create([
            'zone_id' => $this->zoneB->id,
            'reported_by_id' => $this->pelaksana5R->id,
            'verified_by_staff_id' => null,
            'verified_by_ms_id' => null,
        ]);

        // Legacy & canonical date columns stay synchronized
        $this->assertSame('2026-11-30', $abnormalityA->fresh()->target_date?->toDateString());
        // Zone PIC receives exactly 1 Filament database notification (not 2!)
        $this->assertSame(1, $this->staffPenyeliaZoneA->notifications()->count());

        // Non-PIC pelaksana_5r cannot mount PendingAbnormalitiesTable at all (Wave 3 widget RBAC guard)
        $this->actingAs($this->pelaksana5R->fresh());
        Livewire::test(PendingAbnormalitiesTable::class)
            ->assertForbidden();

        // Staff Penyelia Zone A sees ONLY Zone A
        $this->actingAs($this->staffPenyeliaZoneA->fresh());
        Livewire::test(PendingAbnormalitiesTable::class)
            ->assertCanSeeTableRecords([$abnormalityA])
            ->assertCanNotSeeTableRecords([$abnormalityB]);

        // Managerial Staff sees ALL zones
        $this->actingAs($this->managerialStaff->fresh());
        Livewire::test(PendingAbnormalitiesTable::class)
            ->assertCanSeeTableRecords([$abnormalityA, $abnormalityB]);

        // Managerial Staff CANNOT verify before Staff Penyelia
        try {
            $service->verifyAbnormality($abnormalityA->id, $this->managerialStaff->fresh());
            $this->fail('Expected UnauthorizedVerificationException for out-of-order MS verification.');
        } catch (UnauthorizedVerificationException $e) {
            $this->assertStringContainsString('Staff Penyelia', $e->getMessage());
        }

        // Staff Penyelia Zone B CANNOT verify Zone A abnormality
        try {
            $service->verifyAbnormality($abnormalityA->id, $this->staffPenyeliaZoneB->fresh());
            $this->fail('Expected UnauthorizedVerificationException for cross-zone Staff verification.');
        } catch (UnauthorizedVerificationException $e) {
            $this->assertStringContainsString('zona tanggung jawab PIC', $e->getMessage());
        }

        // Sequential verification succeeds: Staff A -> Managerial Staff
        $this->assertTrue($service->verifyAbnormality($abnormalityA->id, $this->staffPenyeliaZoneA->fresh())['success']);
        $this->assertTrue($service->verifyAbnormality($abnormalityA->id, $this->managerialStaff->fresh())['success']);

        // Repeated edits on an already-resolved abnormality must NOT spam reporter notifications
        $service->updateAbnormality($abnormalityA->id, ['status' => 'resolved', 'progress_percentage' => 100]);
        $countAfterResolve = $this->pelaksana5R->notifications()->count();
        $service->updateAbnormality($abnormalityA->id, ['status' => 'resolved', 'countermeasure_actual' => 'Catatan tambahan']);
        $this->assertSame($countAfterResolve, $this->pelaksana5R->notifications()->count());
    }

    public function test_inventory_location_delete_guard_inactive_item_block_targeted_return_and_immutable_ledger(): void
    {
        $location = Location::factory()->create(['is_active' => true]);
        $inactiveLocation = Location::factory()->create(['is_active' => false]);

        $activeItem = Item::factory()->asset()->create([
            'location_id' => $location->id,
            'current_stock' => 10,
            'is_active' => true,
        ]);
        $inactiveItem = Item::factory()->consumable()->create([
            'location_id' => $location->id,
            'current_stock' => 10,
            'is_active' => false,
        ]);
        $itemInInactiveCabinet = Item::factory()->consumable()->create([
            'location_id' => $inactiveLocation->id,
            'current_stock' => 10,
            'is_active' => true,
        ]);

        // PWA Catalog excludes items in inactive locations & handles Weak ETag W/"..."
        $catalogResp = $this->actingAs($this->superAdmin->fresh())
            ->getJson('/api/v1/inventory/catalog')
            ->assertOk();
        $ids = collect($catalogResp->json('data'))->pluck('id')->all();
        $this->assertContains($activeItem->id, $ids);
        $this->assertNotContains($itemInInactiveCabinet->id, $ids);

        $etag = trim((string) $catalogResp->headers->get('ETag'), '"');
        $this->actingAs($this->superAdmin->fresh())
            ->withHeader('If-None-Match', 'W/"' . $etag . '"')
            ->getJson('/api/v1/inventory/catalog')
            ->assertStatus(304);

        // Location with items cannot be deleted (model guard + Filament EditLocation graceful halt)
        try {
            $location->delete();
            $this->fail('Expected DomainException when deleting Location containing active items.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('masih memiliki barang', $e->getMessage());
        }

        $this->actingAs($this->superAdmin->fresh());
        Livewire::test(EditLocation::class, ['record' => $location->getKey()])
            ->callAction('delete');
        $this->assertNotSoftDeleted('locations', ['id' => $location->id]);

        // Inactive item cannot be taken/borrowed
        $inventoryService = app(InventoryService::class);

        try {
            $inventoryService->takeItem($inactiveItem->id, 1, $this->superAdmin->id);
            $this->fail('Expected InvalidItemOperationException when transacting inactive item.');
        } catch (InvalidItemOperationException $e) {
            $this->assertStringContainsString('non-aktif', $e->getMessage());
        }

        // Targeted AssetLoan return settles exact clicked loan #2 instead of FIFO loan #1
        $borrower = Employee::factory()->create(['user_id' => $this->pelaksana5R->id]);
        $inventoryService->borrowItem($activeItem->id, 2, $this->pelaksana5R->id);
        $inventoryService->borrowItem($activeItem->id, 3, $this->pelaksana5R->id);

        $loans = AssetLoan::where('item_id', $activeItem->id)->orderBy('id')->get();
        $loan1 = $loans[0];
        $loan2 = $loans[1];

        $returnLedger = $inventoryService->returnItem(
            identifier: $activeItem->id,
            quantity: 2,
            userId: $this->superAdmin->id,
            notes: 'Pengembalian khusus baris #2',
            employeeId: $borrower->id,
            assetLoanId: $loan2->id,
        );

        $this->assertSame(0, $loan1->fresh()->returned_quantity);
        $this->assertSame(2, $loan2->fresh()->returned_quantity);
        $this->assertNotNull($returnLedger->occurred_at);

        // InventoryLedger is strictly immutable (Policy + Model level)
        $this->assertFalse(Gate::forUser($this->pelaksana5R)->allows('delete', $returnLedger));

        try {
            $returnLedger->update(['notes' => 'Tampered']);
            $this->fail('Expected DomainException when updating immutable InventoryLedger.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        try {
            $returnLedger->delete();
            $this->fail('Expected DomainException when deleting immutable InventoryLedger.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }
    }

    public function test_hr_position_sync_cache_invalidation_token_revocation_attendance_and_bulletin_guards(): void
    {
        $position = Position::factory()->create([
            'name' => 'Auditor Madya',
            'hierarchy_level' => 6,
        ]);

        $pwaUser = User::factory()->create(['email' => '38990011@synthetic.inalum.id']);
        $pwaUser->createToken('inventory-pwa', ['inventory']);

        $employee = Employee::factory()->create([
            'user_id' => $pwaUser->id,
            'position_id' => $position->id,
            'namecode' => '38990011',
            'is_active' => true,
        ]);

        // Updating Position cascades position_title & hierarchy_level to linked employees AND clears HR Kiosk cache
        $todayKey = 'hr:kiosk:attendance_summary:' . now()->toDateString();
        Cache::put($todayKey, ['stale' => true], 300);

        $position->update([
            'name' => 'Lead Auditor Senior',
            'hierarchy_level' => 5,
        ]);

        $this->assertSame('Lead Auditor Senior', $employee->fresh()->position_title);
        $this->assertSame(5, $employee->fresh()->hierarchy_level);
        $this->assertFalse(Cache::has($todayKey));

        // Department change also invalidates HR Kiosk cache
        Cache::put($todayKey, ['stale' => true], 300);
        $department = Department::factory()->create();
        $department->update(['name' => 'Departemen Audit Operasional']);
        $this->assertFalse(Cache::has($todayKey));

        // Scanning attendance with status 'sick' forwards 'sick' accurately (not hardcoded 'present')
        $this->actingAs($this->superAdmin->fresh())
            ->postJson('/api/v1/hr/attendances/scan', [
                'namecode' => '38990011',
                'status' => 'sick',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'sick');

        // Duplicate (employee_id, date) in EmployeeAttendanceForm triggers clean validation error
        $this->actingAs($this->superAdmin->fresh());
        Livewire::test(CreateEmployeeAttendance::class)
            ->fillForm([
                'employee_id' => $employee->id,
                'date' => now()->toDateString(),
                'status' => 'present',
            ])
            ->call('create')
            ->assertHasFormErrors(['date' => 'unique']);

        // Deactivating Employee immediately revokes active Sanctum PWA tokens
        $this->assertSame(1, $pwaUser->tokens()->count());
        $employee->update(['is_active' => false]);
        $this->assertSame(0, $pwaUser->tokens()->count());

        // BulletinController::kioskDocument blocks inactive, future-scheduled, and expired bulletins
        Storage::fake('public');
        Storage::disk('public')->put('bulletins_docs/secret.pdf', '%PDF-1.4 test');

        $inactiveBulletin = Bulletin::factory()->create([
            'document_url' => 'bulletins_docs/secret.pdf',
            'is_active' => false,
        ]);
        $futureBulletin = Bulletin::factory()->create([
            'document_url' => 'bulletins_docs/secret.pdf',
            'is_active' => true,
            'published_at' => now()->addDay(),
        ]);
        $expiredBulletin = Bulletin::factory()->create([
            'document_url' => 'bulletins_docs/secret.pdf',
            'is_active' => true,
            'expired_at' => now()->subMinute(),
        ]);

        $this->get("/api/v1/portal/kiosk/bulletins/{$inactiveBulletin->id}/document")->assertNotFound();
        $this->get("/api/v1/portal/kiosk/bulletins/{$futureBulletin->id}/document")->assertNotFound();
        $this->get("/api/v1/portal/kiosk/bulletins/{$expiredBulletin->id}/document")->assertNotFound();

        // QuickLink casts is_active to boolean
        $quickLink = QuickLink::create([
            'title' => 'Portal Audit',
            'url' => 'https://inalum.id',
            'is_active' => 1,
        ]);
        $this->assertIsBool($quickLink->fresh()->is_active);
    }
}
