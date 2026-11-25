<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\Location;
use App\Services\Inventory\RackImageAttachmentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

test('rack image attachment attaches images only to matching racks, skips existing photos, touches updated_at, and clears kiosk cache', function (): void {
    Storage::fake('public');

    $tempDir = storage_path('framework/testing/rack-images-' . uniqid());
    File::ensureDirectoryExists($tempDir);

    try {
        foreach (['B2-I', 'B2-A', 'B3-I', 'B3-A'] as $rackCode) {
            $fake = UploadedFile::fake()->image("{$rackCode}.png", 160, 120);
            File::copy($fake->getPathname(), "{$tempDir}/{$rackCode}.png");
        }

        $cabinetB = Location::factory()->create(['name' => 'Lemari B', 'code' => 'LEMARI-B']);
        $cabinetA = Location::factory()->create(['name' => 'Lemari A', 'code' => 'LEMARI-A']);

        Carbon::setTestNow(Carbon::parse('2026-11-20 08:00:00'));

        $b2iNew = Item::factory()->create([
            'location_id' => $cabinetB->id,
            'rack_code' => 'B2-I',
            'name' => 'Tipex',
            'is_active' => true,
        ]);

        $b2iExisting = Item::factory()->create([
            'location_id' => $cabinetB->id,
            'rack_code' => 'B2-I',
            'name' => 'Cutter',
            'is_active' => true,
        ]);
        $existingMedia = $b2iExisting->addMedia(UploadedFile::fake()->image('custom-cutter.png', 100, 100))
            ->toMediaCollection('item_images');

        $b3aItem = Item::factory()->create([
            'location_id' => $cabinetB->id,
            'rack_code' => 'B3-A',
            'name' => 'Tisu',
            'is_active' => true,
        ]);

        $untouchedRackA = Item::factory()->create([
            'location_id' => $cabinetA->id,
            'rack_code' => 'A1',
            'name' => 'Snack (A1)',
            'is_active' => true,
        ]);

        $originalTimestamp = $b2iNew->updated_at?->copy();

        Carbon::setTestNow(Carbon::parse('2026-11-23 13:45:00'));
        Cache::put('inventory:kiosk:locations', ['stale' => true], 300);

        $service = app(RackImageAttachmentService::class);
        $summary = $service->attachFromDirectory($tempDir);

        expect($summary['racks_matched'])->toBe(2)
            ->and($summary['items_matched'])->toBe(3)
            ->and($summary['attached'])->toBe(2)
            ->and($summary['skipped_existing'])->toBe(1)
            ->and(Cache::has('inventory:kiosk:locations'))->toBeFalse();

        // Newly attached items now have item_images + thumb conversion + bumped updated_at
        $b2iNew->refresh()->load('media');
        $b3aItem->refresh()->load('media');
        $b2iExisting->refresh()->load('media');
        $untouchedRackA->refresh()->load('media');

        expect($b2iNew->hasMedia('item_images'))->toBeTrue()
            ->and($b2iNew->getFirstMediaUrl('item_images', 'thumb'))->not->toBe('')
            ->and($b2iNew->updated_at?->gt($originalTimestamp))->toBeTrue()
            ->and($b3aItem->hasMedia('item_images'))->toBeTrue()
            ->and($b2iExisting->getFirstMedia('item_images')?->id)->toBe($existingMedia->id)
            ->and($untouchedRackA->hasMedia('item_images'))->toBeFalse();

        // Re-running must be strictly idempotent (0 newly attached, 3 skipped)
        $secondRun = $service->attachFromDirectory($tempDir);
        expect($secondRun['attached'])->toBe(0)
            ->and($secondRun['skipped_existing'])->toBe(3);
    } finally {
        Carbon::setTestNow();
        File::deleteDirectory($tempDir);
    }
});

test('rack image attachment throws exception when directory does not exist', function (): void {
    $service = app(RackImageAttachmentService::class);

    expect(fn () => $service->attachFromDirectory(storage_path('framework/testing/non-existent-rack-dir')))
        ->toThrow(InvalidArgumentException::class);
});
