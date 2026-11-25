<?php

declare(strict_types=1);

namespace Tests\Feature\Hardening;

use App\Domains\Core\Models\User;
use App\Domains\HR\Models\Employee;
use App\Domains\Inventory\Models\InventoryLedger;
use App\Domains\Inventory\Models\Item;
use App\Domains\VisualBoard\Models\FiveREvaluation;
use App\Domains\VisualBoard\Models\MonthlySchedule;
use App\Domains\VisualBoard\Models\Workstation;
use App\Domains\VisualBoard\Models\Zone;
use App\Exports\InventoryLedgerExport;
use App\Exports\StockOpnameExport;
use App\Filament\Pages\ApprovalCenter;
use App\Filament\Pages\CustomDashboard;
use App\Filament\Resources\MasterWorkstationCriterias\MasterWorkstationCriteriaResource;
use App\Filament\Resources\QuickLinks\Pages\ListQuickLinks;
use App\Filament\Resources\QuickLinks\QuickLinkResource;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Workstations\Pages\EditWorkstation;
use App\Filament\Resources\Workstations\WorkstationResource;
use App\Filament\Widgets\CriticalStockAlertTableWidget;
use App\Filament\Widgets\DashboardHeaderWidget;
use App\Filament\Widgets\UnifiedExecutiveOverviewWidget;
use App\Http\Resources\Api\VisualBoard\VisualBoardResource;
use App\Services\VisualBoard\FiveREvaluationService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Sheet;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ReflectionProperty;
use Tests\TestCase;

