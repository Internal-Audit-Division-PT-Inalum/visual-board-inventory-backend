<?php

namespace App\Observers;

use App\Domains\Inventory\Models\Location;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LocationObserver
{
    private function clearKioskCache(): void
    {
        DB::afterCommit(static function (): void {
            Cache::forget('inventory:kiosk:locations');
        });
    }

    public function deleting(Location $location): void
    {
        $hasItems = $location->isForceDeleting()
            ? $location->items()->withTrashed()->exists()
            : $location->items()->exists();

        if ($hasItems) {
            throw new DomainException(
                'Lokasi tidak dapat dihapus karena masih memiliki barang terdaftar. Pindahkan atau hapus barang terlebih dahulu.'
            );
        }
    }

    public function saved(Location $location): void
    {
        $this->clearKioskCache();
    }

    public function deleted(Location $location): void
    {
        $this->clearKioskCache();
    }

    public function restored(Location $location): void
    {
        $this->clearKioskCache();
    }

    public function forceDeleted(Location $location): void
    {
        $this->clearKioskCache();
    }
}
