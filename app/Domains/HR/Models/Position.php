<?php

namespace App\Domains\HR\Models;

use App\Shared\Concerns\HasUlid;
use Database\Factories\PositionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Position extends Model
{
    /** @use HasFactory<PositionFactory> */
    use HasFactory;

    use HasUlid, LogsActivity, SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('hr')
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Canonical PT INALUM 7-level position hierarchy boundaries:
     * - Levels 1..3: Executive & Division Leadership (Direksi, Komisaris, Kepala Grup, Kepala Divisi)
     * - Level 4: Department Leadership (Kepala Departemen)
     * - Level 5: Section Leadership (Kepala Seksi)
     * - Levels 6..7: Functional & Operational Staff (Staff, Operator, Administrasi)
     */
    public const LEVEL_EXECUTIVE_MAX = 3;

    public const LEVEL_DEPARTMENT_HEAD = 4;

    public const LEVEL_SECTION_HEAD = 5;

    public const LEVEL_LEADERSHIP_MAX = 5;

    protected $fillable = [
        'name',
        'hierarchy_level',
        'description',
        'is_active',
    ];

    protected $casts = [
        'hierarchy_level' => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Keep denormalized employees.position_title & employees.hierarchy_level strictly synchronized
        // whenever a Position is renamed or re-ranked in Filament.
        static::updated(function (Position $position): void {
            if ($position->wasChanged(['name', 'hierarchy_level'])) {
                $position->employees()->withTrashed()->update([
                    'position_title' => $position->name,
                    'hierarchy_level' => $position->hierarchy_level,
                ]);
            }
        });
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }
}
