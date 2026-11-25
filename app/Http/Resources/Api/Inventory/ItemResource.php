<?php

namespace App\Http\Resources\Api\Inventory;

use App\Domains\Inventory\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Item
 */
class ItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'rack_code' => $this->rack_code,
            'type' => $this->type,
            'unit' => $this->unit,
            'current_stock' => $this->current_stock,
            'minimum_stock' => $this->minimum_stock,
            'is_low_stock' => $this->current_stock <= $this->minimum_stock,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'image_url' => $this->getFirstMediaUrl('item_images') ?: null,
            'image_thumb_url' => $this->getFirstMediaUrl('item_images', 'thumb') ?: null,
            'location' => new LocationResource($this->whenLoaded('location')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
