<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\Inventory\ActualInventorySyncService;
use Illuminate\Database\Seeder;

/**
 * Production-safe, idempotent seeder for actual physical cabinet/rack locations and inventory items
 * of Divisi Internal Audit (IIA) PT INALUM (`LEMARI A` & `LEMARI B`).
 *
 * Replaces legacy/dummy inventory records while keeping HR, RBAC, and Visual Board 5R tables untouched.
 */
class IiaActualInventorySeeder extends Seeder
{
    public function __construct(
        private readonly ActualInventorySyncService $syncService,
    ) {}

    public function run(): void
    {
        $summary = $this->syncService->sync();

        if ($this->command !== null) {
            $this->command->info('IiaActualInventorySeeder berhasil menyinkronkan data aktual Divisi IIA PT INALUM.');
            $this->command->table(
                ['Metrik Sinkronisasi', 'Jumlah'],
                [
                    ['Master Lokasi Rak Aktual', $summary['locations_synced']],
                    ['Master Barang Aktual IIA', $summary['items_synced']],
                    ['Saldo Awal Ledger Tercatat', $summary['opening_ledgers_created']],
                    ['Barang Dummy Lama Dihapus', $summary['legacy_items_removed']],
                    ['Lokasi Dummy Lama Dihapus', $summary['legacy_locations_removed']],
                ]
            );
        }
    }
}
