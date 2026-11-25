<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        @if (($format ?? 'plakat') === 'thermal')
            Cetak Stiker Thermal Lemari (40x40mm) — PT INALUM
        @else
            Cetak Plakat QR Pintu Lemari 5R (10x10cm) — PT INALUM
        @endif
    </title>
    <style>
        @if (($format ?? 'plakat') === 'thermal')
            @page {
                size: 40mm 40mm;
                margin: 0;
            }
        @else
            @page {
                size: A4 portrait;
                margin: 12mm;
            }
        @endif

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background-color: #e2e8f0;
            color: #0f172a;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* Screen Control Bar */
        .no-print-toolbar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            background: #0a2f66;
            color: #ffffff;
            padding: 10px 20px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            box-shadow: 0 4px 12px rgba(10, 47, 102, 0.25);
            z-index: 9999;
            font-size: 13px;
        }

        .toolbar-info {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }

        .target-badge {
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.28);
            color: #e0f2fe;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 11px;
            padding: 3px 8px;
            border-radius: 6px;
        }

        .warning-banner {
            margin-top: 62px;
            background: #fef3c7;
            border-bottom: 2px solid #f59e0b;
            color: #92400e;
            padding: 10px 20px;
            font-size: 12px;
            font-weight: 600;
            text-align: center;
        }

        .toolbar-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .format-switcher {
            display: inline-flex;
            background: rgba(15, 23, 42, 0.35);
            padding: 3px;
            border-radius: 8px;
            gap: 4px;
        }

        .format-link {
            text-decoration: none;
            color: #cbd5e1;
            font-size: 12px;
            font-weight: 700;
            padding: 5px 10px;
            border-radius: 6px;
            transition: background-color 0.15s, color 0.15s;
        }

        .format-link.active {
            background: #ffffff;
            color: #0a2f66;
        }

        .toolbar-actions button {
            cursor: pointer;
            border: none;
            border-radius: 6px;
            padding: 7px 14px;
            font-weight: 700;
            font-size: 12px;
            transition: background-color 0.15s;
        }

        .btn-print {
            background-color: #2563eb;
            color: #ffffff;
        }

        .btn-print:hover {
            background-color: #1d4ed8;
        }

        .btn-close {
            background-color: rgba(255, 255, 255, 0.16);
            color: #ffffff;
        }

        .btn-close:hover {
            background-color: rgba(255, 255, 255, 0.28);
        }

        /* Plakat Mode (100x100mm for A4 printing & cabinet door holder) */
        .plakat-sheet {
            padding: 84px 20px 40px 20px;
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            align-items: flex-start;
            gap: 14mm;
            min-height: 100vh;
        }

        .has-warning .plakat-sheet {
            padding-top: 24px;
        }

        .plakat-card {
            width: 100mm;
            min-height: 104mm;
            background: #ffffff;
            border: 1.5px dashed #94a3b8;
            border-radius: 4mm;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.12);
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .plakat-header {
            background: linear-gradient(135deg, #071f42 0%, #0a2f66 60%, #1e40af 100%);
            color: #ffffff;
            padding: 3.5mm 4.5mm;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 3mm;
        }

        .plakat-logo-pill {
            background: #ffffff;
            border-radius: 2mm;
            padding: 1.2mm 2.4mm;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .plakat-logo {
            height: 5.2mm;
            max-width: 24mm;
            object-fit: contain;
            display: block;
        }

        .plakat-header-text {
            text-align: right;
            line-height: 1.2;
        }

        .plakat-division {
            font-size: 7pt;
            font-weight: 800;
            letter-spacing: 0.4px;
            text-transform: uppercase;
        }

        .plakat-subtitle {
            font-size: 5.5pt;
            color: #bfdbfe;
            font-weight: 600;
            letter-spacing: 0.3px;
            margin-top: 0.5mm;
        }

        .plakat-body {
            flex: 1;
            padding: 3.8mm 4.5mm 3mm 4.5mm;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            gap: 2.4mm;
        }

        .cabinet-heading {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 2mm;
            flex-wrap: wrap;
        }

        .cabinet-name {
            font-size: 14pt;
            font-weight: 900;
            color: #0a2f66;
            letter-spacing: -0.3px;
            line-height: 1.1;
        }

        .cabinet-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 8.5pt;
            font-weight: 800;
            background: #eff6ff;
            color: #1e3a8a;
            border: 0.4mm solid #bfdbfe;
            padding: 0.6mm 2mm;
            border-radius: 1.5mm;
        }

        .plakat-qr-frame {
            width: 48mm;
            height: 48mm;
            padding: 2mm;
            border: 0.6mm solid #0a2f66;
            border-radius: 3mm;
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .plakat-qr-frame svg {
            width: 100%;
            height: 100%;
            display: block;
        }

        .rack-summary {
            width: 100%;
            background: #f8fafc;
            border: 0.3mm solid #e2e8f0;
            border-radius: 2mm;
            padding: 2mm 2.5mm;
        }

        .rack-summary-title {
            font-size: 6pt;
            font-weight: 800;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-bottom: 1.2mm;
        }

        .rack-chips {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 1.2mm;
        }

        .rack-chip {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 6.5pt;
            font-weight: 800;
            background: #0a2f66;
            color: #ffffff;
            padding: 0.5mm 1.8mm;
            border-radius: 1mm;
        }

        .plakat-footer {
            background: #f1f5f9;
            border-top: 0.3mm solid #cbd5e1;
            padding: 2.2mm 4mm;
            text-align: center;
            font-size: 6.2pt;
            font-weight: 700;
            color: #334155;
            line-height: 1.3;
        }

        .plakat-footer strong {
            color: #0a2f66;
        }

        .screen-url-hint {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 8px;
            color: #64748b;
            margin-top: 6px;
            max-width: 100mm;
            word-break: break-all;
            text-align: center;
        }

        /* Thermal Mode (40x40mm compact sticker) */
        .thermal-container {
            padding-top: 76px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
            min-height: 100vh;
        }

        .has-warning .thermal-container {
            padding-top: 24px;
        }

        .sticker-card {
            width: 40mm;
            height: 40mm;
            max-width: 40mm;
            max-height: 40mm;
            background: #ffffff;
            border: 1px dashed #cbd5e1;
            padding: 2.2mm 2mm 1.8mm 2mm;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            text-align: center;
            page-break-after: always;
            overflow: hidden;
        }

        .header-logo {
            height: 4.8mm;
            max-width: 28mm;
            object-fit: contain;
            margin-bottom: 0.5mm;
        }

        .qr-wrapper {
            width: 20mm;
            height: 20mm;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .qr-wrapper svg {
            width: 100%;
            height: 100%;
            display: block;
        }

        .rack-code {
            font-size: 6.8pt;
            font-weight: 900;
            color: #0f172a;
            line-height: 1.1;
            letter-spacing: -0.2px;
            word-break: break-all;
            margin-top: 0.5mm;
        }

        .rack-name {
            font-size: 4.8pt;
            font-weight: 600;
            color: #334155;
            line-height: 1.1;
            max-height: 2.8mm;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            width: 100%;
        }

        .footer-tag {
            font-size: 3.8pt;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            border-top: 0.3px solid #cbd5e1;
            padding-top: 0.4mm;
            width: 100%;
        }

        /* Print Media Styles */
        @media print {
            body {
                background: #ffffff;
                margin: 0;
                padding: 0;
            }

            .no-print-toolbar,
            .warning-banner,
            .screen-url-hint {
                display: none !important;
            }

            .plakat-sheet {
                padding: 0 !important;
                gap: 8mm;
                justify-content: flex-start;
                min-height: auto;
            }

            .plakat-card {
                box-shadow: none;
                border: 0.4mm dashed #94a3b8;
            }

            .thermal-container {
                padding-top: 0 !important;
                gap: 0;
                min-height: auto;
            }

            .sticker-card {
                border: none;
                margin: 0;
                width: 40mm;
                height: 40mm;
                page-break-after: always;
            }

            .sticker-card:last-child {
                page-break-after: avoid;
            }
        }
    </style>
</head>
<body class="{{ ($isLocalhostTarget ?? false) ? 'has-warning' : '' }}">

    <div class="no-print-toolbar">
        <div class="toolbar-info">
            <strong>
                @if (($format ?? 'plakat') === 'thermal')
                    Pratinjau Stiker Thermal (40 &times; 40 mm)
                @else
                    Pratinjau Plakat QR Pintu Lemari 5R (10 &times; 10 cm)
                @endif
            </strong>
            <span>&bull; Total: {{ count($stickers) }} Label</span>
            @if (! empty($frontendBaseUrl))
                <span class="target-badge">Target PWA: {{ $frontendBaseUrl }}</span>
            @endif
        </div>

        <div class="toolbar-actions">
            @if (! empty($idsQuery))
                <div class="format-switcher">
                    <a
                        href="{{ route('filament.admin.print.locations', ['ids' => $idsQuery, 'format' => 'plakat']) }}"
                        class="format-link {{ ($format ?? 'plakat') === 'plakat' ? 'active' : '' }}"
                    >
                        Plakat Pintu 10&times;10cm
                    </a>
                    <a
                        href="{{ route('filament.admin.print.locations', ['ids' => $idsQuery, 'format' => 'thermal']) }}"
                        class="format-link {{ ($format ?? 'plakat') === 'thermal' ? 'active' : '' }}"
                    >
                        Thermal 40&times;40mm
                    </a>
                </div>
            @endif
            <button type="button" class="btn-print" onclick="window.print()">Cetak Label (Print)</button>
            <button type="button" class="btn-close" onclick="window.close()">Tutup</button>
        </div>
    </div>

    @if ($isLocalhostTarget ?? false)
        <div class="warning-banner">
            Perhatian: Target URL QR saat ini menggunakan localhost ({{ $frontendBaseUrl }}). QR tidak akan bisa dibuka dari HP lain! Jalankan skrip <code>start-5r-intranet.ps1</code> untuk menyinkronkan IP intranet sebelum mencetak.
        </div>
    @endif

    @if (($format ?? 'plakat') === 'thermal')
        <div class="thermal-container">
            @foreach ($stickers as $sticker)
                <div class="sticker-card">
                    @if ($logoBase64)
                        <img src="{{ $logoBase64 }}" alt="PT INALUM" class="header-logo">
                    @else
                        <div style="font-size: 5pt; font-weight: 800; color: #1e3a8a; letter-spacing: 0.5px;">PT INALUM</div>
                    @endif

                    <div class="qr-wrapper">
                        {!! $sticker['qr_svg'] !!}
                    </div>

                    <div class="rack-code">{{ $sticker['code'] }}</div>
                    <div class="rack-name">{{ $sticker['name'] }}</div>
                    <div class="footer-tag">INTERNAL AUDIT &bull; 5R INVENTARIS</div>
                </div>
            @endforeach
        </div>
    @else
        <div class="plakat-sheet">
            @foreach ($stickers as $sticker)
                <div>
                    <article class="plakat-card">
                        <header class="plakat-header">
                            <div class="plakat-logo-pill">
                                @if ($logoBase64)
                                    <img src="{{ $logoBase64 }}" alt="PT INALUM" class="plakat-logo">
                                @else
                                    <span style="font-size: 7pt; font-weight: 900; color: #0a2f66;">PT INALUM</span>
                                @endif
                            </div>
                            <div class="plakat-header-text">
                                <div class="plakat-division">Internal Audit (IIA)</div>
                                <div class="plakat-subtitle">5R Digital Inventory</div>
                            </div>
                        </header>

                        <main class="plakat-body">
                            <div class="cabinet-heading">
                                <span class="cabinet-name">{{ $sticker['name'] }}</span>
                                <span class="cabinet-code">{{ $sticker['code'] }}</span>
                            </div>

                            <div class="plakat-qr-frame">
                                {!! $sticker['qr_svg'] !!}
                            </div>

                            <div class="rack-summary">
                                <div class="rack-summary-title">
                                    @if (! empty($sticker['racks']))
                                        Cakupan {{ count($sticker['racks']) }} Rak &bull; {{ $sticker['item_count'] ?? 0 }} Barang Aktif
                                    @else
                                        {{ $sticker['item_count'] ?? 0 }} Barang Aktif Terdaftar
                                    @endif
                                </div>
                                @if (! empty($sticker['racks']))
                                    <div class="rack-chips">
                                        @foreach ($sticker['racks'] as $rackCode)
                                            <span class="rack-chip">{{ $rackCode }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </main>

                        <footer class="plakat-footer">
                            <strong>Scan dengan Kamera HP</strong> untuk Cek Stok, Ambil ATK, atau Pinjam Alat
                        </footer>
                    </article>
                    @if (! empty($sticker['qr_url']))
                        <div class="screen-url-hint">{{ $sticker['qr_url'] }}</div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

</body>
</html>
