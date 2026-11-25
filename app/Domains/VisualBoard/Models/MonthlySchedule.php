<?php

namespace App\Domains\VisualBoard\Models;

use App\Domains\Core\Models\User;
use App\Domains\HR\Models\Employee;
use App\Shared\Concerns\HasUlid;
use Database\Factories\MonthlyScheduleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property string $id
 * @property string $zone_id
 * @property Carbon $period_month
 * @property string $status
 * @property array<string, mixed>|null $approval_data
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Zone|null $zone
 * @property-read User|null $creator
 * @property-read Collection<int, ScheduleRecord> $scheduleRecords
 * @property-read Collection<int, SchedulePic> $schedulePics
 */
class MonthlySchedule extends Model
{
    /** @use HasFactory<MonthlyScheduleFactory> */
    use HasFactory;

    use HasUlid, LogsActivity, SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('visual_board')
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected $fillable = [
        'zone_id',
        'period_month',
        'status',
        'approval_data',
        'created_by',
    ];

    protected $casts = [
        'period_month' => 'date',
        'approval_data' => 'array',
    ];

    protected static function booted(): void
    {
        // Always normalize period_month to the 1st of the month (YYYY-MM-01) so Kiosk,
        // QR Scan, and composite uniqueness queries stay 100% consistent.
        static::saving(function (MonthlySchedule $schedule): void {
            $period = $schedule->getAttribute('period_month');
            if ($period !== null && $period !== '') {
                $schedule->period_month = Carbon::parse($period)->startOfMonth();
            }
        });
    }

    /**
     * Schedules awaiting approval (draft schedules, plus in_progress schedules signed by
     * Manager and still awaiting final VP sign-off for VP/Super Admin actors).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePendingApproval(Builder $query, ?User $user = null): Builder
    {
        $canSignVp = $user !== null && $user->hasAnyRole(['super_admin', 'vp']);

        return $query->where(function (Builder $sub) use ($canSignVp): void {
            $sub->where('status', 'draft');

            if ($canSignVp) {
                $sub->orWhere(function (Builder $vpQuery): void {
                    $vpQuery->where('status', 'in_progress')
                        ->whereNotNull('approval_data->manager_signed')
                        ->whereNull('approval_data->vp_signed');
                });
            }
        });
    }

    /**
     * Role-based visibility for approval queues:
     * - super_admin & managerial_staff: cross-zone visibility (all zones)
     * - staff_penyelia & others: scoped to zones where they are PIC or creator/schedulePic
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleForApprovalQueue(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole(['super_admin', 'managerial_staff'])) {
            return $query;
        }

        $employeeId = Employee::where('user_id', $user->id)->value('id');

        return $query->where(function (Builder $sub) use ($user, $employeeId): void {
            $sub->where('created_by', $user->id)
                ->orWhereHas('schedulePics', function (Builder $picQuery) use ($user): void {
                    $picQuery->where('pic_id', $user->id);
                });

            if (is_string($employeeId) && $employeeId !== '') {
                $sub->orWhereHas('zone', function (Builder $zoneQuery) use ($employeeId): void {
                    $zoneQuery->where('pic_utama_id', $employeeId)
                        ->orWhere('pic_pengganti_id', $employeeId);
                });
            }
        });
    }

    /**
     * @return BelongsTo<Zone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<ScheduleRecord, $this>
     */
    public function scheduleRecords(): HasMany
    {
        return $this->hasMany(ScheduleRecord::class);
    }

    /**
     * @return HasMany<SchedulePic, $this>
     */
    public function schedulePics(): HasMany
    {
        return $this->hasMany(SchedulePic::class);
    }
}
