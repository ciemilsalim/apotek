<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\PharmacyProfile;
use App\Models\StockAdjustment;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OutgoingMedicineReportController extends Controller
{
    /**
     * Classify any unit name into 'tab', 'strip', 'box', or 'other'.
     */
    public static function classifyUnitBucket(?string $unitName): string
    {
        $norm = mb_strtolower(trim((string) $unitName));
        if (in_array($norm, ['tab', 'tablet', 'kaplet', 'kapsul', 'butir', 'pil'], true)) {
            return 'tab';
        }
        if (in_array($norm, ['strip', 'strips', 'str'], true)) {
            return 'strip';
        }
        if (in_array($norm, ['box', 'boxes', 'kotak', 'dus', 'dos'], true)) {
            return 'box';
        }
        return 'other';
    }

    private function buildData(Request $request): array
    {
        $period = $request->input('period', 'monthly');
        $date = $request->input('date', Carbon::today()->format('Y-m-d'));
        $month = $request->input('month', Carbon::now()->format('Y-m'));
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $source = $request->input('source', 'all'); // all, sale, manual
        $unitFilter = $request->input('unit_filter', 'all'); // all, tab, strip, box, other
        $categoryId = $request->input('category_id', '');
        $search = $request->input('search', '');

        if ($period === 'daily') {
            $parsed = Carbon::parse($date);
            $start = $parsed->copy()->startOfDay();
            $end = $parsed->copy()->endOfDay();
            $title = 'Laporan Pengeluaran Obat (Tab, Strip, Box) - ' . $parsed->translatedFormat('d F Y');
        } elseif ($period === 'monthly') {
            $parsed = Carbon::parse($month . '-01');
            $start = $parsed->copy()->startOfMonth()->startOfDay();
            $end = $parsed->copy()->endOfMonth()->endOfDay();
            $title = 'Laporan Pengeluaran Obat (Tab, Strip, Box) - ' . $parsed->translatedFormat('F Y');
        } else {
            $start = $startDate ? Carbon::parse($startDate)->startOfDay() : Carbon::today()->startOfMonth()->startOfDay();
            $end = $endDate ? Carbon::parse($endDate)->endOfDay() : Carbon::today()->endOfDay();
            $title = 'Laporan Pengeluaran Obat Periode ' . $start->format('d/m/Y') . ' - ' . $end->format('d/m/Y');
        }

        $query = StockAdjustment::with([
            'medicine:id,category_id,code,name,unit,sell_price',
            'medicine.category:id,name',
            'user:id,name',
        ])
            ->where('type', 'out')
            ->whereBetween('created_at', [$start, $end])
            ->when($source === 'sale', function ($q) {
                $q->where(function ($sub) {
                    $sub->where('source_type', 'sale')
                        ->orWhere('notes', 'like', 'Penjualan #%');
                });
            })
            ->when($source === 'manual', function ($q) {
                $q->where(function ($sub) {
                    $sub->where(function ($s) {
                        $s->whereNull('source_type')->orWhere('source_type', 'manual');
                    })->where('notes', 'not like', 'Penjualan #%');
                });
            })
            ->when($categoryId, function ($q, $categoryId) {
                $q->whereHas('medicine', fn ($mq) => $mq->where('category_id', $categoryId));
            })
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('batch_number', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%")
                        ->orWhereHas('medicine', fn ($mq) => $mq->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $records = $query->get()->map(function (StockAdjustment $adj) {
            $effectiveUnit = $adj->unit_used ?: ($adj->medicine?->unit ?: 'Pcs');
            $effectiveUnitQty = $adj->unit_quantity !== null
                ? (float) $adj->unit_quantity
                : (float) $adj->quantity;
            $bucket = self::classifyUnitBucket($effectiveUnit);

            $adj->setAttribute('resolved_unit', $effectiveUnit);
            $adj->setAttribute('resolved_unit_qty', $effectiveUnitQty);
            $adj->setAttribute('unit_bucket', $bucket);

            return $adj;
        });

        if ($unitFilter !== 'all') {
            $records = $records->filter(fn ($r) => $r->unit_bucket === $unitFilter)->values();
        }

        // Aggregate per medicine across Tab, Strip, Box, Other
        $groupedByMedicine = $records->groupBy('medicine_id')->map(function ($group) {
            $first = $group->first();
            $med = $first->medicine;

            $tabQty = (float) $group->where('unit_bucket', 'tab')->sum('resolved_unit_qty');
            $stripQty = (float) $group->where('unit_bucket', 'strip')->sum('resolved_unit_qty');
            $boxQty = (float) $group->where('unit_bucket', 'box')->sum('resolved_unit_qty');
            $otherQty = (float) $group->where('unit_bucket', 'other')->sum('resolved_unit_qty');
            $otherUnits = $group->where('unit_bucket', 'other')->pluck('resolved_unit')->unique()->implode(', ');

            return [
                'medicine_id' => $first->medicine_id,
                'medicine_code' => $med?->code ?? '-',
                'medicine_name' => $med?->name ?? 'Obat Terhapus',
                'category_name' => $med?->category?->name ?? '-',
                'base_unit' => $med?->unit ?? 'Pcs',
                'qty_tab' => round($tabQty, 2),
                'qty_strip' => round($stripQty, 2),
                'qty_box' => round($boxQty, 2),
                'qty_other' => round($otherQty, 2),
                'other_unit_labels' => $otherUnits ?: '-',
                'total_base_qty' => (int) $group->sum('quantity'),
                'transactions_count' => $group->count(),
            ];
        })->sortByDesc('total_base_qty')->values();

        $summary = [
            'total_tab' => round((float) $records->where('unit_bucket', 'tab')->sum('resolved_unit_qty'), 2),
            'total_strip' => round((float) $records->where('unit_bucket', 'strip')->sum('resolved_unit_qty'), 2),
            'total_box' => round((float) $records->where('unit_bucket', 'box')->sum('resolved_unit_qty'), 2),
            'total_other' => round((float) $records->where('unit_bucket', 'other')->sum('resolved_unit_qty'), 2),
            'total_records' => $records->count(),
            'unique_medicines' => $groupedByMedicine->count(),
        ];

        return [$records, $groupedByMedicine, $summary, $title, [
            'period' => $period,
            'date' => $date,
            'month' => $month,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'source' => $source,
            'unit_filter' => $unitFilter,
            'category_id' => $categoryId,
            'search' => $search,
        ]];
    }

    public function index(Request $request): Response
    {
        [$records, $groupedByMedicine, $summary, $title, $filters] = $this->buildData($request);
        $categories = Category::orderBy('name')->get(['id', 'name']);

        return Inertia::render('Reports/OutgoingMedicines', [
            'title' => $title,
            'medicineBreakdown' => $groupedByMedicine,
            'logs' => $records->take(200)->values(),
            'summary' => $summary,
            'categories' => $categories,
            'filters' => $filters,
        ]);
    }

    public function exportPdf(Request $request)
    {
        [$records, $groupedByMedicine, $summary, $title, $filters] = $this->buildData($request);
        $pharmacy = PharmacyProfile::getSettings();

        $pdf = Pdf::loadView('reports.outgoing_medicines_pdf', [
            'pharmacy' => $pharmacy,
            'title' => $title,
            'medicineBreakdown' => $groupedByMedicine,
            'summary' => $summary,
            'generatedAt' => Carbon::now()->translatedFormat('d F Y, H:i:s'),
            'generatedBy' => $request->user()->name,
        ])->setPaper('a4', 'portrait');

        return $pdf->download('laporan-pengeluaran-obat-' . Carbon::now()->format('Ymd_His') . '.pdf');
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        [$records, $groupedByMedicine, $summary, $title, $filters] = $this->buildData($request);
        $pharmacy = PharmacyProfile::getSettings();

        $filename = 'laporan-pengeluaran-obat-tab-strip-box-' . Carbon::now()->format('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($pharmacy, $title, $groupedByMedicine, $summary) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [$pharmacy->name ?? 'APOTEK SEHAT']);
            fputcsv($handle, [$title]);
            fputcsv($handle, ['Waktu Ekspor: ' . Carbon::now()->format('d/m/Y H:i:s')]);
            fputcsv($handle, []);

            fputcsv($handle, ['RINGKASAN PENGELUARAN PER SATUAN']);
            fputcsv($handle, ['Total Keluar (Tab / Tablet)', $summary['total_tab']]);
            fputcsv($handle, ['Total Keluar (Strip)', $summary['total_strip']]);
            fputcsv($handle, ['Total Keluar (Box)', $summary['total_box']]);
            fputcsv($handle, ['Total Keluar (Satuan Lainnya)', $summary['total_other']]);
            fputcsv($handle, []);

            fputcsv($handle, [
                'No.',
                'Kode Obat',
                'Nama Obat',
                'Kategori',
                'Keluar (Tab)',
                'Keluar (Strip)',
                'Keluar (Box)',
                'Keluar (Satuan Lain)',
                'Total Setara Satuan Dasar',
                'Satuan Dasar',
            ]);

            $no = 1;
            foreach ($groupedByMedicine as $row) {
                fputcsv($handle, [
                    $no++,
                    $row['medicine_code'],
                    $row['medicine_name'],
                    $row['category_name'],
                    $row['qty_tab'],
                    $row['qty_strip'],
                    $row['qty_box'],
                    $row['qty_other'] > 0 ? ($row['qty_other'] . ' (' . $row['other_unit_labels'] . ')') : 0,
                    $row['total_base_qty'],
                    $row['base_unit'],
                ]);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }
}
