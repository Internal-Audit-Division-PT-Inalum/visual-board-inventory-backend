<?php

namespace App\Filament\Resources\Items\Pages;

use App\Domains\Inventory\Models\Item;
use App\Filament\Resources\Items\ItemResource;
use App\Services\Inventory\InventoryService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class CreateItem extends CreateRecord
{
    protected static string $resource = ItemResource::class;

    /**
     * Atomically creates the Item together with its opening InventoryLedger row
     * inside a single database transaction when initial current_stock > 0.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $userId = auth()->id();
        abort_if($userId === null, 403, 'Sesi autentikasi tidak valid.');

        $item = app(InventoryService::class)->createItemWithOpeningStock($data, (string) $userId);

        if ((int) $item->current_stock > 0) {
            Log::info('Inventory: initial stock ledger recorded', [
                'item_id' => $item->id,
                'item_name' => $item->name,
                'quantity' => $item->current_stock,
                'user_id' => $userId,
            ]);
        }

        return $item;
    }
}
