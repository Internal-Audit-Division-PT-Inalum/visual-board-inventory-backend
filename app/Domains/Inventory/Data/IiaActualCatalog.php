<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Data;

/**
 * Canonical master catalog of physical cabinet locations (QR anchors) and multi-rack inventory items
 * for Divisi Internal Audit (IIA) PT INALUM.
 *
 * Architecture:
 * - Each `Location` represents a physical cabinet (`LEMARI-A`, `LEMARI-B`) anchored by a single door QR sticker.
 * - Each `Item` belongs to a cabinet (`location_code`) and records its exact shelf/rack position (`rack_code`).
 *
 * Source of truth: Latest standardized 5R visual cabinet checklists — LEMARI A (A1..A4) & LEMARI B (B1-I..B4).
 *
 * @phpstan-type LocationSpec array{
 *     code: string,
 *     name: string,
 *     description: string,
 * }
 * @phpstan-type ItemSpec array{
 *     sku: string,
 *     name: string,
 *     type: 'consumable'|'asset',
 *     unit: string,
 *     location_code: string,
 *     rack_code: string,
 *     current_stock: int,
 *     minimum_stock: int,
 *     description: string,
 * }
 */
final class IiaActualCatalog
{
    /**
     * Canonical cabinet locations (2 physical cabinets = 2 door QR codes).
     *
     * @return list<LocationSpec>
     */
    public static function locations(): array
    {
        return [
            [
                'code' => 'LEMARI-A',
                'name' => 'Lemari A',
                'description' => 'Lemari A Divisi Internal Audit PT INALUM — mencakup 6 rak: A1, A2-I, A2-A, A3-I, A3-A, dan A4 (Pantry & APD).',
            ],
            [
                'code' => 'LEMARI-B',
                'name' => 'Lemari B',
                'description' => 'Lemari B Divisi Internal Audit PT INALUM — mencakup 7 rak: B1-I, B1-A, B2-I, B2-A, B3-I, B3-A, dan B4 (Plakat, Elektronik, ATK & APD).',
            ],
        ];
    }

