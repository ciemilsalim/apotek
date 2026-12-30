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
        .data-table td { padding: 6px; border-bottom: 1px solid #e2e8f0; font-size: 9px; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
    </style>
</head>
<body>
    <div class="header">
        <table style="width: 100%;">
            <tr>
                <td>
                    <div class="brand">{{ $pharmacy->name ?? 'APOTEK SEHAT' }}</div>
                    <div style="font-size: 9px; color: #64748b;">{{ $pharmacy->address ?? '' }}</div>
                    <div class="title">{{ $title }}</div>
                </td>
                <td class="text-right" style="font-size: 9px; color: #64748b;">
                    <div>Dicetak: <strong>{{ $generatedAt }}</strong></div>
                    <div>Oleh: <strong>{{ $generatedBy }}</strong></div>
                    <div>Total Sisa Hutang: <strong style="color: #dc2626;">Rp {{ number_format($totalRemaining, 0, ',', '.') }}</strong></div>
                </td>
            </tr>
        </table>
    </div>

    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center">No</th>
                <th>Jatuh Tempo</th>
                <th>No. Faktur PBF</th>
                <th>No. SP</th>
                <th>Distributor</th>
                <th>Tgl Terima</th>
                <th class="text-right">Total Faktur</th>
                <th class="text-right">Sudah Dibayar</th>
                <th class="text-right">Sisa Hutang</th>
                <th class="text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($debts as $idx => $d)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td><strong>{{ $d->due_date?->format('d/m/Y') ?? '-' }}</strong></td>
                    <td><strong>{{ $d->invoice_number }}</strong></td>
                    <td>{{ $d->purchaseOrder?->sp_number ?? '-' }}</td>
                    <td>{{ $d->supplier?->name ?? '-' }}</td>
                    <td>{{ $d->receiving_date?->format('d/m/Y') ?? '-' }}</td>
                    <td class="text-right">Rp {{ number_format((float) $d->grand_total, 0, ',', '.') }}</td>
                    <td class="text-right">Rp {{ number_format((float) $d->paid_amount, 0, ',', '.') }}</td>
                    <td class="text-right"><strong>Rp {{ number_format((float) $d->remaining_debt, 0, ',', '.') }}</strong></td>
                    <td class="text-center">{{ strtoupper($d->payment_status) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center" style="padding: 16px; color: #64748b;">Tidak ada data hutang pada filter ini.</td>
                </tr>
            @endforelse
        </tbody>
        @if($debts->count() > 0)
        <tfoot>
            <tr style="background-color: #f8fafc; font-weight: bold;">
                <td colspan="6" class="text-right" style="padding: 7px;">TOTAL:</td>
                <td class="text-right" style="padding: 7px;">Rp {{ number_format($totalGrand, 0, ',', '.') }}</td>
                <td class="text-right" style="padding: 7px; color: #059669;">Rp {{ number_format($totalPaid, 0, ',', '.') }}</td>
                <td class="text-right" style="padding: 7px; color: #dc2626;">Rp {{ number_format($totalRemaining, 0, ',', '.') }}</td>
                <td></td>
            </tr>
        </tfoot>
        @endif
    </table>
</body>
</html>
