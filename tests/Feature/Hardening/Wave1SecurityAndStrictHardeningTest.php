<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use App\Domains\Core\Models\User;
use App\Domains\HR\Models\Department;
use App\Domains\HR\Models\Employee;
use App\Domains\HR\Models\EmployeeAttendance;
use App\Domains\HR\Models\Position;
use App\Domains\Inventory\Models\AssetLoan;
use App\Domains\Inventory\Models\AssetLoanReturn;
use App\Domains\Inventory\Models\InventoryLedger;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\Location;
use App\Domains\VisualBoard\Models\GeneralDocument;
use App\Domains\VisualBoard\Models\InspectionCriteria;
use App\Domains\VisualBoard\Models\MonthlySchedule;
use App\Domains\VisualBoard\Models\Zone;
use App\Filament\Resources\AssetLoans\Pages\ListAssetLoans;
use App\Filament\Resources\EmployeeAttendances\Pages\CreateEmployeeAttendance;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Filament\Resources\Positions\Pages\EditPosition;
use App\Filament\Resources\QuickLinks\Pages\CreateQuickLink;
use App\Filament\Widgets\PendingAbnormalitiesTable;
use App\Filament\Widgets\PendingMonthlySchedulesTable;
use App\Repositories\Eloquent\EmployeeAttendanceRepository;
use App\Services\VisualBoard\AbnormalityService;
use Database\Seeders\RbacSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Wave1SecurityAndStrictHardeningTest extends TestCase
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

        $this->superAdmin = User::factory()->create(['name' => 'Super Admin Wave1', 'email' => 'sa.wave1@inalum.id']);
        $this->superAdmin->assignRole('super_admin');

        $this->managerialStaff = User::factory()->create(['name' => 'Managerial Wave1', 'email' => 'ms.wave1@inalum.id']);
        $this->managerialStaff->assignRole('managerial_staff');

        $this->staffPenyelia = User::factory()->create(['name' => 'Penyelia Wave1', 'email' => 'sp.wave1@inalum.id']);
        $this->staffPenyelia->assignRole('staff_penyelia');

        $this->pelaksana5R = User::factory()->create(['name' => 'Pelaksana Wave1', 'email' => 'p5r.wave1@inalum.id']);
        $this->pelaksana5R->assignRole('pelaksana_5r');
    }

    public function test_read_only_employee_viewers_cannot_see_or_invoke_sensitive_pin_and_provisioning_actions(): void
    {
        $targetUser = User::factory()->create(['email' => 'target.pwa@synthetic.inalum.id']);
        $targetUser->createToken('inventory-pwa', ['inventory']);

        $employee = Employee::factory()->create([
            'user_id' => $targetUser->id,
            'pin' => Hash::make('654321'),
            'pin_locked_until' => now()->addMinutes(15),
        ]);

        foreach ([$this->managerialStaff, $this->staffPenyelia] as $viewer) {
            $this->actingAs($viewer->fresh());

            Livewire::test(ListEmployees::class)
                ->assertTableActionHidden('reset_pin', $employee)
                ->assertTableActionHidden('unlock', $employee)
                ->assertTableActionHidden('revoke_sessions', $employee)
                ->assertTableBulkActionHidden('provision_users');
        }

        // Super admin CAN reset PIN and doing so automatically revokes active Sanctum sessions
        $this->actingAs($this->superAdmin->fresh());

        Livewire::test(ListEmployees::class)
            ->assertTableActionVisible('reset_pin', $employee)
            ->assertTableActionVisible('unlock', $employee)
            ->assertTableActionVisible('revoke_sessions', $employee)
            ->assertTableBulkActionVisible('provision_users')
            ->callTableAction('reset_pin', $employee, ['new_pin' => '987654'])
            ->assertHasNoTableActionErrors();

        $this->assertTrue(Hash::check('987654', (string) $employee->fresh()->pin));
        $this->assertSame(0, $targetUser->tokens()->count());
    }

    public function test_print_sticker_routes_enforce_panel_access_email_verification_policy_and_batch_limit(): void
    {
        $location = Location::factory()->create();
        $item = Item::factory()->create(['location_id' => $location->id]);

        // pelaksana_5r has no ViewAny:Location or ViewAny:Item -> 403
        $this->actingAs($this->pelaksana5R->fresh())
            ->get(route('filament.admin.print.locations', ['ids' => $location->id]))
            ->assertForbidden();

        $this->actingAs($this->pelaksana5R->fresh())
            ->get(route('filament.admin.print.items', ['ids' => $item->id]))
            ->assertForbidden();

        // Roleless user -> 403
        $roleless = User::factory()->create(['email' => 'roleless@inalum.id']);
        $this->actingAs($roleless->fresh())
            ->get(route('filament.admin.print.locations', ['ids' => $location->id]))
            ->assertForbidden();

        // Synthetic PWA user even with super_admin role -> 403
        $synthetic = User::factory()->create(['email' => '39214999@SYNTHETIC.INALUM.ID']);
        $synthetic->assignRole('super_admin');
        $this->actingAs($synthetic->fresh())
            ->get(route('filament.admin.print.items', ['ids' => $item->id]))
            ->assertForbidden();

        // Authorized staff_penyelia (has ViewAny:Location & ViewAny:Item) -> 200
        $this->actingAs($this->staffPenyelia->fresh())
            ->get(route('filament.admin.print.locations', ['ids' => $location->id]))
            ->assertOk();

        // Batch limit DoS protection (>100 IDs -> 422)
        $tooManyIds = implode(',', array_map(static fn (int $i): string => '01TEST' . str_pad((string) $i, 20, '0', STR_PAD_LEFT), range(1, 101)));
        $this->actingAs($this->superAdmin->fresh())
            ->get(route('filament.admin.print.items', ['ids' => $tooManyIds]))
            ->assertStatus(422);
    }

    public function test_canonical_rbac_roles_cannot_be_deleted_even_by_super_admin_while_custom_roles_can(): void
    {
        foreach (['super_admin', 'managerial_staff', 'staff_penyelia', 'pelaksana_5r'] as $canonicalRole) {
            $role = Role::findByName($canonicalRole, 'web');

            try {
                $role->delete();
                $this->fail("Expected DomainException when deleting canonical role {$canonicalRole}.");
            } catch (DomainException $e) {
                $this->assertStringContainsString('tidak dapat dihapus', $e->getMessage());
            }

            $this->assertDatabaseHas('roles', ['name' => $canonicalRole]);
        }

        $customRole = Role::create(['name' => 'temporary_observer', 'guard_name' => 'web']);
        $this->assertTrue((bool) $customRole->delete());
        $this->assertDatabaseMissing('roles', ['name' => 'temporary_observer']);
    }

    public function test_user_sync_roles_retaining_super_admin_succeeds_on_last_standing_admin_and_excludes_synthetic_or_unverified(): void
    {
        // Synthetic & unverified super_admins must NOT dilute isLastStandingSuperAdmin()
        $syntheticSa = User::factory()->create(['email' => '999999@SYNTHETIC.INALUM.ID']);
        $syntheticSa->assignRole('super_admin');

        $unverifiedSa = User::factory()->unverified()->create(['email' => 'unverified.sa@inalum.id']);
        $unverifiedSa->assignRole('super_admin');

        $this->assertTrue($this->superAdmin->fresh()->isLastStandingSuperAdmin());

        // Retaining super_admin while adding a secondary role must SUCCEED even with Spatie events_enabled=true
        $this->superAdmin->syncRoles(['super_admin', 'managerial_staff']);

        $freshAdmin = $this->superAdmin->fresh();
        $this->assertTrue($freshAdmin->hasRole('super_admin'));
        $this->assertTrue($freshAdmin->hasRole('managerial_staff'));

        // Stripping super_admin must still throw DomainException
        $this->expectException(DomainException::class);
        $freshAdmin->syncRoles(['managerial_staff']);
    }

    public function test_can_access_panel_blocks_roleless_and_case_insensitive_synthetic_accounts(): void
    {
        $panel = filament()->getPanel('admin');

        $roleless = User::factory()->create(['email' => 'norole@inalum.id']);
        $this->assertFalse($roleless->fresh()->canAccessPanel($panel));

        $upperSynthetic = User::factory()->create(['email' => '123456@SYNTHETIC.INALUM.ID']);
        $upperSynthetic->assignRole('super_admin');
        $this->assertFalse($upperSynthetic->fresh()->canAccessPanel($panel));

        $this->assertTrue($this->pelaksana5R->fresh()->canAccessPanel($panel));
    }

    public function test_pwa_inventory_scoped_token_is_blocked_from_admin_master_apis_but_works_for_field_operations(): void
    {
        // Even if linked to a super_admin user, a 6-digit PIN ['inventory'] PWA token must NOT access admin CRUD APIs!
        $employee = Employee::factory()->create([
            'user_id' => $this->superAdmin->id,
            'namecode' => '38626099',
            'pin' => Hash::make('482910'),
            'is_active' => true,
        ]);

        $pwaToken = $this->superAdmin->createToken('inventory-pwa', ['inventory'])->plainTextToken;
        $location = Location::factory()->create();
        $item = Item::factory()->create([
            'location_id' => $location->id,
            'type' => 'consumable',
            'current_stock' => 20,
        ]);

        // Field PWA operational routes MUST succeed with ['inventory'] token
        $this->withToken($pwaToken)
            ->getJson('/api/v1/inventory/catalog')
            ->assertOk();

        $this->withToken($pwaToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk();

        $this->withToken($pwaToken)
            ->postJson("/api/v1/inventory/items/{$item->id}/take", [
                'quantity' => 2,
                'client_uuid' => Str::uuid()->toString(),
            ])
            ->assertStatus(201);

        // Master data / Admin APIs MUST be blocked (403 Forbidden)
        $this->withToken($pwaToken)
            ->postJson('/api/v1/inventory/items', [
                'location_id' => $location->id,
                'name' => 'Rogue Item',
                'sku' => 'ROGUE-001',
                'type' => 'consumable',
                'unit' => 'pcs',
                'current_stock' => 50,
                'minimum_stock' => 5,
            ])
            ->assertForbidden();

        $this->withToken($pwaToken)
            ->deleteJson("/api/v1/inventory/items/{$item->id}")
            ->assertForbidden();

        $this->withToken($pwaToken)
            ->postJson('/api/v1/inventory/locations', [
                'name' => 'Rogue Cabinet',
                'code' => 'ROGUE-CAB',
            ])
            ->assertForbidden();

        $this->withToken($pwaToken)
            ->getJson('/api/v1/hr/employees')
            ->assertForbidden();

        $this->withToken($pwaToken)
            ->getJson('/api/v1/hr/departments')
            ->assertForbidden();

        $this->withToken($pwaToken)
            ->getJson('/api/v1/visual-board/abnormalities')
            ->assertForbidden();

        // Non-privileged role (pelaksana_5r) via session/admin token is also blocked by Policies
        $department = Department::factory()->create();
        $this->actingAs($this->pelaksana5R->fresh())
            ->deleteJson("/api/v1/hr/departments/{$department->id}")
            ->assertForbidden();

        // Authorized super_admin creating item via API atomically writes an opening InventoryLedger
        $this->actingAs($this->superAdmin->fresh())
            ->postJson('/api/v1/inventory/items', [
                'location_id' => $location->id,
                'name' => 'Barang Resmi Admin',
                'sku' => 'ADM-RESMI-001',
                'type' => 'consumable',
                'unit' => 'pcs',
                'current_stock' => 15,
                'minimum_stock' => 5,
            ])
            ->assertStatus(201);

        $createdItem = Item::where('sku', 'ADM-RESMI-001')->firstOrFail();
        $this->assertDatabaseHas('inventory_ledgers', [
            'item_id' => $createdItem->id,
            'type' => 'in',
            'quantity' => 15,
            'stock_before' => 0,
            'stock_after' => 15,
        ]);
    }

    public function test_employee_attendance_form_saves_cleanly_under_strict_mode_without_nonexistent_notes_column(): void
    {
        $employee = Employee::factory()->create(['is_active' => true]);

        $this->actingAs($this->superAdmin->fresh());

        Livewire::test(CreateEmployeeAttendance::class)
            ->fillForm([
                'employee_id' => $employee->id,
                'date' => now()->toDateString(),
                'status' => 'present',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('employee_attendances', [
            'employee_id' => $employee->id,
            'status' => 'present',
        ]);
    }

    public function test_quick_link_form_rejects_dangerous_non_http_schemes_and_accepts_https(): void
    {
        $this->actingAs($this->superAdmin->fresh());

        foreach (['smb://evil.local/share', 'file:///etc/passwd', 'data:text/html,<h1>x</h1>', 'javascript:alert(1)'] as $badUrl) {
            Livewire::test(CreateQuickLink::class)
                ->fillForm([
                    'title' => 'Tautan Berbahaya',
                    'url' => $badUrl,
                    'is_active' => true,
                ])
                ->call('create')
                ->assertHasFormErrors(['url']);
        }

        Livewire::test(CreateQuickLink::class)
            ->fillForm([
                'title' => 'Portal Resmi INALUM',
                'url' => 'https://inalum.id',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('quick_links', ['url' => 'https://inalum.id']);
    }

    public function test_trashed_position_can_be_opened_in_edit_page_without_404(): void
    {
        $position = Position::factory()->create(['name' => 'Jabatan Arsip Test']);
        $position->delete();

        $this->actingAs($this->superAdmin->fresh());

        Livewire::test(EditPosition::class, ['record' => $position->getKey()])
            ->assertSuccessful();
    }

    public function test_hydrated_non_admin_widgets_and_kiosk_endpoints_have_zero_lazy_loading_or_null_deref_crashes(): void
    {
        // Hydrate fresh models from DB so wasRecentlyCreated === false (strict preventLazyLoading enforced!)
        $picEmployee = Employee::factory()->create(['user_id' => $this->staffPenyelia->id, 'is_active' => true]);
        $zone = Zone::factory()->create(['pic_utama_id' => $picEmployee->id, 'is_active' => true]);

        $schedule = MonthlySchedule::factory()->create([
            'zone_id' => $zone->id,
            'created_by' => $this->staffPenyelia->id,
            'status' => 'draft',
        ]);

        // Test AbnormalityService + AbnormalityObserver under strict mode with hydrated zone
        $abnormality = app(AbnormalityService::class)->createAbnormality([
            'zone_id' => $zone->id,
            'date_found' => now()->toDateString(),
            'problem_description' => 'Strict mode lazy-load check',
            'reported_by_id' => $this->pelaksana5R->id,
        ]);
        $this->assertNotNull($abnormality->id);

        // Hydrated staff_penyelia loading widgets must NOT trigger LazyLoadingViolationException
        $this->actingAs($this->staffPenyelia->fresh());
        Livewire::test(PendingMonthlySchedulesTable::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$schedule]);

        Livewire::test(PendingAbnormalitiesTable::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$abnormality]);

        // EmployeeAttendanceRepository with active absence + soft-deleted employee must NOT crash
        $activeAbsentEmp = Employee::factory()->create(['is_active' => true]);
        $deletedEmp = Employee::factory()->create(['is_active' => true]);
        $today = now()->toDateString();

        EmployeeAttendance::create([
            'employee_id' => $activeAbsentEmp->id,
            'date' => $today,
            'status' => 'sick',
        ]);
        EmployeeAttendance::create([
            'employee_id' => $deletedEmp->id,
            'date' => $today,
            'status' => 'leave',
        ]);
        $deletedEmp->delete();

        $summary = app(EmployeeAttendanceRepository::class)->getTodaySummary($today);
        $this->assertSame(1, $summary['sick_count']);
        $this->assertSame(0, $summary['on_leave_count']);

        // Kiosk general & org documents + visual board kiosk under strict mode
        GeneralDocument::create([
            'domain' => 'organization',
            'title' => 'Bagan Struktur Divisi IIA',
            'category' => 'structure',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        GeneralDocument::create([
            'domain' => 'visual_board',
            'title' => 'Basic Rule 5R IIA',
            'category' => 'basic_rule',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->getJson('/api/v1/hr/kiosk/organization-documents')->assertOk();
        $this->getJson('/api/v1/visual-board/kiosk/general-documents')->assertOk();
        $this->getJson('/api/v1/visual-board/kiosk')->assertOk();

        // AssetLoan timeline with returns & soft-deleted employee must NOT crash
        $loanEmployee = Employee::factory()->create(['is_active' => true]);
        $assetItem = Item::factory()->asset()->create(['current_stock' => 5]);
        $borrowLedger = InventoryLedger::factory()->create([
            'item_id' => $assetItem->id,
            'user_id' => $this->superAdmin->id,
            'type' => 'borrow',
        ]);
        $returnLedger = InventoryLedger::factory()->create([
            'item_id' => $assetItem->id,
            'user_id' => $this->superAdmin->id,
            'type' => 'return',
        ]);
        $loan = AssetLoan::factory()->create([
            'item_id' => $assetItem->id,
            'employee_id' => $loanEmployee->id,
            'borrow_ledger_id' => $borrowLedger->id,
            'quantity' => 2,
            'returned_quantity' => 1,
            'fully_returned_at' => null,
        ]);
        AssetLoanReturn::create([
            'asset_loan_id' => $loan->id,
            'ledger_id' => $returnLedger->id,
            'quantity' => 1,
            'returned_at' => now(),
        ]);
        $loanEmployee->delete();

        $this->actingAs($this->superAdmin->fresh());
        Livewire::test(ListAssetLoans::class)
            ->assertSuccessful()
            ->mountTableAction('view_timeline', $loan)
            ->assertSuccessful();
    }

    public function test_store_abnormality_request_accepts_valid_inspection_criteria_id(): void
    {
        $zone = Zone::factory()->create();
        $criteria = InspectionCriteria::factory()->create(['zone_id' => $zone->id]);

        $this->actingAs($this->superAdmin->fresh())
            ->postJson('/api/v1/visual-board/abnormalities', [
                'zone_id' => $zone->id,
                'inspection_criteria_id' => $criteria->id,
                'date_found' => now()->toDateString(),
                'problem_description' => 'Label rak terkelupas',
            ])
            ->assertStatus(201);
    }
}
