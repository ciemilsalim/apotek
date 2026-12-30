<?php

namespace App\Http\Controllers;

use App\Models\PharmacyProfile;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceivingItem;
use App\Models\Supplier;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IncomingMedicineReportController extends Controller
{
    private function buildQuery(Request $request): array
    {
        $period = $request->input('period', 'monthly');
        $date = $request->input('date', Carbon::today()->format('Y-m-d'));
        $month = $request->input('month', Carbon::now()->format('Y-m'));
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $spType = $request->input('sp_type', 'all'); // all, biasa, prekursor, oot
        $supplierId = $request->input('supplier_id', '');
        $search = $request->input('search', '');

        if ($period === 'daily') {
            $parsed = Carbon::parse($date);
            $start = $parsed->copy()->startOfDay();
            $end = $parsed->copy()->endOfDay();
            $title = 'Laporan Pemasukan Obat (Penerimaan Distributor) - ' . $parsed->translatedFormat('d F Y');
        } elseif ($period === 'monthly') {
            $parsed = Carbon::parse($month . '-01');
            $start = $parsed->copy()->startOfMonth()->startOfDay();
            $end = $parsed->copy()->endOfMonth()->endOfDay();
            $title = 'Laporan Pemasukan Obat (Penerimaan Distributor) - ' . $parsed->translatedFormat('F Y');
        } else {
            $start = $startDate ? Carbon::parse($startDate)->startOfDay() : Carbon::today()->startOfMonth()->startOfDay();
            $end = $endDate ? Carbon::parse($endDate)->endOfDay() : Carbon::today()->endOfDay();
            $title = 'Laporan Pemasukan Obat Periode ' . $start->format('d/m/Y') . ' - ' . $end->format('d/m/Y');
        }

        if ($spType !== 'all') {
            $spLabel = PurchaseOrder::getSpTypeLabels()[$spType] ?? strtoupper($spType);
            $title .= " [{$spLabel}]";
        }

        $query = PurchaseReceivingItem::with([
            'purchaseReceiving.purchaseOrder:id,sp_number,sp_date,sp_type',
            'purchaseReceiving.supplier:id,code,name',
            'purchaseReceiving.receiver:id,name',
            'purchaseOrderItem:id,quantity_ordered,unit_name',
            'medicine:id,code,name,unit,sp_category',
        ])->whereHas('purchaseReceiving', function ($rq) use ($start, $end, $spType, $supplierId) {
            $rq->whereDate('receiving_date', '>=', $start->toDateString())
                ->whereDate('receiving_date', '<=', $end->toDateString())
                ->when($spType !== 'all', fn ($q) => $q->where('sp_type', $spType))
                ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId));
        })->when($search, function ($q, $search) {
            $q->where(function ($sub) use ($search) {
                $sub->where('batch_number', 'like', "%{$search}%")
                    ->orWhereHas('medicine', fn ($mq) => $mq->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                    ->orWhereHas('purchaseReceiving', function ($rq) use ($search) {
                        $rq->where('invoice_number', 'like', "%{$search}%")
                            ->orWhere('receiving_number', 'like', "%{$search}%")
                            ->orWhereHas('purchaseOrder', fn ($pq) => $pq->where('sp_number', 'like', "%{$search}%"));
                    });
            });
        });

        return [$query, $start, $end, $title, [
            'period' => $period,
            'date' => $date,
            'month' => $month,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'sp_type' => $spType,
            'supplier_id' => $supplierId,
            'search' => $search,
        ]];
    }

    public function index(Request $request): Response
    {
        [$query, $start, $end, $title, $filters] = $this->buildQuery($request);

        $allItems = (clone $query)->get();

        $summary = [
            'totalItemsCount' => $allItems->count(),
            'totalPackagesReceived' => (int) $allItems->sum('quantity_received'),
            'totalBaseUnitsReceived' => (int) $allItems->sum('base_quantity'),
            'totalPurchaseValue' => (float) $allItems->sum('subtotal'),
            'uniqueInvoices' => $allItems->pluck('purchase_receiving_id')->unique()->count(),
            'bySpType' => [
                'biasa' => $allItems->filter(fn ($i) => ($i->purchaseReceiving?->sp_type ?? 'biasa') === 'biasa')->count(),
                'prekursor' => $allItems->filter(fn ($i) => ($i->purchaseReceiving?->sp_type ?? '') === 'prekursor')->count(),
                'oot' => $allItems->filter(fn ($i) => ($i->purchaseReceiving?->sp_type ?? '') === 'oot')->count(),
            ],
        ];

        $items = $query->orderByDesc('id')->paginate(15)->withQueryString();
        $suppliers = Supplier::orderBy('name')->get(['id', 'code', 'name']);

        return Inertia::render('Reports/IncomingMedicines', [
            'title' => $title,
            'items' => $items,
            'suppliers' => $suppliers,
            'filters' => $filters,
            'summary' => $summary,
        ]);
    }

    public function exportPdf(Request $request)
    {
        [$query, $start, $end, $title, $filters] = $this->buildQuery($request);
        $items = $query->orderBy('id', 'asc')->get();
        $pharmacy = PharmacyProfile::getSettings();

        $pdf = Pdf::loadView('reports.incoming_medicines_pdf', [
            'pharmacy' => $pharmacy,
            'title' => $title,
            'items' => $items,
            'totalPackages' => (int) $items->sum('quantity_received'),
            'totalValue' => (float) $items->sum('subtotal'),
            'generatedAt' => Carbon::now()->translatedFormat('d F Y, H:i:s'),
            'generatedBy' => $request->user()->name,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('laporan-pemasukan-obat-' . Carbon::now()->format('Ymd_His') . '.pdf');
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        [$query, $start, $end, $title, $filters] = $this->buildQuery($request);
        $items = $query->orderBy('id', 'asc')->get();
        $pharmacy = PharmacyProfile::getSettings();

        $filename = 'laporan-pemasukan-obat-' . Carbon::now()->format('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($pharmacy, $title, $items) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [$pharmacy->name ?? 'APOTEK SEHAT']);
            fputcsv($handle, [$title]);
            fputcsv($handle, ['Waktu Ekspor: ' . Carbon::now()->format('d/m/Y H:i:s')]);
            fputcsv($handle, []);

            fputcsv($handle, [
                'No.',
                'Tgl Terima',
                'No. Surat Pesanan (SP)',
                'Jenis SP',
                'No. Faktur PBF',
                'Distributor / Supplier',
                'Kode Obat',
                'Nama Obat',
                'No. Batch',
                'Exp Date',
                'Qty Pesan (SP)',
                'Qty Masuk',
                'Satuan',
                'Total Stok Dasar Masuk',
                'Harga Beli (Rp)',
                'Diskon (%)',
                'Subtotal (Rp)',
            ]);

            $no = 1;
            $grandTotal = 0;

            foreach ($items as $item) {
                $rcv = $item->purchaseReceiving;
                $po = $rcv?->purchaseOrder;
                $spType = strtoupper($rcv?->sp_type ?? 'BIASA');
                $grandTotal += (float) $item->subtotal;

                fputcsv($handle, [
                    $no++,
                    $rcv?->receiving_date?->format('d/m/Y') ?? '-',
                    $po?->sp_number ?? '-',
                    $spType,
                    $rcv?->invoice_number ?? '-',
                    $rcv?->supplier?->name ?? '-',
                    $item->medicine?->code ?? '-',
                    $item->medicine?->name ?? '-',
                    $item->batch_number,
                    $item->expiry_date?->format('d/m/Y') ?? '-',
                    $item->purchaseOrderItem?->quantity_ordered ?? $item->quantity_received,
                    $item->quantity_received,
                    $item->unit_name,
                    $item->base_quantity . ' ' . ($item->medicine?->unit ?? ''),
                    number_format((float) $item->buy_price, 0, ',', '.'),
                    $item->discount_percent,
                    number_format((float) $item->subtotal, 0, ',', '.'),
                ]);
            }

            fputcsv($handle, []);
            fputcsv($handle, ['', '', '', '', '', '', '', '', '', '', '', '', '', '', '', 'TOTAL NILAI MASUK', number_format($grandTotal, 0, ',', '.')]);

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }
}
