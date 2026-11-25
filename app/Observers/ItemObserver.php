<?php

namespace App\Observers;

use App\Domains\Inventory\Models\AssetLoan;
use App\Domains\Inventory\Models\Item;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ItemObserver
{
    private function clearKioskCache(): void
    {
        DB::afterCommit(static function (): void {
            Cache::forget('inventory:kiosk:locations');
        });
    }

    public function saved(Item $item): void
    {
        $this->clearKioskCache();
    }

    public function deleted(Item $item): void
    {
        $this->clearKioskCache();
    }

    public function restored(Item $item): void
    {
        $this->clearKioskCache();
    }

    public function forceDeleting(Item $item): void
    {
        if ($item->ledgers()->exists() || AssetLoan::where('item_id', $item->id)->exists()) {
            throw new DomainException(
                'Barang tidak dapat dihapus permanen karena memiliki riwayat buku besar atau peminjaman aset.'
            );
        }
    }

    public function forceDeleted(Item $item): void
    {
        $this->clearKioskCache();
    }
}
