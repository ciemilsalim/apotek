<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $spTypeLabel }} - {{ $order->sp_number }}</title>
    <style>
        body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; color: #0f172a; font-size: 11px; line-height: 1.45; margin: 0; padding: 14px; }
        .header { border-bottom: 2px solid #dc2626; padding-bottom: 10px; margin-bottom: 16px; }
        .brand { font-size: 18px; font-weight: bold; color: #dc2626; }
        .doc-title { text-align: center; font-size: 14px; font-weight: bold; text-transform: uppercase; margin: 12px 0 4px 0; text-decoration: underline; }
        .doc-number { text-align: center; font-size: 11px; font-weight: bold; margin-bottom: 14px; }
        .info-table { width: 100%; margin-bottom: 12px; font-size: 10.5px; }
        .info-table td { padding: 2px 4px; vertical-align: top; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 10px; margin-bottom: 18px; }
        .data-table th { background-color: #1e293b; color: #ffffff; padding: 7px 8px; font-size: 9.5px; text-transform: uppercase; text-align: left; }
        .data-table td { padding: 7px 8px; border: 1px solid #cbd5e1; font-size: 10px; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .sign-table { width: 100%; margin-top: 28px; }
        .sign-table td { width: 50%; text-align: center; font-size: 10px; }
        .sign-space { height: 55px; }
    </style>
</head>
<body>
    <div class="header">
        <table style="width: 100%;">
            <tr>
                <td style="width: 65%;">
                    <div class="brand">{{ $pharmacy->name ?? 'APOTEK SEHAT' }}</div>
                    <div style="font-size: 10px; color: #475569;">{{ $pharmacy->address ?? '-' }} | Telp: {{ $pharmacy->phone ?? '-' }}</div>
                    <div style="font-size: 9.5px; color: #475569;">No. SIA: {{ $pharmacy->sia_number ?? '-' }}</div>
                </td>
                <td style="width: 35%; text-align: right; font-size: 9.5px; color: #475569;">
                    <div>Golongan SP: <strong>{{ strtoupper($order->sp_type) }}</strong></div>
                    <div>Tanggal SP: <strong>{{ $order->sp_date?->translatedFormat('d F Y') }}</strong></div>
                </td>
            </tr>
        </table>
    </div>

    <div class="doc-title">{{ $spTypeLabel }}</div>
    <div class="doc-number">Nomor: {{ $order->sp_number }}</div>

    <table class="info-table">
        <tr>
            <td style="width: 24%;">Yang bertanda tangan:</td>
            <td><strong>{{ $pharmacy->apa_name ?? 'Apoteker Pengelola Apotek' }}</strong> ({{ $pharmacy->sipa_number ?? 'SIPA' }})</td>
        </tr>
        <tr>
            <td>Mengajukan pesanan kepada:</td>
            <td><strong>{{ $order->supplier?->name ?? '-' }}</strong></td>
        </tr>
        <tr>
            <td>Alamat Distributor / PBF:</td>
            <td>{{ $order->supplier?->address ?? '-' }} @if($order->supplier?->phone) (Telp: {{ $order->supplier->phone }}) @endif</td>
        </tr>
    </table>

    <div style="font-size: 10.5px; margin-bottom: 6px;">Jenis obat yang dipesan adalah sebagai berikut:</div>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 6%;" class="text-center">No</th>
                <th style="width: 16%;">Kode Obat</th>
                <th style="width: 34%;">Nama Obat / Sediaan</th>
                <th style="width: 12%;" class="text-center">Jumlah</th>
                <th style="width: 12%;" class="text-center">Satuan</th>
                <th style="width: 20%;">Keterangan / Zat Aktif</th>
            </tr>
        </thead>
        <tbody>
            @foreach($order->items as $idx => $item)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $item->medicine?->code ?? '-' }}</td>
                    <td><strong>{{ $item->medicine?->name ?? '-' }}</strong></td>
                    <td class="text-center"><strong>{{ $item->quantity_ordered }}</strong></td>
                    <td class="text-center">{{ $item->unit_name }}</td>
                    <td>{{ $item->notes ?: ($item->medicine?->generic_name ?: '-') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($order->notes)
        <div style="font-size: 10px; margin-bottom: 12px;"><strong>Catatan SP:</strong> {{ $order->notes }}</div>
    @endif

    <div style="font-size: 10px;">Obat tersebut akan dipergunakan untuk keperluan pelayanan kefarmasian di <strong>{{ $pharmacy->name ?? 'Apotek Sehat' }}</strong>.</div>

    <table class="sign-table">
        <tr>
            <td>
                <div>Penerima Pesanan (PBF / Distributor),</div>
                <div><strong>{{ $order->supplier?->name ?? '.................................' }}</strong></div>
                <div class="sign-space"></div>
                <div>( ................................................. )</div>
            </td>
            <td>
                <div>Pemesan, {{ $order->sp_date?->translatedFormat('d F Y') }}</div>
                <div><strong>Apoteker Pengelola Apotek</strong></div>
                <div class="sign-space"></div>
                <div>( <strong>{{ $pharmacy->apa_name ?? '.................................................' }}</strong> )</div>
                <div style="font-size: 8.5px; color: #475569;">{{ $pharmacy->sipa_number ?? '' }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
