<?php

namespace App\Domains\VisualBoard\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class FiveREvaluation extends Model implements HasMedia
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    use HasUuids, InteractsWithMedia, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('visual_board')
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected $fillable = [
        'month',
        'year',
        'type',
        'total_score',
        'evaluation_file',
    ];

    protected $casts = [
        'month' => 'integer',
        'year' => 'integer',
        'total_score' => 'decimal:2',
    ];
}
