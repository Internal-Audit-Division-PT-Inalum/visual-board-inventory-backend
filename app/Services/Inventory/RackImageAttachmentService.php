<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Domains\Inventory\Models\Item;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Attaches standardized physical rack images to matching inventory items via Spatie Media Library.
 *
 * Non-destructive by default: items that already hold an image in the `item_images` collection
 * are left untouched. Touches `updated_at` on newly attached items so Mobile PWA delta sync
 * (`updated_since`) propagates the updated `image_url` / `image_thumb_url` automatically.
 */
class RackImageAttachmentService
{
    /** @var array<int, string> */
    private const ALLOWED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    /**
     * @return array{
     *     racks_matched: int,
     *     items_matched: int,
     *     attached: int,
     *     skipped_existing: int,
     *     by_rack: array<string, array{attached: int, skipped: int}>
     * }
     */
    public function attachFromDirectory(string $directory, bool $overwriteExisting = false): array
    {
        if (! is_dir($directory)) {
            throw new InvalidArgumentException("Direktori gambar rak tidak ditemukan: {$directory}");
        }

        $rackImageMap = $this->discoverRackImages($directory);

        $summary = [
            'racks_matched' => 0,
            'items_matched' => 0,
            'attached' => 0,
            'skipped_existing' => 0,
            'by_rack' => [],
        ];

        if ($rackImageMap === []) {
            return $summary;
        }

        $items = Item::query()
            ->where('is_active', true)
            ->whereNotNull('rack_code')
            ->where('rack_code', '!=', '')
            ->with('media')
            ->orderBy('rack_code')
            ->orderBy('name')
            ->get();

        foreach ($items as $item) {
            $normalizedRack = strtoupper(trim((string) $item->rack_code));
            if (! isset($rackImageMap[$normalizedRack])) {
                continue;
            }

            if (! isset($summary['by_rack'][$normalizedRack])) {
                $summary['by_rack'][$normalizedRack] = ['attached' => 0, 'skipped' => 0];
            }

            $summary['items_matched']++;

            if (! $overwriteExisting && $item->hasMedia('item_images')) {
                $summary['skipped_existing']++;
                $summary['by_rack'][$normalizedRack]['skipped']++;

                continue;
            }

            $sourcePath = $rackImageMap[$normalizedRack];
            $extension = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
            $safeFilename = 'rak-' . Str::slug($normalizedRack) . '-' . Str::slug($item->sku) . '.' . $extension;

            $item->addMedia($sourcePath)
                ->preservingOriginal()
                ->usingFileName($safeFilename)
                ->toMediaCollection('item_images');

            // Bump updated_at so Mobile PWA delta sync automatically fetches the new media URLs.
            $item->touch();

            $summary['attached']++;
            $summary['by_rack'][$normalizedRack]['attached']++;
        }

        $summary['racks_matched'] = count($summary['by_rack']);

        if ($summary['attached'] > 0) {
            Cache::forget('inventory:kiosk:locations');
        }

        return $summary;
    }

    /**
     * Maps normalized uppercase rack code (filename stem) => absolute source file path.
     *
     * @return array<string, string>
     */
    private function discoverRackImages(string $directory): array
    {
        $map = [];

        foreach (File::files($directory) as $file) {
            $ext = strtolower($file->getExtension());
            if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                continue;
            }

            $rackCode = strtoupper(trim($file->getFilenameWithoutExtension()));
            if ($rackCode === '') {
                continue;
            }

            $map[$rackCode] = $file->getPathname();
        }

        ksort($map);

        return $map;
    }
}
