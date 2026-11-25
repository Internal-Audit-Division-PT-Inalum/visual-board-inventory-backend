<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domains\Core\Models\User;
use App\Domains\VisualBoard\Models\Abnormality;
use App\Domains\VisualBoard\Models\InspectionCriteria;
use App\Domains\VisualBoard\Models\MonthlySchedule;
use App\Domains\VisualBoard\Models\Zone;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

test('every filament resource recordTitleAttribute maps to an existing database column', function (): void {
    $resources = Filament::getPanel('admin')->getResources();

    expect($resources)->not->toBeEmpty();

    foreach ($resources as $resourceClass) {
        $titleAttribute = $resourceClass::getRecordTitleAttribute();
        if (! is_string($titleAttribute) || $titleAttribute === '') {
            continue;
        }

        $modelClass = $resourceClass::getModel();
        /** @var Model $model */
        $model = new $modelClass;
        $table = $model->getTable();

        expect(Schema::hasColumn($table, $titleAttribute))
            ->toBeTrue("Resource {$resourceClass} declares recordTitleAttribute [{$titleAttribute}] which does not exist on table [{$table}].");
    }
});

test('edit pages for monthly schedules, abnormalities, and inspection criterias render without missing attribute errors', function (): void {
    $role = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create([
        'name' => 'Super Admin',
        'email' => 'admin@admin.com',
        'email_verified_at' => now(),
    ]);
    $admin->assignRole($role);

    $zone = Zone::factory()->create(['name' => 'Zona 1']);

    $schedule = MonthlySchedule::factory()->create([
        'zone_id' => $zone->id,
        'period_month' => '2026-11-01',
        'status' => 'in_progress',
        'created_by' => $admin->id,
    ]);

    $abnormality = Abnormality::factory()->create([
        'zone_id' => $zone->id,
        'problem_description' => 'Label rak lemari perlu perapian',
        'status' => 'open',
    ]);

    $criteria = InspectionCriteria::create([
        'zone_id' => $zone->id,
        'item_group' => 'Ringkas',
        'criteria_code' => 'R1-01',
        'description' => 'Tidak ada barang tidak terpakai di area kerja',
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->get("/admin/monthly-schedules/{$schedule->id}/edit")
        ->assertOk();

    $this->actingAs($admin)
        ->get("/admin/abnormalities/{$abnormality->id}/edit")
        ->assertOk();

    $this->actingAs($admin)
        ->get("/admin/inspection-criterias/{$criteria->id}/edit")
        ->assertOk();
});
