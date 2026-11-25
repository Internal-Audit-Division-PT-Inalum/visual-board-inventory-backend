<?php

namespace App\Domains\Core\Models;

use App\Domains\HR\Models\Employee;
use App\Shared\Concerns\HasUlid;
use Database\Factories\UserFactory;
use DomainException;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property-read Employee|null $employee
 */
class User extends Authenticatable implements FilamentUser, HasAvatar, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, HasUlid, LogsActivity, Notifiable {
        HasRoles::bootHasRoles as spatieBootHasRoles;
        HasRoles::removeRole as spatieRemoveRole;
        HasRoles::syncRoles as spatieSyncRoles;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('security')
            ->logFillable()
            ->logExcept(['password', 'remember_token'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Re-entrancy flag preventing Spatie's internal removeRole() during syncRoles()
     * (when permission.events_enabled = true) from falsely tripping the last-standing
     * super_admin guard when super_admin is retained in the incoming role set.
     */
    private bool $isSyncingRoles = false;

    public static function bootHasRoles(): void
    {
        static::deleting(function (User $user): void {
            if ($user->isLastStandingSuperAdmin(lock: true)) {
                throw new DomainException('Operasi ditolak. Sistem wajib memiliki minimal satu akun Super Admin aktif.');
            }
        });

        static::spatieBootHasRoles();
    }

    public function isSyntheticPwaAccount(): bool
    {
        return str_ends_with(strtolower((string) $this->email), '@synthetic.inalum.id');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->isSyntheticPwaAccount()) {
            return false;
        }

        if ($this->relationLoaded('roles')) {
            return $this->roles->isNotEmpty();
        }

        return $this->roles()->exists();
    }

    /**
     * Returns the linked employee's uploaded avatar as a same-origin root-relative path
     * (compliant with strict CSP `img-src 'self' data: blob:` across localhost/LAN/prod),
     * or null to delegate to `LocalSvgAvatarProvider`.
     */
    public function getFilamentAvatarUrl(): ?string
    {
        if (! $this->exists) {
            return null;
        }

        if (! $this->relationLoaded('employee')) {
            $this->setRelation('employee', $this->employee()->with('media')->first());
        }

        $employee = $this->employee;
        if (! $employee instanceof Employee) {
            return null;
        }

        if (! $employee->relationLoaded('media')) {
            $employee->load('media');
        }

        $media = $employee->getFirstMedia('avatar');
        if ($media === null) {
            return null;
        }

        $url = $media->getUrl();
        if ($url === '') {
            return null;
        }

        if ($media->disk === 'public') {
            $path = parse_url($url, PHP_URL_PATH);
            if (is_string($path) && $path !== '') {
                return $path;
            }
        }

        return $url;
    }

    public function isLastStandingSuperAdmin(bool $lock = false): bool
    {
        if (! $this->exists || $this->isSyntheticPwaAccount() || $this->email_verified_at === null) {
            return false;
        }

        if (! $this->hasRole('super_admin')) {
            return false;
        }

        $query = static::role('super_admin')
            ->whereNotNull('email_verified_at')
            ->whereRaw('LOWER(email) NOT LIKE ?', ['%@synthetic.inalum.id']);

        if ($lock) {
            return count($query->lockForUpdate()->toBase()->get(['id'])) <= 1;
        }

        return $query->count() <= 1;
    }

    /**
     * @param  string|int|array<mixed>|\Spatie\Permission\Contracts\Role|Collection<int, mixed>|\BackedEnum  ...$role
     */
    public function removeRole(...$role): static
    {
        if ($this->isSyncingRoles) {
            return $this->spatieRemoveRole(...$role);
        }

        $targetRoles = collect($role)->flatten();
        $isRemovingSuperAdmin = $this->containsSuperAdminRole($targetRoles);

        if (! $isRemovingSuperAdmin) {
            return $this->spatieRemoveRole(...$role);
        }

        return DB::transaction(function () use ($role): static {
            if ($this->isLastStandingSuperAdmin(lock: true)) {
                throw new DomainException('Operasi ditolak. Sistem wajib memiliki minimal satu akun Super Admin aktif.');
            }

            return $this->spatieRemoveRole(...$role);
        });
    }

    /**
     * @param  string|int|array<mixed>|\Spatie\Permission\Contracts\Role|Collection<int, mixed>|\BackedEnum  ...$roles
     */
    public function syncRoles(...$roles): static
    {
        return DB::transaction(function () use ($roles): static {
            if ($this->exists && $this->isLastStandingSuperAdmin(lock: true)) {
                $incomingRoles = collect($roles)->flatten();

                if (! $this->containsSuperAdminRole($incomingRoles)) {
                    throw new DomainException('Operasi ditolak. Sistem wajib memiliki minimal satu akun Super Admin aktif.');
                }
            }

            $this->isSyncingRoles = true;

            try {
                return $this->spatieSyncRoles(...$roles);
            } finally {
                $this->isSyncingRoles = false;
            }
        });
    }

    /**
     * @param  Collection<int, mixed>  $roles
     */
    private function containsSuperAdminRole(Collection $roles): bool
    {
        $superAdminRole = null;

        return $roles->contains(function (mixed $item) use (&$superAdminRole): bool {
            if ($item instanceof \Spatie\Permission\Contracts\Role) {
                return $item->name === 'super_admin';
            }

            if ($item === 'super_admin') {
                return true;
            }

            if (is_int($item) || is_string($item)) {
                $superAdminRole ??= Role::where('name', 'super_admin')->first();

                return $superAdminRole !== null && (string) $superAdminRole->getKey() === (string) $item;
            }

            return false;
        });
    }

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }
}
