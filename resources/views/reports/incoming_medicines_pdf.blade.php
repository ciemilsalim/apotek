<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; color: #1e293b; font-size: 10px; margin: 0; padding: 10px; }
        .header { border-bottom: 2px solid #dc2626; padding-bottom: 10px; margin-bottom: 14px; }
        .brand { font-size: 18px; font-weight: bold; color: #dc2626; }
        .title { font-size: 12.5px; font-weight: bold; margin-top: 4px; color: #0f172a; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .data-table th { background-color: #1e293b; color: #fff; padding: 6px; font-size: 8.5px; text-transform: uppercase; text-align: left; }
        .data-table td { padding: 5px 6px; border-bottom: 1px solid #e2e8f0; font-size: 9px; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .badge { padding: 2px 5px; border-radius: 3px; font-size: 8px; font-weight: bold; text-transform: uppercase; background: #f1f5f9; }
    </style>
</head>
<body>
    <div class="header">
        <table style="width: 100%;">
            <tr>
                <td>
                    <div class="brand">{{ $pharmacy->name ?? 'APOTEK SEHAT' }}</div>
                    <div style="font-size: 9px; color: #64748b;">{{ $pharmacy->address ?? '' }} | SIA: {{ $pharmacy->sia_number ?? '-' }}</div>
                    <div class="title">{{ $title }}</div>
                </td>
                <td class="text-right" style="font-size: 9px; color: #64748b;">
                    <div>Dicetak: <strong>{{ $generatedAt }}</strong></div>
                    <div>Oleh: <strong>{{ $generatedBy }}</strong></div>
                    <div>Total Kemasan Masuk: <strong>{{ number_format($totalPackages) }}</strong></div>
                </td>
            </tr>
        </table>
    </div>

    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center">No</th>
                <th>Tgl Terima</th>
                <th>No. Surat Pesanan</th>
                <th class="text-center">Jenis SP</th>
                <th>No. Faktur PBF</th>
                <th>Distributor</th>
                <th>Nama Obat</th>
                <th>Batch & ED</th>
                <th class="text-center">Qty Masuk</th>
                <th class="text-right">Harga Beli</th>
                <th class="text-right">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @forelse($items as $idx => $item)
                @php
                    $rcv = $item->purchaseReceiving;
                    $po = $rcv?->purchaseOrder;
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $rcv?->receiving_date?->format('d/m/Y') ?? '-' }}</td>
                    <td><strong>{{ $po?->sp_number ?? '-' }}</strong></td>
                    <td class="text-center"><span class="badge">{{ strtoupper($rcv?->sp_type ?? 'biasa') }}</span></td>
                    <td>{{ $rcv?->invoice_number ?? '-' }}</td>
                    <td>{{ $rcv?->supplier?->name ?? '-' }}</td>
                    <td><strong>{{ $item->medicine?->name ?? '-' }}</strong></td>
                    <td>{{ $item->batch_number }} ({{ $item->expiry_date?->format('d/m/y') ?? '-' }})</td>
                    <td class="text-center"><strong>{{ $item->quantity_received }} {{ $item->unit_name }}</strong></td>
                    <td class="text-right">Rp {{ number_format((float) $item->buy_price, 0, ',', '.') }}</td>
                    <td class="text-right"><strong>Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" class="text-center" style="padding: 16px; color: #64748b;">Tidak ada data obat masuk pada periode/filter ini.</td>
                </tr>
            @endforelse
        </tbody>
        @if($items->count() > 0)
        <tfoot>
            <tr style="background-color: #f8fafc; font-weight: bold;">
                <td colspan="10" class="text-right" style="padding: 7px;">TOTAL NILAI PENERIMAAN OBAT:</td>
                <td class="text-right" style="padding: 7px; color: #dc2626;">Rp {{ number_format($totalValue, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
        @endif
    </table>
</body>
</html>