    /**
     * Canonical 57 actual IIA inventory items across LEMARI A (11 items, 6 racks) & LEMARI B (46 items, 7 racks).
     *
     * Stock rules:
     * - Fixed quantity items (Lemari A `Jumlah`, Lemari B `*Jumlah`, and APD sets):
     *   initial `current_stock` matches listed quantity; `minimum_stock` = 0 for single-unit items, 1 for multi-unit items.
     * - `Stock dinamis` items (`Snack` in `A1` & `A2-A`): `current_stock = 1`, `minimum_stock = 0` (`Lot`).
     * - `Min Stock` items on Lemari B (unstarred quantities in `B2-I`, `B2-A`, `B3-I`, and consumables in `B3-A`):
     *   initial `current_stock` strictly equals `minimum_stock` (listed Min Stock, zero buffer).
     *
     * @return list<ItemSpec>
     */
    public static function items(): array
    {
        return [
            // =========================================================================
            // LEMARI A — Rak A1 (1 Item)
            // =========================================================================
            [
                'sku' => 'LMA-SNK-A1',
                'name' => 'Snack (A1)',
                'type' => 'consumable',
                'unit' => 'Lot',
                'location_code' => 'LEMARI-A',
                'rack_code' => 'A1',
                'current_stock' => 1,
                'minimum_stock' => 0,
                'description' => 'Lemari A Rak A1 - Snack (Stock dinamis sesuai ketersediaan).',
            ],

            // =========================================================================
            // LEMARI A — Rak A2-I (1 Item)
            // =========================================================================
            [
                'sku' => 'LMA-TPL-A2I',
                'name' => 'Toples (A2-I)',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-A',
                'rack_code' => 'A2-I',
                'current_stock' => 7,
                'minimum_stock' => 1,
                'description' => 'Lemari A Rak A2-I - Toples penyimpanan pantry (Jumlah: 7 pcs).',
            ],

            // =========================================================================
            // LEMARI A — Rak A2-A (1 Item)
            // =========================================================================
            [
                'sku' => 'LMA-SNK-A2A',
                'name' => 'Snack (A2-A)',
                'type' => 'consumable',
                'unit' => 'Lot',
                'location_code' => 'LEMARI-A',
                'rack_code' => 'A2-A',
                'current_stock' => 1,
                'minimum_stock' => 0,
                'description' => 'Lemari A Rak A2-A - Snack (Stock dinamis sesuai ketersediaan).',
            ],

            // =========================================================================
            // LEMARI A — Rak A3-I (3 Items)
            // =========================================================================
            [
                'sku' => 'LMA-TPL-A3I',
                'name' => 'Toples (A3-I)',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-A',
                'rack_code' => 'A3-I',
                'current_stock' => 3,
                'minimum_stock' => 1,
                'description' => 'Lemari A Rak A3-I (No. 1) - Toples penyimpanan pantry (Jumlah: 3 pcs).',
            ],
            [
                'sku' => 'LMA-SDG-01',
                'name' => 'Sendok Garpu',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-A',
                'rack_code' => 'A3-I',
                'current_stock' => 5,
                'minimum_stock' => 1,
                'description' => 'Lemari A Rak A3-I (No. 2) - Sendok garpu peralatan makan pantry (Jumlah: 5 pcs).',
            ],
            [
                'sku' => 'LMA-SDB-01',
                'name' => 'Sendok Biasa',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-A',
                'rack_code' => 'A3-I',
                'current_stock' => 5,
                'minimum_stock' => 1,
                'description' => 'Lemari A Rak A3-I (No. 3) - Sendok biasa peralatan makan pantry (Jumlah: 5 pcs).',
            ],

            // =========================================================================
            // LEMARI A — Rak A3-A (4 Items)
            // =========================================================================
            [
                'sku' => 'LMA-MKM-01',
                'name' => 'Mangkok Merah/Hitam',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-A',
                'rack_code' => 'A3-A',
                'current_stock' => 2,
                'minimum_stock' => 1,
                'description' => 'Lemari A Rak A3-A (No. 4) - Mangkok merah/hitam peralatan makan pantry (Jumlah: 2 pcs).',
            ],
            [
                'sku' => 'LMA-MBB-01',
                'name' => 'Mangkok Biru Besar',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-A',
                'rack_code' => 'A3-A',
                'current_stock' => 5,
                'minimum_stock' => 1,
                'description' => 'Lemari A Rak A3-A (No. 5) - Mangkok biru besar peralatan makan pantry (Jumlah: 5 pcs).',
            ],
            [
                'sku' => 'LMA-MBK-01',
                'name' => 'Mangkok Biru Kecil',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-A',
                'rack_code' => 'A3-A',
                'current_stock' => 3,
                'minimum_stock' => 1,
                'description' => 'Lemari A Rak A3-A (No. 6) - Mangkok biru kecil peralatan makan pantry (Jumlah: 3 pcs).',
            ],
            [
                'sku' => 'LMA-PRG-01',
                'name' => 'Piring',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-A',
                'rack_code' => 'A3-A',
                'current_stock' => 5,
                'minimum_stock' => 1,
                'description' => 'Lemari A Rak A3-A (No. 7) - Piring peralatan makan pantry (Jumlah: 5 pcs).',
            ],

            // =========================================================================
            // LEMARI A — Rak A4 (1 Item)
            // =========================================================================
            [
                'sku' => 'LMA-APD-A4',
                'name' => 'APD Helm & Sepatu (A4)',
                'type' => 'asset',
                'unit' => 'Set',
                'location_code' => 'LEMARI-A',
                'rack_code' => 'A4',
                'current_stock' => 4,
                'minimum_stock' => 1,
                'description' => 'Lemari A Rak A4 - APD Helm & Sepatu (4 set): Maria, Amri, Thaofan, Yola.',
            ],

            // =========================================================================
            // LEMARI B — Rak B1-I (1 Item — *Jumlah)
            // =========================================================================
            [
                'sku' => 'LMB-PLK-01',
                'name' => 'Plakat (Pemenang 5R)',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B1-I',
                'current_stock' => 2,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B1-I - Plakat (pemenang 5R) (Jumlah tetap: *2 pcs).',
            ],

            // =========================================================================
            // LEMARI B — Rak B1-A (3 Items — *Jumlah)
            // =========================================================================
            [
                'sku' => 'LMB-HKP-01',
                'name' => 'Hiasan Kapal',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B1-A',
                'current_stock' => 1,
                'minimum_stock' => 0,
                'description' => 'Lemari B Rak B1-A (No. 1) - Hiasan kapal display (Jumlah tetap: *1 pcs).',
            ],
            [
                'sku' => 'LMB-WCM-01',
                'name' => 'Web Cam',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B1-A',
                'current_stock' => 1,
                'minimum_stock' => 0,
                'description' => 'Lemari B Rak B1-A (No. 2) - Web Cam konferensi (Jumlah tetap: *1 pcs).',
            ],
            [
                'sku' => 'LMB-LMN-01',
                'name' => 'Laminating',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B1-A',
                'current_stock' => 1,
                'minimum_stock' => 0,
                'description' => 'Lemari B Rak B1-A (No. 3) - Mesin laminating dokumen (Jumlah tetap: *1 pcs).',
            ],

            // =========================================================================
            // LEMARI B — Rak B2-I (16 Items — Min Stock: current_stock == minimum_stock)
            // =========================================================================
            [
                'sku' => 'LMB-TPX-01',
                'name' => 'Tipex',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 3,
                'minimum_stock' => 3,
                'description' => 'Lemari B Rak B2-I (No. 1) - Min Stock: 3 pcs.',
            ],
            [
                'sku' => 'LMB-CTR-01',
                'name' => 'Cutter',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 1,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B2-I (No. 2) - Min Stock: 1 pcs.',
            ],
            [
                'sku' => 'LMB-BLD-01',
                'name' => 'Spare Blades Cutter',
                'type' => 'consumable',
                'unit' => 'Pack',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 2,
                'minimum_stock' => 2,
                'description' => 'Lemari B Rak B2-I (No. 3) - Min Stock: 2 pack.',
            ],
            [
                'sku' => 'LMB-PHP-01',
                'name' => 'Penghapus Pensil',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 5,
                'minimum_stock' => 5,
                'description' => 'Lemari B Rak B2-I (No. 4) - Min Stock: 5 pcs.',
            ],
            [
                'sku' => 'LMB-PWG-01',
                'name' => 'Pewangi Ruangan',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 2,
                'minimum_stock' => 2,
                'description' => 'Lemari B Rak B2-I (No. 5) - Min Stock: 2 pcs.',
            ],
            [
                'sku' => 'LMB-TNT-PNK',
                'name' => 'Tinta Epson 664 Pink',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 1,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B2-I (No. 6) - Min Stock: 1 pcs.',
            ],
            [
                'sku' => 'LMB-TNT-KNG',
                'name' => 'Tinta Epson 664 Kuning',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 1,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B2-I (No. 7) - Min Stock: 1 pcs.',
            ],
            [
                'sku' => 'LMB-TNT-BRU',
                'name' => 'Tinta Epson 664 Biru',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 1,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B2-I (No. 8) - Min Stock: 1 pcs.',
            ],
            [
                'sku' => 'LMB-TNT-HTM',
                'name' => 'Tinta Epson 664 Hitam',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 1,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B2-I (No. 9) - Min Stock: 1 pcs.',
            ],
            [
                'sku' => 'LMB-GNT-01',
                'name' => 'Gunting',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 2,
                'minimum_stock' => 2,
                'description' => 'Lemari B Rak B2-I (No. 10) - Min Stock: 2 pcs.',
            ],
            [
                'sku' => 'LMB-KBT-01',
                'name' => 'Kabel Tie',
                'type' => 'consumable',
                'unit' => 'Pack',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 1,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B2-I (No. 11) - Min Stock: 1 pack.',
            ],
            [
                'sku' => 'LMB-STP-BSR',
                'name' => 'Staples Besar',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 2,
                'minimum_stock' => 2,
                'description' => 'Lemari B Rak B2-I (No. 12) - Min Stock: 2 pcs.',
            ],
            [
                'sku' => 'LMB-STP-KCL',
                'name' => 'Staples Kecil',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 2,
                'minimum_stock' => 2,
                'description' => 'Lemari B Rak B2-I (No. 13) - Min Stock: 2 pcs.',
            ],
            [
                'sku' => 'LMB-ISP-101M',
                'name' => 'Isi Staples 10 - 1 M',
                'type' => 'consumable',
                'unit' => 'Pack',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 5,
                'minimum_stock' => 5,
                'description' => 'Lemari B Rak B2-I (No. 14) - Min Stock: 5 pack.',
            ],
            [
                'sku' => 'LMB-ISP-31M',
                'name' => 'Isi Staples 3 - 1 M',
                'type' => 'consumable',
                'unit' => 'Pack',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 1,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B2-I (No. 15) - Min Stock: 1 pack.',
            ],
            [
                'sku' => 'LMB-ISP-1210',
                'name' => 'Isi Staples 1210',
                'type' => 'consumable',
                'unit' => 'Pack',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-I',
                'current_stock' => 1,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B2-I (No. 16) - Min Stock: 1 pack.',
            ],

            // =========================================================================
            // LEMARI B — Rak B2-A (12 Items — Min Stock: current_stock == minimum_stock)
            // =========================================================================
            [
                'sku' => 'LMB-PFN-01',
                'name' => 'Paper Fastener',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-A',
                'current_stock' => 5,
                'minimum_stock' => 5,
                'description' => 'Lemari B Rak B2-A (No. 1) - Min Stock: 5 pcs.',
            ],
            [
                'sku' => 'LMB-STB-01',
                'name' => 'Stabilo',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-A',
                'current_stock' => 5,
                'minimum_stock' => 5,
                'description' => 'Lemari B Rak B2-A (No. 2) - Min Stock: 5 pcs.',
            ],
            [
                'sku' => 'LMB-PVN-01',
                'name' => 'Lem Povinal',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-A',
                'current_stock' => 2,
                'minimum_stock' => 2,
                'description' => 'Lemari B Rak B2-A (No. 3) - Min Stock: 2 pcs.',
            ],
            [
                'sku' => 'LMB-PNS-01',
                'name' => 'Pensil',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-A',
                'current_stock' => 5,
                'minimum_stock' => 5,
                'description' => 'Lemari B Rak B2-A (No. 4) - Min Stock: 5 pcs.',
            ],
            [
                'sku' => 'LMB-BLN-HTM',
                'name' => 'Balliner Hitam',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-A',
                'current_stock' => 5,
                'minimum_stock' => 5,
                'description' => 'Lemari B Rak B2-A (No. 5) - Min Stock: 5 pcs.',
            ],
            [
                'sku' => 'LMB-BLN-BRU',
                'name' => 'Balliner Biru',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-A',
                'current_stock' => 5,
                'minimum_stock' => 5,
                'description' => 'Lemari B Rak B2-A (No. 6) - Min Stock: 5 pcs.',
            ],
            [
                'sku' => 'LMB-BLN-MRH',
                'name' => 'Balliner Merah',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-A',
                'current_stock' => 5,
                'minimum_stock' => 5,
                'description' => 'Lemari B Rak B2-A (No. 7) - Min Stock: 5 pcs.',
            ],
            [
                'sku' => 'LMB-AMP-LGO',
                'name' => 'Amplop Logo 110 x 230 mm',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-A',
                'current_stock' => 20,
                'minimum_stock' => 20,
                'description' => 'Lemari B Rak B2-A (No. 8) - Min Stock: 20 pcs.',
            ],
            [
                'sku' => 'LMB-AMP-NL1',
                'name' => 'Amplop Non Logo 110 x 230 mm',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-A',
                'current_stock' => 20,
                'minimum_stock' => 20,
                'description' => 'Lemari B Rak B2-A (No. 9) - Min Stock: 20 pcs.',
            ],
            [
                'sku' => 'LMB-AMP-NL2',
                'name' => 'Amplop Non Logo 115 x 16,3 mm',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-A',
                'current_stock' => 20,
                'minimum_stock' => 20,
                'description' => 'Lemari B Rak B2-A (No. 10) - Min Stock: 20 pcs.',
            ],
            [
                'sku' => 'LMB-PGR-30',
                'name' => 'Penggaris 30 cm',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-A',
                'current_stock' => 1,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B2-A (No. 11) - Min Stock: 1 pcs.',
            ],
            [
                'sku' => 'LMB-PGR-40',
                'name' => 'Penggaris 40 cm',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B2-A',
                'current_stock' => 3,
                'minimum_stock' => 3,
                'description' => 'Lemari B Rak B2-A (No. 12) - Min Stock: 3 pcs.',
            ],

            // =========================================================================
            // LEMARI B — Rak B3-I (5 Items — Min Stock: current_stock == minimum_stock)
            // =========================================================================
            [
                'sku' => 'LMB-LKB-KNG',
                'name' => 'Lakban Kuning',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B3-I',
                'current_stock' => 1,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B3-I (No. 1) - Min Stock: 1 pcs.',
            ],
            [
                'sku' => 'LMB-LKB-CKL',
                'name' => 'Lakban Cokelat',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B3-I',
                'current_stock' => 1,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B3-I (No. 2) - Min Stock: 1 pcs.',
            ],
            [
                'sku' => 'LMB-DBT-3M',
                'name' => 'Double Tip 3M',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B3-I',
                'current_stock' => 1,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B3-I (No. 3) - Double Tape / Double Tip 3M - Min Stock: 1 pcs.',
            ],
            [
                'sku' => 'LMB-ISL-5CM',
                'name' => 'Isolatif 5 cm',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B3-I',
                'current_stock' => 2,
                'minimum_stock' => 2,
                'description' => 'Lemari B Rak B3-I (No. 4) - Min Stock: 2 pcs.',
            ],
            [
                'sku' => 'LMB-ISL-2CM',
                'name' => 'Isolatif 2 cm',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B3-I',
                'current_stock' => 2,
                'minimum_stock' => 2,
                'description' => 'Lemari B Rak B3-I (No. 5) - Min Stock: 2 pcs.',
            ],

            // =========================================================================
            // LEMARI B — Rak B3-A (8 Items — Mixed *Jumlah & Min Stock)
            // =========================================================================
            [
                'sku' => 'LMB-PRF-01',
                'name' => 'Perforator',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B3-A',
                'current_stock' => 1,
                'minimum_stock' => 0,
                'description' => 'Lemari B Rak B3-A (No. 1) - Perforator (Jumlah tetap: *1 pcs).',
            ],
            [
                'sku' => 'LMB-BTR-A3',
                'name' => 'Baterai A3',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B3-A',
                'current_stock' => 5,
                'minimum_stock' => 5,
                'description' => 'Lemari B Rak B3-A (No. 2) - Min Stock: 5 pcs.',
            ],
            [
                'sku' => 'LMB-BTR-A2',
                'name' => 'Baterai A2',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B3-A',
                'current_stock' => 5,
                'minimum_stock' => 5,
                'description' => 'Lemari B Rak B3-A (No. 3) - Min Stock: 5 pcs.',
            ],
            [
                'sku' => 'LMB-BTR-A1',
                'name' => 'Baterai A1',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B3-A',
                'current_stock' => 1,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B3-A (No. 4) - Min Stock: 1 pcs.',
            ],
            [
                'sku' => 'LMB-DSP-ISL',
                'name' => 'Dispenser Isolatif',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B3-A',
                'current_stock' => 1,
                'minimum_stock' => 0,
                'description' => 'Lemari B Rak B3-A (No. 5) - Dispenser isolatif (Jumlah tetap: *1 pcs).',
            ],
            [
                'sku' => 'LMB-RTN-01',
                'name' => 'Rautan',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B3-A',
                'current_stock' => 1,
                'minimum_stock' => 0,
                'description' => 'Lemari B Rak B3-A (No. 6) - Rautan pensil (Jumlah tetap: *1 pcs).',
            ],
            [
                'sku' => 'LMB-STM-01',
                'name' => 'Stempel',
                'type' => 'asset',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B3-A',
                'current_stock' => 1,
                'minimum_stock' => 0,
                'description' => 'Lemari B Rak B3-A (No. 7) - Stempel operasional divisi (Jumlah tetap: *1 pcs).',
            ],
            [
                'sku' => 'LMB-TSU-01',
                'name' => 'Tisu',
                'type' => 'consumable',
                'unit' => 'Pcs',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B3-A',
                'current_stock' => 3,
                'minimum_stock' => 3,
                'description' => 'Lemari B Rak B3-A (No. 8) - Min Stock: 3 pcs.',
            ],

            // =========================================================================
            // LEMARI B — Rak B4 (1 Item)
            // =========================================================================
            [
                'sku' => 'LMB-APD-B4',
                'name' => 'APD Helm & Sepatu (B4)',
                'type' => 'asset',
                'unit' => 'Set',
                'location_code' => 'LEMARI-B',
                'rack_code' => 'B4',
                'current_stock' => 4,
                'minimum_stock' => 1,
                'description' => 'Lemari B Rak B4 - APD Helm & Sepatu (4 set): Maria, Amri, Thaofan, Yola.',
            ],
        ];
    }
}
