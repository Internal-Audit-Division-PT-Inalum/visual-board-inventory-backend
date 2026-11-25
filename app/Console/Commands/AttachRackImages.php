<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Inventory\RackImageAttachmentService;
use Illuminate\Console\Command;

class AttachRackImages extends Command
{
    protected $signature = 'inventory:attach-rack-images
                            {--dir= : Direktori berisi gambar rak (nama file = kode rak, mis. B2-I.png)}
                            {--overwrite : Timpa gambar barang yang sudah ada}';

    protected $description = 'Menempelkan foto standar rak secara otomatis ke setiap barang aktif pada rak terkait (skip jika sudah memiliki foto).';

    public function handle(RackImageAttachmentService $service): int
    {
        $rawDir = $this->option('dir');
        $directory = is_string($rawDir) && trim($rawDir) !== ''
            ? trim($rawDir)
            : storage_path('app/seed_assets/rack_images');

        $overwrite = (bool) $this->option('overwrite');

        $summary = $service->attachFromDirectory($directory, $overwrite);

        $this->info('Penempelan foto standar rak selesai.');
        $this->table(
            ['Metrik', 'Nilai'],
            [
                ['Direktori Sumber', $directory],
                ['Rak Cocok', (string) $summary['racks_matched']],
                ['Total Barang Cocok', (string) $summary['items_matched']],
                ['Foto Baru Ditempel', (string) $summary['attached']],
                ['Dilewati (Sudah Ada Foto)', (string) $summary['skipped_existing']],
            ]
        );

        if ($summary['by_rack'] !== []) {
            $rows = [];
            foreach ($summary['by_rack'] as $rack => $counts) {
                $rows[] = [$rack, (string) $counts['attached'], (string) $counts['skipped']];
            }
            $this->table(['Kode Rak', 'Ditempel', 'Dilewati'], $rows);
        }

        return self::SUCCESS;
    }
}
