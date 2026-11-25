<?php

namespace App\Domains\Inventory\Models;

use App\Domains\VisualBoard\Models\Workstation;
use App\Shared\Concerns\HasUlid;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @property string $id
 * @property string|null $location_id
 * @property string|null $rack_code
 * @property string $name
 * @property string $sku
 * @property string $type
 * @property string $unit
 * @property int $current_stock
 * @property int $minimum_stock
 * @property string|null $description
 * @property bool $is_active
 * @property-read Location|null $location
 */
class Item extends Model implements HasMedia
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory;

    use HasUlid, InteractsWithMedia, LogsActivity, SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('inventory')
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected $fillable = [
        'location_id',
        'rack_code',
        'name',
        'sku',
        'type',
        'unit',
        'current_stock',
        'minimum_stock',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'current_stock' => 'integer',
        'minimum_stock' => 'integer',
    ];

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withTrashed();
    }

    /**
     * @return HasMany<InventoryLedger, $this>
     */
    public function ledgers(): HasMany
    {
        return $this->hasMany(InventoryLedger::class);
    }

    /**
     * @return BelongsToMany<Workstation, $this>
     */
    public function workstations(): BelongsToMany
    {
        return $this->belongsToMany(Workstation::class, 'workstation_items')
            ->withPivot('standard_quantity', 'actual_quantity')
            ->withTimestamps();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('item_images')
            ->singleFile()
            ->useDisk('public');
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->nonQueued()
            ->width(400)
            ->height(400)
            ->format('webp');
    }
}
