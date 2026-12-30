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
        .summary-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary-table td { border: 1px solid #e2e8f0; background: #f8fafc; padding: 8px; text-align: center; }
        .data-table { width: 100%; border-collapse: collapse; }
        .data-table th { background-color: #1e293b; color: #fff; padding: 6px; font-size: 8.5px; text-transform: uppercase; text-align: left; }
        .data-table td { padding: 6px; border-bottom: 1px solid #e2e8f0; font-size: 9.5px; }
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
                </td>
            </tr>
        </table>
    </div>

    <table class="summary-table">
        <tr>
            <td>
                <div style="font-size: 8.5px; color: #64748b; font-weight: bold;">KELUAR (TAB / TABLET)</div>
                <div style="font-size: 14px; font-weight: bold; color: #0f172a;">{{ $summary['total_tab'] }} Tab</div>
            </td>
            <td>
                <div style="font-size: 8.5px; color: #64748b; font-weight: bold;">KELUAR (STRIP)</div>
                <div style="font-size: 14px; font-weight: bold; color: #059669;">{{ $summary['total_strip'] }} Strip</div>
            </td>
            <td>
                <div style="font-size: 8.5px; color: #64748b; font-weight: bold;">KELUAR (BOX)</div>
                <div style="font-size: 14px; font-weight: bold; color: #dc2626;">{{ $summary['total_box'] }} Box</div>
            </td>
            <td>
                <div style="font-size: 8.5px; color: #64748b; font-weight: bold;">SATUAN LAINNYA</div>
                <div style="font-size: 14px; font-weight: bold; color: #475569;">{{ $summary['total_other'] }}</div>
            </td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center">No</th>
                <th>Kode</th>
                <th>Nama Obat</th>
                <th>Kategori</th>
                <th class="text-center">Tab</th>
                <th class="text-center">Strip</th>
                <th class="text-center">Box</th>
                <th class="text-center">Satuan Lain</th>
                <th class="text-right">Total Stok Dasar</th>
            </tr>
        </thead>
        <tbody>
            @forelse($medicineBreakdown as $idx => $row)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $row['medicine_code'] }}</td>
                    <td><strong>{{ $row['medicine_name'] }}</strong></td>
                    <td>{{ $row['category_name'] }}</td>
                    <td class="text-center"><strong>{{ $row['qty_tab'] }}</strong></td>
                    <td class="text-center"><strong>{{ $row['qty_strip'] }}</strong></td>
                    <td class="text-center"><strong>{{ $row['qty_box'] }}</strong></td>
                    <td class="text-center">{{ $row['qty_other'] > 0 ? $row['qty_other'] . ' (' . $row['other_unit_labels'] . ')' : '-' }}</td>
                    <td class="text-right"><strong>{{ number_format($row['total_base_qty']) }} {{ $row['base_unit'] }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center" style="padding: 16px; color: #64748b;">Tidak ada pengeluaran obat pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
