<?php

namespace App\Services\Inventory;

use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\Location;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrCodeService
{
    /**
     * Generate pure SVG string for a given payload.
     */
    public function generateSvg(string $content, int $size = 200, int $margin = 1): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle($size, $margin),
            new SvgImageBackEnd
        );

        $writer = new Writer($renderer);

        return $writer->writeString($content);
    }

    /**
     * Resolve the configured Inventory PWA base URL for QR deep links.
     */
    public function getInventoryFrontendUrl(): string
    {
        /** @var string $configured */
        $configured = (string) config('app.inventory_frontend_url', 'https://inventory.inalum.id');
        $trimmed = trim($configured);

        return rtrim($trimmed !== '' ? $trimmed : 'https://inventory.inalum.id', '/');
    }

    /**
     * Build the deep-link URL encoded inside a cabinet/location QR code.
     * Format: {inventory_frontend_url}/?src=qr&location_id={location->id}
     */
    public function buildLocationQrUrl(Location $location): string
    {
        return $this->getInventoryFrontendUrl() . '/?src=qr&location_id=' . urlencode($location->id);
    }

    /**
     * Build the deep-link URL encoded inside an inventory item QR code.
     * Format: {inventory_frontend_url}/?src=qr&item={item->sku}
     */
    public function buildItemQrUrl(Item $item): string
    {
        return $this->getInventoryFrontendUrl() . '/?src=qr&item=' . urlencode($item->sku);
    }

    /**
     * Generate QR Code SVG for a storage Cabinet / Location.
     */
    public function generateLocationQrSvg(Location $location, int $size = 200): string
    {
        return $this->generateSvg($this->buildLocationQrUrl($location), $size, 1);
    }

    /**
     * Generate QR Code SVG for an inventory Item.
     */
    public function generateItemQrSvg(Item $item, int $size = 200): string
    {
        return $this->generateSvg($this->buildItemQrUrl($item), $size, 1);
    }

    /**
     * Get Base64 Data URI of PT INALUM official logo for embedding in stickers/placards.
     */
    public function getInalumLogoBase64(): ?string
    {
        $path = public_path('images/inalum-logo.png');

        if (! file_exists($path)) {
            return null;
        }

        $data = file_get_contents($path);
        if ($data === false) {
            return null;
        }

        return 'data:image/png;base64,' . base64_encode($data);
    }
}
