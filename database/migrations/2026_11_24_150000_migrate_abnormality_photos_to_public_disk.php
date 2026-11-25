<?php

declare(strict_types=1);

use App\Domains\VisualBoard\Models\Abnormality;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

return new class extends Migration
{
    public function up(): void
    {
        $legacyPhotos = Media::query()
            ->where('model_type', Abnormality::class)
            ->whereIn('collection_name', ['evidence_photos', 'resolution_photos'])
            ->where(function ($query): void {
                $query->where('disk', '!=', 'public')
                    ->orWhere('conversions_disk', '!=', 'public');
            })
            ->get();

        $publicDisk = Storage::disk('public');

        foreach ($legacyPhotos as $media) {
            $sourceDiskName = (string) ($media->disk ?: 'local');
            $sourceDisk = Storage::disk($sourceDiskName);
            $folder = (string) $media->id;

            if ($sourceDiskName !== 'public' && $sourceDisk->exists($folder)) {
                $sourceDir = $sourceDisk->path($folder);
                $targetDir = $publicDisk->path($folder);

                File::ensureDirectoryExists($targetDir);
                File::copyDirectory($sourceDir, $targetDir);
                File::deleteDirectory($sourceDir);
            }

            $media->disk = 'public';
            $media->conversions_disk = 'public';
            $media->save();
        }
    }

    public function down(): void
    {
        // Non-destructive data migration: keep public-disk photos intact on rollback.
    }
};
