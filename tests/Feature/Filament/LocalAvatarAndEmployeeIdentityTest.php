<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domains\Core\Models\User;
use App\Domains\HR\Models\Department;
use App\Domains\HR\Models\Employee;
use App\Domains\HR\Models\Position;
use App\Filament\AvatarProviders\LocalSvgAvatarProvider;
use App\Http\Resources\Auth\UserSessionResource;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

test('local svg avatar provider extracts clean initials and generates base64 data uri without external domains', function (): void {
    expect(LocalSvgAvatarProvider::extractInitials('Super Admin'))->toBe('SA')
        ->and(LocalSvgAvatarProvider::extractInitials('Hafidz Arif Purwanto'))->toBe('HA')
        ->and(LocalSvgAvatarProvider::extractInitials('Admin'))->toBe('A')
        ->and(LocalSvgAvatarProvider::extractInitials('[SYSTEM] Auditor Utama'))->toBe('SA')
        ->and(LocalSvgAvatarProvider::extractInitials('   '))->toBe('U')
        ->and(LocalSvgAvatarProvider::extractInitials('<script>alert(1)</script>'))->toBe('S');

    $user = User::factory()->create(['name' => 'Super Admin', 'email' => 'superadmin@inalum.id']);
    $provider = new LocalSvgAvatarProvider;
    $avatarUrl = $provider->get($user);

    expect($avatarUrl)->toStartWith('data:image/svg+xml;base64,')
        ->and($avatarUrl)->not->toContain('ui-avatars.com');

    $decodedSvg = base64_decode(substr($avatarUrl, strlen('data:image/svg+xml;base64,')), true);
    expect($decodedSvg)->toBeString()
        ->and($decodedSvg)->toContain('<svg')
        ->and($decodedSvg)->toContain('>SA</text>');
});

test('user filament avatar falls back cleanly to local svg without lazy loading violations and uses same-origin path when employee avatar exists', function (): void {
    Storage::fake('public');

    $user = User::factory()->create([
        'name' => 'Hafidz Arif Purwanto',
        'email' => 'hafidz@inalum.id',
    ]);

    // 1. User without linked employee -> returns null safely without LazyLoadingViolationException
    expect($user->getFilamentAvatarUrl())->toBeNull();
    expect(Filament::getUserAvatarUrl($user))->toStartWith('data:image/svg+xml;base64,');

    // 2. Link employee with uploaded avatar on public disk -> returns root-relative /storage/... path
    $dept = Department::create(['name' => 'SIA (Smelter Internal Audit)']);
    $position = Position::factory()->create(['name' => 'Kepala Departemen', 'hierarchy_level' => 4]);

    $employee = Employee::create([
        'user_id' => $user->id,
        'department_id' => $dept->id,
        'position_id' => $position->id,
        'namecode' => '38626004',
        'name' => 'Hafidz Arif Purwanto',
        'is_active' => true,
    ]);

    $employee->addMedia(UploadedFile::fake()->image('avatar.png', 100, 100))
        ->toMediaCollection('avatar');

    $freshUser = User::findOrFail($user->id);
    $avatarUrl = $freshUser->getFilamentAvatarUrl();

    expect($avatarUrl)->toBeString()
        ->and($avatarUrl)->toStartWith('/storage/')
        ->and($avatarUrl)->not->toContain('http://')
        ->and($avatarUrl)->not->toContain('https://');
});

test('employees table drops redundant employee_code column while preserving read-only api compatibility', function (): void {
    expect(Schema::hasColumn('employees', 'employee_code'))->toBeFalse()
        ->and(Schema::hasColumn('employees', 'namecode'))->toBeTrue();

    $dept = Department::create(['name' => 'SIA']);
    $position = Position::factory()->create(['name' => 'Lead Auditor', 'hierarchy_level' => 5]);
    $user = User::factory()->create(['name' => 'Tengku Amrizal Azwin', 'email' => 'amri@inalum.id']);

    $employee = Employee::create([
        'user_id' => $user->id,
        'department_id' => $dept->id,
        'position_id' => $position->id,
        'namecode' => '39016011',
        'name' => 'Tengku Amrizal Azwin',
        'is_active' => true,
    ])->load('department');

    expect($employee->employee_code)->toBe('39016011');

    $payload = (new UserSessionResource($employee))->toArray(Request::create('/api/v1/inventory/auth/me'));
    expect($payload['namecode'])->toBe('39016011')
        ->and($payload['employee_code'])->toBe('39016011');
});

test('admin employees page renders single namecode column and csp-compliant inline avatar without ui-avatars', function (): void {
    $role = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create([
        'name' => 'Super Admin',
        'email' => 'admin@admin.com',
        'email_verified_at' => now(),
    ]);
    $admin->assignRole($role);

    $dept = Department::create(['name' => 'SIA (Smelter Internal Audit)']);
    $position = Position::factory()->create(['name' => 'Kepala Departemen', 'hierarchy_level' => 4]);

    Employee::create([
        'department_id' => $dept->id,
        'position_id' => $position->id,
        'namecode' => '38626004',
        'name' => 'Hafidz Arif Purwanto',
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)->get('/admin/employees');

    $response->assertOk()
        ->assertHeader('Content-Security-Policy')
        ->assertSee('Namecode')
        ->assertDontSee('Namecode / NIK')
        ->assertDontSee('Kode Pegawai')
        ->assertSee('38626004')
        ->assertSee('data:image/svg+xml;base64,')
        ->assertDontSee('ui-avatars.com');

    expect((string) $response->headers->get('Content-Security-Policy'))
        ->toContain("img-src 'self' data: blob:");
});
