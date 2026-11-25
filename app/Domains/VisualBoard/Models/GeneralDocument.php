<?php

namespace App\Domains\VisualBoard\Models;

use App\Shared\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class GeneralDocument extends Model implements HasMedia
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    use HasUlid, InteractsWithMedia, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('portal')
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected $fillable = [
        'domain',
        'title',
        'description',
        'category',
        'implementation_month',
        'implementation_year',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Scope: dokumen milik Tab GENERAL (Visual Board 5R — Basic Rule, Flow Process, Kaizen Report)
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisualBoard(Builder $query): Builder
    {
        return $query->where('domain', 'visual_board');
    }

    /**
     * Scope: dokumen milik Tab ORGANISASI (Bagan Struktur, Map Area 5R)
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOrganization(Builder $query): Builder
    {
        return $query->where('domain', 'organization');
    }

    /**
     * Scope: dokumen milik Tab ASESMEN
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAssessment(Builder $query): Builder
    {
        return $query->where('domain', 'assessment');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('document')
            ->singleFile()
            ->useDisk('public')
            ->acceptsMimeTypes([
                'application/pdf',
                'image/jpeg',
                'image/png',
                'image/webp',
            ]);
    }
}
