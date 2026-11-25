<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use App\Domains\Core\Models\User;
use App\Domains\HR\Models\Department;
use App\Domains\HR\Models\Employee;
use App\Domains\HR\Models\EmployeeAttendance;
use App\Domains\HR\Models\Position;
use App\Domains\Inventory\Models\AssetLoan;
use App\Domains\Inventory\Models\InventoryLedger;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\Location;
use App\Domains\Portal\Models\Bulletin;
use App\Domains\Portal\Models\QuickLink;
use App\Domains\VisualBoard\Models\Abnormality;
use App\Domains\VisualBoard\Models\FiveREvaluation;
use App\Domains\VisualBoard\Models\GeneralDocument;
use App\Domains\VisualBoard\Models\InspectionCriteria;
use App\Domains\VisualBoard\Models\MasterWorkstationCriteria;
use App\Domains\VisualBoard\Models\MonthlySchedule;
use App\Domains\VisualBoard\Models\Workstation;
use App\Domains\VisualBoard\Models\Zone;
use App\Filament\Pages\ApprovalCenter;
use App\Filament\Pages\CustomDashboard;
use App\Filament\Resources\Abnormalities\AbnormalityResource;
use App\Filament\Resources\AssetLoans\AssetLoanResource;
use App\Filament\Resources\Bulletins\BulletinResource;
use App\Filament\Resources\Departments\DepartmentResource;
use App\Filament\Resources\EmployeeAttendances\EmployeeAttendanceResource;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\FiveREvaluations\FiveREvaluationResource;
use App\Filament\Resources\GeneralDocuments\GeneralDocumentResource;
use App\Filament\Resources\InspectionCriterias\InspectionCriteriaResource;
use App\Filament\Resources\InventoryLedgers\InventoryLedgerResource;
use App\Filament\Resources\Items\ItemResource;
use App\Filament\Resources\Locations\LocationResource;
use App\Filament\Resources\MasterWorkstationCriterias\MasterWorkstationCriteriaResource;
use App\Filament\Resources\MonthlySchedules\MonthlyScheduleResource;
use App\Filament\Resources\Positions\PositionResource;
use App\Filament\Resources\QuickLinks\QuickLinkResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Workstations\WorkstationResource;
use App\Filament\Resources\Zones\ZoneResource;
use App\Services\VisualBoard\VisualBoardService;
use BezhanSalleh\FilamentShield\Resources\Roles\RoleResource;
use Database\Seeders\RbacSeeder;
use Filament\Facades\Filament;
use Filament\FontProviders\LocalFontProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class Wave4ObservabilityAndAssuranceTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected User $managerialStaff;

    protected User $staffPenyelia;

    protected User $pelaksana5R;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);

        $this->superAdmin = User::factory()->create(['name' => 'Super Admin Wave4', 'email' => 'sa.w4@inalum.id']);
        $this->superAdmin->assignRole('super_admin');

        $this->managerialStaff = User::factory()->create(['name' => 'Managerial Wave4', 'email' => 'ms.w4@inalum.id']);
        $this->managerialStaff->assignRole('managerial_staff');

        $this->staffPenyelia = User::factory()->create(['name' => 'Staff Penyelia Wave4', 'email' => 'sp.w4@inalum.id']);
        $this->staffPenyelia->assignRole('staff_penyelia');

        $this->pelaksana5R = User::factory()->create(['name' => 'Pelaksana 5R Wave4', 'email' => 'p5r.w4@inalum.id']);
        $this->pelaksana5R->assignRole('pelaksana_5r');
    }

    public function test_activity_log_tracks_ulid_and_uuid_critical_entities_without_leaking_secrets(): void
    {
        $actor = $this->superAdmin->fresh();
        $this->actingAs($actor);

        // 1. ULID Entity (Item)
        $item = Item::factory()->create(['name' => 'Barcode Scanner Wave4']);
        $item->update(['name' => 'Barcode Scanner Wave4 Pro']);

        $itemUpdateLog = Activity::query()
            ->where('log_name', 'inventory')
            ->where('subject_type', Item::class)
            ->where('subject_id', $item->id)
            ->where('event', 'updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($itemUpdateLog);
        $this->assertSame($actor->id, $itemUpdateLog->causer_id);
        $this->assertSame('Barcode Scanner Wave4 Pro', $itemUpdateLog->attribute_changes?->get('attributes')['name'] ?? null);
        $this->assertSame('Barcode Scanner Wave4', $itemUpdateLog->attribute_changes?->get('old')['name'] ?? null);

        // 2. 36-char UUID Entities (FiveREvaluation & QuickLink) must persist without char(26) truncation
        $evaluation = FiveREvaluation::create([
            'month' => 11,
            'year' => 2026,
            'type' => 'self_assessment',
            'total_score' => 92.5,
        ]);
        $quickLink = QuickLink::create([
            'title' => 'Portal Audit Intranet',
            'url' => 'https://audit.inalum.id',
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'visual_board',
            'subject_type' => FiveREvaluation::class,
            'subject_id' => $evaluation->id,
            'event' => 'created',
        ]);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'portal',
            'subject_type' => QuickLink::class,
            'subject_id' => $quickLink->id,
            'event' => 'created',
        ]);

        // 3. Secret-exclusion defense-in-depth on User.password and Employee.pin
        $targetUser = User::factory()->create(['name' => 'Secret Audit User']);
        $targetUser->update(['password' => Hash::make('VerySecretNewPass99!')]);

        $passwordLogs = Activity::query()
            ->where('subject_type', User::class)
            ->where('subject_id', $targetUser->id)
            ->get();

        foreach ($passwordLogs as $log) {
            $json = json_encode($log->attribute_changes);
            $this->assertStringNotContainsString('"password"', (string) $json);
            $this->assertStringNotContainsString('remember_token', (string) $json);
        }

        $employee = Employee::factory()->create(['name' => 'Karyawan Audit PIN']);
        $employee->update(['pin' => Hash::make('654321')]);

        $pinLogs = Activity::query()
            ->where('subject_type', Employee::class)
            ->where('subject_id', $employee->id)
            ->get();

        foreach ($pinLogs as $log) {
            $json = json_encode($log->attribute_changes);
            $this->assertStringNotContainsString('"pin"', (string) $json);
        }

        // 4. Role attachment writes canonical security activity log
        $targetUser->assignRole('pelaksana_5r');
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'security',
            'subject_type' => User::class,
            'subject_id' => $targetUser->id,
            'event' => 'user.role_attached',
        ]);
    }

    public function test_admin_panel_enables_password_reset_profile_and_offline_local_fonts(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue($panel->hasPasswordReset());
        $this->assertTrue($panel->hasProfile());
        $this->assertSame(LocalFontProvider::class, $panel->getFontProvider());
        $this->assertSame('', trim($panel->getFontHtml()->toHtml()));
    }

    public function test_visual_board_kiosk_service_caches_reads_and_invalidates_immediately_on_mutation(): void
    {
        Cache::flush();

        $zone = Zone::factory()->create(['name' => 'Zona Cache Test']);
        $service = app(VisualBoardService::class);

        // Cold call populates versioned cache
        $firstPayload = $service->getKioskData(11, 2026);
        $this->assertSame(0, $firstPayload['open_abnormality_count']);

        // Warm call must serve from cache with ZERO database queries
        DB::enableQueryLog();
        DB::flushQueryLog();
        $cachedPayload = $service->getKioskData(11, 2026);
        $queriesDuringWarmHit = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(0, $queriesDuringWarmHit);
        $this->assertSame(0, $cachedPayload['open_abnormality_count']);

        // Mutating an Abnormality rotates the cache version via VisualBoardKioskCacheObserver
        Abnormality::factory()->create([
            'zone_id' => $zone->id,
            'date_found' => '2026-11-15',
            'status' => 'open',
        ]);

        $freshPayload = $service->getKioskData(11, 2026);
        $this->assertSame(1, $freshPayload['open_abnormality_count']);

        // Mutating a FiveREvaluation also immediately rotates cache
        FiveREvaluation::create([
            'month' => 11,
            'year' => 2026,
            'type' => 'asesor',
            'total_score' => 96.25,
        ]);

        $afterEvalPayload = $service->getKioskData(11, 2026);
        $this->assertCount(1, $afterEvalPayload['five_r_evaluations']);

        // Regression guard: cached payload MUST be 100% pure primitive arrays so Laravel 13's
        // secure unserialize(..., ['allowed_classes' => false]) on database/file cache stores
        // never produces __PHP_Incomplete_Class errors on VisualBoardResource.
        $roundTripped = unserialize(serialize($afterEvalPayload), ['allowed_classes' => false]);
        $this->assertIsArray($roundTripped);
        $this->assertStringNotContainsString('__PHP_Incomplete_Class', print_r($roundTripped, true));

        // Verify live HTTP endpoint works across cold + warm cache hits with database store
        $this->getJson('/api/v1/visual-board/kiosk?month=11&year=2026')->assertOk();
        $this->getJson('/api/v1/visual-board/kiosk?month=11&year=2026')->assertOk();
    }

    public function test_abnormality_evidence_and_resolution_photos_serialize_cleanly_for_kiosk_with_cache_invalidation(): void
    {
        Storage::fake('public');
        Cache::flush();

        $zone = Zone::factory()->create(['name' => 'Zona 3']);
        $abnormality = Abnormality::factory()->create([
            'zone_id' => $zone->id,
            'date_found' => '2026-11-23',
            'status' => 'open',
            'problem_description' => 'Penutup kabel duct hilang',
        ]);

        // Cold call before photos uploaded -> empty arrays
        $beforeUpload = $this->getJson('/api/v1/visual-board/kiosk?month=11&year=2026')
            ->assertOk()
            ->json('data.abnormalities.0');

        $this->assertSame([], $beforeUpload['evidence_photos']);
        $this->assertSame([], $beforeUpload['resolution_photos']);

        // Upload real PNG images to both collections (auto-invalidates Kiosk cache via Media listener!)
        $abnormality->addMedia(UploadedFile::fake()->image('temuan-kabel.png', 800, 600))
            ->toMediaCollection('evidence_photos');
        $abnormality->addMedia(UploadedFile::fake()->image('perbaikan-kabel.png', 800, 600))
            ->toMediaCollection('resolution_photos');

        $afterUpload = $this->getJson('/api/v1/visual-board/kiosk?month=11&year=2026')
            ->assertOk()
            ->json('data.abnormalities.0');

        $this->assertCount(1, $afterUpload['evidence_photos']);
        $this->assertCount(1, $afterUpload['resolution_photos']);
        $this->assertStringStartsWith('/storage/', $afterUpload['evidence_photos'][0]['url']);
        $this->assertStringStartsWith('/storage/', $afterUpload['evidence_photos'][0]['thumb_url']);
        $this->assertSame('temuan-kabel.png', $afterUpload['evidence_photos'][0]['name']);
        $this->assertStringStartsWith('/storage/', $afterUpload['resolution_photos'][0]['url']);
        $this->assertSame('perbaikan-kabel.png', $afterUpload['resolution_photos'][0]['name']);

        // Warm hit after serialization round-trip must also succeed cleanly
        $this->getJson('/api/v1/visual-board/kiosk?month=11&year=2026')->assertOk();
    }

    public function test_trend_matrix_preserves_exact_1_to_12_month_object_keys_without_off_by_one_shift(): void
    {
        Cache::flush();

        $zone = Zone::factory()->create(['name' => 'Zona 3']);

        Abnormality::factory()->create([
            'zone_id' => $zone->id,
            'date_found' => '2026-01-15',
            'status' => 'resolved',
        ]);
        Abnormality::factory()->create([
            'zone_id' => $zone->id,
            'date_found' => '2026-11-23',
            'status' => 'open',
        ]);
        Abnormality::factory()->create([
            'zone_id' => $zone->id,
            'date_found' => '2026-12-05',
            'status' => 'in_progress',
        ]);

        $response = $this->getJson('/api/v1/visual-board/kiosk?year=2026')->assertOk();

        /** @var object{data: object{trend_matrix: array<int, object{zone_label: string, months: object}>}} $rawPayload */
        $rawPayload = json_decode((string) $response->getContent(), false, 512, JSON_THROW_ON_ERROR);

        $zona3Row = collect($rawPayload->data->trend_matrix)->firstWhere('zone_label', 'Zona 3');
        $this->assertNotNull($zona3Row);

        // Must be a JSON object keyed "1".."12", NEVER a 0-indexed array!
        $this->assertIsObject($zona3Row->months);
        $this->assertSame(1, $zona3Row->months->{'1'}->temuan);
        $this->assertSame(1, $zona3Row->months->{'1'}->tindak_lanjut);
        $this->assertSame(0, $zona3Row->months->{'1'}->belum_selesai);

        // October ("10") must be empty (no off-by-one shift from November!)
        $this->assertNull($zona3Row->months->{'10'}->temuan);

        // November ("11") must carry the 2026-11-23 open finding
        $this->assertSame(1, $zona3Row->months->{'11'}->temuan);
        $this->assertSame(0, $zona3Row->months->{'11'}->tindak_lanjut);
        $this->assertSame(1, $zona3Row->months->{'11'}->belum_selesai);

        // December ("12") must carry the 2026-12-05 in_progress finding
        $this->assertSame(1, $zona3Row->months->{'12'}->temuan);
        $this->assertSame(0, $zona3Row->months->{'12'}->tindak_lanjut);
        $this->assertSame(1, $zona3Row->months->{'12'}->belum_selesai);

        // Switching to ?year=2025 (without ?month) must strictly isolate to 2025 with zero 2026 leakage
        $response2025 = $this->getJson('/api/v1/visual-board/kiosk?year=2025')->assertOk();

        /** @var object{data: object{trend_matrix: array<int, object{zone_label: string, months: object}>}} $rawPayload2025 */
        $rawPayload2025 = json_decode((string) $response2025->getContent(), false, 512, JSON_THROW_ON_ERROR);
        $zona3Row2025 = collect($rawPayload2025->data->trend_matrix)->firstWhere('zone_label', 'Zona 3');
        $this->assertNotNull($zona3Row2025);
        $this->assertNull($zona3Row2025->months->{'1'}->temuan);
        $this->assertNull($zona3Row2025->months->{'11'}->temuan);
        $this->assertNull($zona3Row2025->months->{'12'}->temuan);
    }

    public function test_all_twenty_active_resources_and_custom_pages_render_cleanly_for_hydrated_super_admin(): void
    {
        // Seed representative rows across every domain so table formatters, badges,
        // relationships, and strict preventLazyLoading() are genuinely exercised!
        $department = Department::factory()->create();
        $position = Position::factory()->create();
        $employee = Employee::factory()->create([
            'department_id' => $department->id,
            'position_id' => $position->id,
            'user_id' => $this->pelaksana5R->id,
        ]);
        EmployeeAttendance::factory()->create(['employee_id' => $employee->id]);

        $location = Location::factory()->create();
        $item = Item::factory()->asset()->create(['location_id' => $location->id]);
        $ledger = InventoryLedger::factory()->create([
            'item_id' => $item->id,
            'user_id' => $this->superAdmin->id,
        ]);
        AssetLoan::factory()->create([
            'item_id' => $item->id,
            'employee_id' => $employee->id,
            'borrow_ledger_id' => $ledger->id,
        ]);

        $zone = Zone::factory()->create(['pic_utama_id' => $employee->id]);
        $workstation = Workstation::create([
            'zone_id' => $zone->id,
            'employee_id' => $employee->id,
            'name' => 'WS-Smoke-01',
        ]);
        $criteria = InspectionCriteria::factory()->create();
        MasterWorkstationCriteria::create([
            'item_group' => 'Meja Kerja',
            'criteria_code' => 'WS-SMK-01',
            'standard_criteria' => 'Meja rapi dan bersih dari debu',
            'is_active' => true,
        ]);
        $schedule = MonthlySchedule::factory()->create([
            'zone_id' => $zone->id,
            'created_by' => $this->superAdmin->id,
            'status' => 'draft',
        ]);
        Abnormality::factory()->create([
            'zone_id' => $zone->id,
            'monthly_schedule_id' => $schedule->id,
            'inspection_criteria_id' => $criteria->id,
            'pic_id' => $this->pelaksana5R->id,
            'reported_by_id' => $this->superAdmin->id,
        ]);
        FiveREvaluation::create([
            'month' => 11,
            'year' => 2026,
            'type' => 'self_assessment',
            'total_score' => 91.0,
        ]);
        Bulletin::factory()->create(['created_by' => $this->superAdmin->id]);
        QuickLink::create([
            'title' => 'Intranet Smoke',
            'url' => 'https://intranet.inalum.id',
            'is_active' => true,
        ]);
        GeneralDocument::create([
            'domain' => 'visual_board',
            'title' => 'SOP 5R Smoke',
            'category' => 'basic_rule',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->assertNotNull($workstation->id);

        // Hydrated from DB -> wasRecentlyCreated === false -> strict preventLazyLoading() ACTIVE!
        $hydratedAdmin = $this->superAdmin->fresh();
        $this->assertFalse($hydratedAdmin->wasRecentlyCreated);
        $this->actingAs($hydratedAdmin);

        $urls = [
            CustomDashboard::getUrl(),
            ApprovalCenter::getUrl(),
            UserResource::getUrl('index'),
            RoleResource::getUrl('index'),
            EmployeeResource::getUrl('index'),
            PositionResource::getUrl('index'),
            DepartmentResource::getUrl('index'),
            EmployeeAttendanceResource::getUrl('index'),
            ItemResource::getUrl('index'),
            LocationResource::getUrl('index'),
            AssetLoanResource::getUrl('index'),
            InventoryLedgerResource::getUrl('index'),
            MonthlyScheduleResource::getUrl('index'),
            AbnormalityResource::getUrl('index'),
            ZoneResource::getUrl('index'),
            WorkstationResource::getUrl('index'),
            InspectionCriteriaResource::getUrl('index'),
            MasterWorkstationCriteriaResource::getUrl('index'),
            FiveREvaluationResource::getUrl('index'),
            BulletinResource::getUrl('index'),
            QuickLinkResource::getUrl('index'),
            GeneralDocumentResource::getUrl('index'),
        ];

        $this->assertCount(22, $urls);

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_hydrated_non_admin_roles_respect_strict_resource_and_page_access_boundaries(): void
    {
        // 1. pelaksana_5r (non-PIC): allowed VisualBoard/Portal views, blocked from Users/Roles/HR/Inventory/ApprovalCenter
        $this->actingAs($this->pelaksana5R->fresh());
        $this->get(CustomDashboard::getUrl())->assertOk();
        $this->get(AbnormalityResource::getUrl('index'))->assertOk();
        $this->get(BulletinResource::getUrl('index'))->assertOk();
        $this->get(QuickLinkResource::getUrl('index'))->assertOk();

        $this->get(ApprovalCenter::getUrl())->assertForbidden();
        $this->get(UserResource::getUrl('index'))->assertForbidden();
        $this->get(RoleResource::getUrl('index'))->assertForbidden();
        $this->get(EmployeeResource::getUrl('index'))->assertForbidden();
        $this->get(ItemResource::getUrl('index'))->assertForbidden();
        $this->get(LocationResource::getUrl('index'))->assertForbidden();
        $this->get(AssetLoanResource::getUrl('index'))->assertForbidden();
        $this->get(InventoryLedgerResource::getUrl('index'))->assertForbidden();

        // 2. staff_penyelia: allowed ApprovalCenter, HR read, Item/Location read; blocked from Users/Roles/AssetLoans/Ledgers
        $this->actingAs($this->staffPenyelia->fresh());
        $this->get(CustomDashboard::getUrl())->assertOk();
        $this->get(ApprovalCenter::getUrl())->assertOk();
        $this->get(ItemResource::getUrl('index'))->assertOk();
        $this->get(LocationResource::getUrl('index'))->assertOk();
        $this->get(EmployeeResource::getUrl('index'))->assertOk();

        $this->get(UserResource::getUrl('index'))->assertForbidden();
        $this->get(RoleResource::getUrl('index'))->assertForbidden();
        $this->get(AssetLoanResource::getUrl('index'))->assertForbidden();
        $this->get(InventoryLedgerResource::getUrl('index'))->assertForbidden();

        // 3. managerial_staff: allowed ApprovalCenter + full Inventory read; blocked from Users/Roles
        $this->actingAs($this->managerialStaff->fresh());
        $this->get(CustomDashboard::getUrl())->assertOk();
        $this->get(ApprovalCenter::getUrl())->assertOk();
        $this->get(AssetLoanResource::getUrl('index'))->assertOk();
        $this->get(InventoryLedgerResource::getUrl('index'))->assertOk();

        $this->get(UserResource::getUrl('index'))->assertForbidden();
        $this->get(RoleResource::getUrl('index'))->assertForbidden();
    }
}