class Wave3ArchitectureAndPerformanceTest extends TestCase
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

        $this->superAdmin = User::factory()->create(['name' => 'Super Admin Wave3', 'email' => 'sa.w3@inalum.id']);
        $this->superAdmin->assignRole('super_admin');

        $this->managerialStaff = User::factory()->create(['name' => 'Managerial Wave3', 'email' => 'ms.w3@inalum.id']);
        $this->managerialStaff->assignRole('managerial_staff');

        $this->staffPenyelia = User::factory()->create(['name' => 'Staff Penyelia Wave3', 'email' => 'sp.w3@inalum.id']);
        $this->staffPenyelia->assignRole('staff_penyelia');

        $this->pelaksana5R = User::factory()->create(['name' => 'Pelaksana 5R Wave3', 'email' => 'p5r.w3@inalum.id']);
        $this->pelaksana5R->assignRole('pelaksana_5r');
    }

    public function test_unified_executive_overview_widget_enforces_rbac_and_60s_polling(): void
    {
        $pollingProp = new ReflectionProperty(UnifiedExecutiveOverviewWidget::class, 'pollingInterval');
        $this->assertSame('60s', $pollingProp->getDefaultValue());

        $this->actingAs($this->pelaksana5R);
        Livewire::test(UnifiedExecutiveOverviewWidget::class)
            ->assertSuccessful()
            ->assertSee('Temuan 5R Aktif')
            ->assertSee('Jadwal 5R')
            ->assertDontSee('Katalog Inventaris')
            ->assertDontSee('Peminjaman Aset');

        $this->actingAs($this->staffPenyelia);
        Livewire::test(UnifiedExecutiveOverviewWidget::class)
            ->assertSuccessful()
            ->assertSee('Katalog Inventaris')
            ->assertSee('Temuan 5R Aktif')
            ->assertSee('Jadwal 5R')
            ->assertDontSee('Peminjaman Aset');

        $this->actingAs($this->managerialStaff);
        Livewire::test(UnifiedExecutiveOverviewWidget::class)
            ->assertSuccessful()
            ->assertSee('Katalog Inventaris')
            ->assertSee('Peminjaman Aset')
            ->assertSee('Temuan 5R Aktif')
            ->assertSee('Jadwal 5R');
    }

    public function test_dashboard_widgets_and_header_hide_unauthorized_inventory_and_approval_surfaces(): void
    {
        $this->actingAs($this->pelaksana5R);

        $this->assertFalse(CriticalStockAlertTableWidget::canView());
        $this->assertNotContains(CriticalStockAlertTableWidget::class, (new CustomDashboard)->getWidgets());

        Livewire::test(DashboardHeaderWidget::class)
            ->assertSuccessful()
            ->assertDontSee('Plakat QR Lemari')
            ->assertDontSee('Approval Center');

        $this->actingAs($this->staffPenyelia);
        $this->assertTrue(CriticalStockAlertTableWidget::canView());

        $this->actingAs($this->superAdmin);
        Livewire::test(DashboardHeaderWidget::class)
            ->assertSuccessful()
            ->assertSee('Plakat QR Lemari')
            ->assertSee('Approval Center');
    }

    public function test_approval_center_access_and_navigation_badge_respect_role_boundaries(): void
    {
        $zone = Zone::factory()->create();
        MonthlySchedule::factory()->create([
            'zone_id' => $zone->id,
            'status' => 'draft',
            'period_month' => '2026-11-01',
        ]);

        $this->actingAs($this->pelaksana5R);
        $this->assertFalse(ApprovalCenter::canAccess());
        $this->assertNull(ApprovalCenter::getNavigationBadge());

        $picEmployee = Employee::factory()->create(['user_id' => $this->pelaksana5R->id]);
        $zone->update(['pic_utama_id' => $picEmployee->id]);
        $this->assertTrue(ApprovalCenter::canAccess());
        $this->assertSame('1', ApprovalCenter::getNavigationBadge());

        $this->actingAs($this->managerialStaff);
        $this->assertTrue(ApprovalCenter::canAccess());
        $this->assertSame('1', ApprovalCenter::getNavigationBadge());
        $this->assertSame('warning', ApprovalCenter::getNavigationBadgeColor());
    }

    public function test_five_r_evaluation_service_parses_clamps_and_visual_board_resource_hides_file_path(): void
    {
        Storage::fake('local');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A10', 'Nilai Total 5R');
        $sheet->setCellValue('B10', '94.75');

        $path = 'evaluations/valid-eval.xlsx';
        $fullPath = Storage::disk('local')->path($path);
        @mkdir(dirname($fullPath), 0777, true);
        (new Xlsx($spreadsheet))->save($fullPath);

        $service = app(FiveREvaluationService::class);
        $this->assertSame(94.75, $service->extractTotalScoreFromStorage($path));
        $this->assertNull($service->extractTotalScoreFromStorage('evaluations/missing.xlsx'));

        $overflowSpreadsheet = new Spreadsheet;
        $overflowSheet = $overflowSpreadsheet->getActiveSheet();
        $overflowSheet->setCellValue('A5', 'Nilai Total');
        $overflowSheet->setCellValue('C5', '125.5');

        $overflowPath = 'evaluations/overflow-eval.xlsx';
        $overflowFullPath = Storage::disk('local')->path($overflowPath);
        (new Xlsx($overflowSpreadsheet))->save($overflowFullPath);

        $this->assertSame(99.99, $service->extractTotalScoreFromStorage($overflowPath));

        $evaluation = FiveREvaluation::create([
            'month' => 11,
            'year' => 2026,
            'type' => 'self_assessment',
            'evaluation_file' => 'evaluations/secret-internal-file.xlsx',
            'total_score' => 94.75,
        ]);

        $payload = (new VisualBoardResource([
            'open_abnormality_count' => 0,
            'compliance_percentage' => 100,
            'safety_streak_days' => 10,
            'kaizen_implemented_count' => 0,
            'abnormalities' => collect(),
            'kaizen_champions' => [],
            'schedule_matrix' => [],
            'weekly_trend' => [],
            'five_r_evaluations' => collect([$evaluation]),
        ]))->toArray(Request::create('/api/v1/visual-board'));

        $this->assertCount(1, $payload['five_r_evaluations']);
        $this->assertArrayNotHasKey('evaluation_file', $payload['five_r_evaluations'][0]);
        $this->assertSame(94.75, $payload['five_r_evaluations'][0]['total_score']);
    }

    public function test_workstation_master_criteria_and_quick_link_resources_follow_clean_architecture_standards(): void
    {
        $this->assertSame('Visual Board 5R', WorkstationResource::getNavigationGroup());
        $this->assertSame('name', WorkstationResource::getRecordTitleAttribute());
        $this->assertSame('Visual Board 5R', MasterWorkstationCriteriaResource::getNavigationGroup());
        $this->assertSame('standard_criteria', MasterWorkstationCriteriaResource::getRecordTitleAttribute());

        $this->assertSame('Portal & Mading', QuickLinkResource::getNavigationGroup());
        $this->assertSame('Tautan Cepat', QuickLinkResource::getModelLabel());

        $zone = Zone::factory()->create();
        $employee = Employee::factory()->create();
        $workstation = Workstation::create([
            'zone_id' => $zone->id,
            'name' => 'WS-Audit-01',
            'employee_id' => $employee->id,
        ]);
        $workstation->delete();

        $this->actingAs($this->superAdmin);

        Livewire::test(EditWorkstation::class, ['record' => $workstation->getKey()])
            ->assertSuccessful();

        Livewire::test(ListQuickLinks::class)
            ->assertSuccessful();
    }

    public function test_user_form_prevents_noisy_role_audit_logs_and_enforces_password_min_length(): void
    {
        $target = User::factory()->create(['name' => 'Target User Awal', 'email' => 'target.w3@inalum.id']);
        $target->assignRole('pelaksana_5r');

        $this->actingAs($this->superAdmin);

        Log::spy();

        Livewire::test(EditUser::class, ['record' => $target->getKey()])
            ->fillForm([
                'name' => 'Target User Diperbarui',
                'email' => 'target.w3@inalum.id',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Log::shouldNotHaveReceived('info');

        $this->assertSame('Target User Diperbarui', $target->fresh()->name);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Short Pass User',
                'email' => 'short.pass@inalum.id',
                'password' => '12345',
            ])
            ->call('create')
            ->assertHasFormErrors(['password' => 'min']);
    }

    public function test_exports_implement_streaming_from_query_and_ledger_summary_respects_mutation_type(): void
    {
        $stockExport = new StockOpnameExport('Auditor Wave3');
        $this->assertInstanceOf(FromQuery::class, $stockExport);
        $this->assertNotInstanceOf(FromCollection::class, $stockExport);

        $ledgerMixedExport = new InventoryLedgerExport(type: null, auditorName: 'Auditor Wave3');
        $this->assertInstanceOf(FromQuery::class, $ledgerMixedExport);
        $this->assertNotInstanceOf(FromCollection::class, $ledgerMixedExport);

        $item = Item::factory()->create(['current_stock' => 20]);
        $inLedger = InventoryLedger::factory()->create([
            'item_id' => $item->id,
            'user_id' => $this->superAdmin->id,
            'type' => 'in',
            'quantity' => 10,
            'stock_before' => 10,
            'stock_after' => 20,
        ]);
        $outLedger = InventoryLedger::factory()->create([
            'item_id' => $item->id,
            'user_id' => $this->superAdmin->id,
            'type' => 'out',
            'quantity' => 4,
            'stock_before' => 20,
            'stock_after' => 16,
        ]);

        // Mixed-type summary must count rows, not sum mixed directions
        $ledgerMixedExport->map($inLedger);
        $ledgerMixedExport->map($outLedger);

        $mixedSpreadsheet = new Spreadsheet;
        $mixedSheet = $this->createMock(Sheet::class);
        $mixedSheet->method('getDelegate')->willReturn($mixedSpreadsheet->getActiveSheet());
        $ledgerMixedExport->registerEvents()[AfterSheet::class](new AfterSheet($mixedSheet, $ledgerMixedExport));

        $this->assertSame('TOTAL BARIS MUTASI TERCATAT', $mixedSpreadsheet->getActiveSheet()->getCell('A8')->getValue());
        $this->assertSame(2, $mixedSpreadsheet->getActiveSheet()->getCell('G8')->getValue());

        // Single-type summary uses Excel SUM formula across homogeneous quantities
        $ledgerInExport = new InventoryLedgerExport(type: 'in', auditorName: 'Auditor Wave3');
        $ledgerInExport->map($inLedger);

        $inSpreadsheet = new Spreadsheet;
        $inSheet = $this->createMock(Sheet::class);
        $inSheet->method('getDelegate')->willReturn($inSpreadsheet->getActiveSheet());
        $ledgerInExport->registerEvents()[AfterSheet::class](new AfterSheet($inSheet, $ledgerInExport));

        $this->assertSame('TOTAL KUANTITAS MUTASI (IN)', $inSpreadsheet->getActiveSheet()->getCell('A7')->getValue());
        $this->assertSame('=SUM(G6:G6)', $inSpreadsheet->getActiveSheet()->getCell('G7')->getValue());
    }
}
