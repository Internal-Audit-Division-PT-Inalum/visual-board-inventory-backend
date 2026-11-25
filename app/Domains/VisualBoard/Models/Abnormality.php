<?php

namespace App\Domains\VisualBoard\Models;

use App\Domains\Core\Models\User;
use App\Domains\HR\Models\Employee;
use App\Shared\Concerns\HasUlid;
use Database\Factories\AbnormalityFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @property string $id
 * @property string $zone_id
 * @property string|null $monthly_schedule_id
 * @property string|null $inspection_criteria_id
 * @property string $problem_description
 * @property string|null $countermeasure_actual
 * @property string|null $pic_id
 * @property string|null $reported_by_id
 * @property string $status
 * @property int $progress_percentage
 * @property string|null $verified_by_staff_id
 * @property string|null $verified_by_ms_id
 * @property-read Zone|null $zone
 * @property-read MonthlySchedule|null $monthlySchedule
 * @property-read InspectionCriteria|null $criteria
 * @property-read User|null $pic
 * @property-read User|null $reportedBy
 * @property-read User|null $verifiedByStaff
 * @property-read User|null $verifiedByMs
 */
class Abnormality extends Model implements HasMedia
{
    /** @use HasFactory<AbnormalityFactory> */
    use HasFactory;

    use HasUlid, InteractsWithMedia, LogsActivity, SoftDeletes;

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
        'monthly_schedule_id',
        'inspection_criteria_id',
        'date_found',
        'finder_name',
        'group_name',
        'problem_description',
        'countermeasure_plan',
        'countermeasure_actual',
        'planned_date',
        'actual_date',
        'target_date',
        'actual_resolution_date',
        'pic_id',
        'reported_by_id',
        'status',
        'progress_percentage',
        'is_kaizen',
        'signed_by_staff',
        'signed_by_ms',
        'verified_by_staff_id',
        'verified_at_staff',
        'verified_by_ms_id',
        'verified_at_ms',
    ];

    protected $casts = [
        'date_found' => 'date',
        'planned_date' => 'date',
        'actual_date' => 'date',
        'target_date' => 'date',
        'actual_resolution_date' => 'date',
        'progress_percentage' => 'integer',
        'is_kaizen' => 'boolean',
        'verified_at_staff' => 'datetime',
        'verified_at_ms' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Keep legacy (target_date / actual_resolution_date) and canonical (planned_date / actual_date)
        // date columns synchronized so Admin Tables and Kiosk APIs always display identical dates.
        static::saving(function (Abnormality $abnormality): void {
            if ($abnormality->isDirty('planned_date') && ! $abnormality->isDirty('target_date')) {
                $abnormality->target_date = $abnormality->planned_date;
            } elseif ($abnormality->isDirty('target_date') && ! $abnormality->isDirty('planned_date')) {
                $abnormality->planned_date = $abnormality->target_date;
            } elseif ($abnormality->planned_date !== null && $abnormality->target_date === null) {
                $abnormality->target_date = $abnormality->planned_date;
            } elseif ($abnormality->target_date !== null && $abnormality->planned_date === null) {
                $abnormality->planned_date = $abnormality->target_date;
            }

            if ($abnormality->isDirty('actual_date') && ! $abnormality->isDirty('actual_resolution_date')) {
                $abnormality->actual_resolution_date = $abnormality->actual_date;
            } elseif ($abnormality->isDirty('actual_resolution_date') && ! $abnormality->isDirty('actual_date')) {
                $abnormality->actual_date = $abnormality->actual_resolution_date;
            } elseif ($abnormality->actual_date !== null && $abnormality->actual_resolution_date === null) {
                $abnormality->actual_resolution_date = $abnormality->actual_date;
            } elseif ($abnormality->actual_resolution_date !== null && $abnormality->actual_date === null) {
                $abnormality->actual_date = $abnormality->actual_resolution_date;
            }
        });
    }

    /**
     * Abnormalities still missing Staff Penyelia or Managerial Staff verification.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePendingVerification(Builder $query): Builder
    {
        return $query->where(function (Builder $sub): void {
            $sub->whereNull('verified_by_staff_id')
                ->orWhereNull('verified_by_ms_id');
        });
    }

    /**
     * Role-based visibility for abnormality verification queues:
     * - super_admin & managerial_staff: cross-zone visibility (all zones)
     * - staff_penyelia & others: scoped to zones where they are PIC or assigned/reported
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleForVerificationQueue(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole(['super_admin', 'managerial_staff'])) {
            return $query;
        }

        $employeeId = Employee::where('user_id', $user->id)->value('id');

        return $query->where(function (Builder $sub) use ($user, $employeeId): void {
            $sub->where('pic_id', $user->id)
                ->orWhere('reported_by_id', $user->id);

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
     * @return BelongsTo<MonthlySchedule, $this>
     */
    public function monthlySchedule(): BelongsTo
    {
        return $this->belongsTo(MonthlySchedule::class);
    }

    /**
     * @return BelongsTo<InspectionCriteria, $this>
     */
    public function criteria(): BelongsTo
    {
        return $this->belongsTo(InspectionCriteria::class, 'inspection_criteria_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifiedByStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_staff_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifiedByMs(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_ms_id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('kaizen_reports')
            ->singleFile() // Hanya 1 file per abnormality
            ->acceptsMimeTypes([
                'application/pdf',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);

        $this->addMediaCollection('evidence_photos')
            ->useDisk('public')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);

        $this->addMediaCollection('resolution_photos')
            ->useDisk('public')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->performOnCollections('evidence_photos', 'resolution_photos')
            ->nonQueued()
            ->width(400)
            ->height(400)
            ->format('webp');
    }

    /**
     * Serialize uploaded photos for a given collection into pure primitive DTO arrays
     * with environment-portable root-relative URLs (safe across localhost, LAN IP, HTTPS,
     * and Laravel 13 secure cache serialization).
     *
     * @return array<int, array{id: int, url: string, thumb_url: string, name: string}>
     */
    public function serializePhotosForCollection(string $collectionName): array
    {
        return $this->getMedia($collectionName)
            ->map(static function (Media $media): array {
                $useTempUrl = $media->disk === 'local';
                $rawFullUrl = $useTempUrl
                    ? $media->getTemporaryUrl(now()->addMinutes(10))
                    : $media->getUrl();
                $fullUrl = self::normalizeMediaUrl($rawFullUrl, $media->disk);

                $hasThumb = $media->hasGeneratedConversion('thumb');
                $rawThumbUrl = $useTempUrl
                    ? $media->getTemporaryUrl(now()->addMinutes(10), $hasThumb ? 'thumb' : '')
                    : ($hasThumb ? $media->getUrl('thumb') : $media->getUrl());
                $thumbUrl = self::normalizeMediaUrl($rawThumbUrl, $media->disk);

                return [
                    'id' => (int) $media->id,
                    'url' => $fullUrl,
                    'thumb_url' => $thumbUrl,
                    'name' => (string) ($media->file_name !== '' ? $media->file_name : $media->name),
                ];
            })
            ->values()
            ->all();
    }

    private static function normalizeMediaUrl(string $url, string $disk): string
    {
        if ($url === '') {
            return '';
        }

        if (in_array($disk, ['public', 'local'], true)) {
            $path = parse_url($url, PHP_URL_PATH);
            $query = parse_url($url, PHP_URL_QUERY);
            if (is_string($path) && $path !== '') {
                return is_string($query) && $query !== '' ? "{$path}?{$query}" : $path;
            }
        }

        return $url;
    }
}
