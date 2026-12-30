<?php

namespace App\Http\Controllers;

use App\Models\DebtPayment;
use App\Models\FinancialTransaction;
use App\Models\PharmacyProfile;
use App\Models\PurchaseReceiving;
use App\Models\Supplier;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DebtReportController extends Controller
{
    private function buildQuery(Request $request): array
    {
        $dueFilter = $request->input('due_filter', 'unpaid_all'); // all, unpaid_all, overdue, due_soon, upcoming, paid
        $supplierId = $request->input('supplier_id', '');
        $startDueDate = $request->input('start_due_date', '');
        $endDueDate = $request->input('end_due_date', '');
        $search = $request->input('search', '');

        $today = Carbon::today()->toDateString();
        $soonDate = Carbon::today()->addDays(7)->toDateString();

        $query = PurchaseReceiving::with([
            'supplier:id,code,name,phone',
            'purchaseOrder:id,sp_number,sp_type',
            'debtPayments.payer:id,name',
            'debtPayments.financialTransaction:id,transaction_number',
        ])
            ->where('payment_type', 'credit')
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->when($startDueDate, fn ($q) => $q->whereDate('due_date', '>=', $startDueDate))
            ->when($endDueDate, fn ($q) => $q->whereDate('due_date', '<=', $endDueDate))
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('invoice_number', 'like', "%{$search}%")
                        ->orWhere('receiving_number', 'like', "%{$search}%")
                        ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('purchaseOrder', fn ($pq) => $pq->where('sp_number', 'like', "%{$search}%"));
                });
            });

        if ($dueFilter === 'unpaid_all') {
            $query->whereIn('payment_status', ['unpaid', 'partial']);
        } elseif ($dueFilter === 'overdue') {
            $query->whereIn('payment_status', ['unpaid', 'partial'])
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<', $today);
        } elseif ($dueFilter === 'due_soon') {
            $query->whereIn('payment_status', ['unpaid', 'partial'])
                ->whereNotNull('due_date')
                ->whereDate('due_date', '>=', $today)
                ->whereDate('due_date', '<=', $soonDate);
        } elseif ($dueFilter === 'upcoming') {
            $query->whereIn('payment_status', ['unpaid', 'partial'])
                ->whereNotNull('due_date')
                ->whereDate('due_date', '>', $soonDate);
        } elseif ($dueFilter === 'paid') {
            $query->where('payment_status', 'paid');
        }

        // Order strictly by due_date ascending (earliest/most overdue due date first)
        $query->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('due_date', 'asc')
            ->orderBy('id', 'asc');

        return [$query, [
            'due_filter' => $dueFilter,
            'supplier_id' => $supplierId,
            'start_due_date' => $startDueDate,
            'end_due_date' => $endDueDate,
            'search' => $search,
        ]];
    }

    public function index(Request $request): Response
    {
        [$query, $filters] = $this->buildQuery($request);

        $today = Carbon::today();
        $soonDate = Carbon::today()->addDays(7);

        // Global summary across credit receivings
        $allCredit = PurchaseReceiving::where('payment_type', 'credit')->get();
        $activeDebts = $allCredit->whereIn('payment_status', ['unpaid', 'partial']);

        $overdueDebts = $activeDebts->filter(fn ($r) => $r->due_date && $r->due_date->lt($today));
        $dueSoonDebts = $activeDebts->filter(fn ($r) => $r->due_date && $r->due_date->gte($today) && $r->due_date->lte($soonDate));

        $summary = [
            'totalRemainingDebt' => (float) $activeDebts->sum('remaining_debt'),
            'activeInvoicesCount' => $activeDebts->count(),
            'overdueAmount' => (float) $overdueDebts->sum('remaining_debt'),
            'overdueCount' => $overdueDebts->count(),
            'dueSoonAmount' => (float) $dueSoonDebts->sum('remaining_debt'),
            'dueSoonCount' => $dueSoonDebts->count(),
            'totalPaidAmount' => (float) $allCredit->sum('paid_amount'),
        ];

        $debts = $query->paginate(15)->withQueryString();
        $debts->getCollection()->transform(function (PurchaseReceiving $r) use ($today) {
            $daysDiff = $r->due_date ? $today->diffInDays($r->due_date, false) : null;
            $r->setAttribute('days_until_due', $daysDiff);
            return $r;
        });

        $suppliers = Supplier::orderBy('name')->get(['id', 'code', 'name']);

        return Inertia::render('Reports/Debts', [
            'debts' => $debts,
            'suppliers' => $suppliers,
            'summary' => $summary,
            'filters' => $filters,
        ]);
    }

    /**
     * Catat pembayaran cicilan / pelunasan hutang & otomatis catat Pengeluaran di Keuangan & Arus Kas.
     */
    public function pay(Request $request, PurchaseReceiving $receiving): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_date' => ['required', 'date'],
            'payment_method' => ['required', Rule::in(['cash', 'transfer', 'qris'])],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'amount.required' => 'Nominal pembayaran hutang wajib diisi.',
            'payment_date.required' => 'Tanggal pembayaran wajib diisi.',
        ]);

        try {
            DB::transaction(function () use ($validated, $receiving, $request) {
                $locked = PurchaseReceiving::with(['supplier', 'purchaseOrder'])
                    ->lockForUpdate()
                    ->findOrFail($receiving->id);

                if ($locked->payment_status === 'paid' || (float) $locked->remaining_debt <= 0) {
                    throw new Exception("Faktur #{$locked->invoice_number} sudah lunas sepenuhnya.");
                }

                $payAmount = round((float) $validated['amount'], 2);
                $remaining = round((float) $locked->remaining_debt, 2);

                if ($payAmount > $remaining) {
                    throw new Exception('Nominal pembayaran (Rp ' . number_format($payAmount, 0, ',', '.') . ') melebihi sisa hutang faktur (Rp ' . number_format($remaining, 0, ',', '.') . ').');
                }

                $newPaid = round((float) $locked->paid_amount + $payAmount, 2);
                $newRemaining = max(0, round($remaining - $payAmount, 2));
                $newStatus = $newRemaining <= 0 ? 'paid' : 'partial';
                $statusWord = $newStatus === 'paid' ? 'Pelunasan' : 'Cicilan';
                $supplierName = $locked->supplier?->name ?? 'Distributor';
                $spInfo = $locked->purchaseOrder ? " / SP #{$locked->purchaseOrder->sp_number}" : '';

                // Otomatis mencatat Pengeluaran di menu Keuangan & Arus Kas
                $finTrx = FinancialTransaction::create([
                    'transaction_number' => FinancialTransaction::generateTransactionNumber(),
                    'type' => 'expense',
                    'category' => 'pembelian_obat',
                    'amount' => $payAmount,
                    'payment_method' => $validated['payment_method'],
                    'transaction_date' => $validated['payment_date'],
                    'reference_number' => ($validated['reference_number'] ?? null) ?: $locked->invoice_number,
                    'description' => "{$statusWord} Hutang Obat PBF ({$supplierName}) - Faktur #{$locked->invoice_number}{$spInfo}" . (!empty($validated['notes']) ? " ({$validated['notes']})" : ''),
                    'user_id' => $request->user()->id,
                ]);

                DebtPayment::create([
                    'payment_number' => DebtPayment::generatePaymentNumber(),
                    'purchase_receiving_id' => $locked->id,
                    'payment_date' => $validated['payment_date'],
                    'amount' => $payAmount,
                    'payment_method' => $validated['payment_method'],
                    'reference_number' => $validated['reference_number'] ?? null,
                    'financial_transaction_id' => $finTrx->id,
                    'notes' => $validated['notes'] ?? null,
                    'paid_by' => $request->user()->id,
                ]);

                $locked->update([
                    'paid_amount' => $newPaid,
                    'remaining_debt' => $newRemaining,
                    'payment_status' => $newStatus,
                ]);
            });

            return redirect()->back()->with('success', 'Pembayaran hutang berhasil disimpan dan otomatis tercatat sebagai Pengeluaran di Keuangan & Arus Kas.');
        } catch (Exception $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function exportPdf(Request $request)
    {
        [$query, $filters] = $this->buildQuery($request);
        $debts = $query->get();
        $pharmacy = PharmacyProfile::getSettings();

        $pdf = Pdf::loadView('reports.debts_pdf', [
            'pharmacy' => $pharmacy,
            'title' => 'Laporan Hutang Dagang Distributor (Berdasarkan Waktu Jatuh Tempo)',
            'debts' => $debts,
            'totalGrand' => (float) $debts->sum('grand_total'),
            'totalPaid' => (float) $debts->sum('paid_amount'),
            'totalRemaining' => (float) $debts->sum('remaining_debt'),
            'generatedAt' => Carbon::now()->translatedFormat('d F Y, H:i:s'),
            'generatedBy' => $request->user()->name,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('laporan-hutang-jatuh-tempo-' . Carbon::now()->format('Ymd_His') . '.pdf');
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        [$query, $filters] = $this->buildQuery($request);
        $debts = $query->get();
        $pharmacy = PharmacyProfile::getSettings();

        $filename = 'laporan-hutang-jatuh-tempo-' . Carbon::now()->format('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($pharmacy, $debts) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [$pharmacy->name ?? 'APOTEK SEHAT']);
            fputcsv($handle, ['LAPORAN HUTANG DISTRIBUTOR BERDASARKAN WAKTU JATUH TEMPO']);
            fputcsv($handle, ['Waktu Ekspor: ' . Carbon::now()->format('d/m/Y H:i:s')]);
            fputcsv($handle, []);

            fputcsv($handle, [
                'No.',
                'Tgl Jatuh Tempo',
                'Status Jatuh Tempo',
                'No. Faktur PBF',
                'No. Surat Pesanan',
                'Distributor / Supplier',
                'Tgl Terima',
                'Total Faktur (Rp)',
                'Sudah Dibayar (Rp)',
                'Sisa Hutang (Rp)',
                'Status Pembayaran',
            ]);

            $no = 1;
            $today = Carbon::today();
            $sumRemaining = 0;

            foreach ($debts as $d) {
                $sumRemaining += (float) $d->remaining_debt;
                if ($d->payment_status === 'paid') {
                    $dueStatus = 'LUNAS';
                } elseif ($d->due_date && $d->due_date->lt($today)) {
                    $dueStatus = 'LEWAT JATUH TEMPO (' . abs($today->diffInDays($d->due_date, false)) . ' hari)';
                } elseif ($d->due_date) {
                    $dueStatus = 'H-' . $today->diffInDays($d->due_date, false);
                } else {
                    $dueStatus = '-';
                }

                fputcsv($handle, [
                    $no++,
                    $d->due_date?->format('d/m/Y') ?? '-',
                    $dueStatus,
                    $d->invoice_number,
                    $d->purchaseOrder?->sp_number ?? '-',
                    $d->supplier?->name ?? '-',
                    $d->receiving_date?->format('d/m/Y') ?? '-',
                    number_format((float) $d->grand_total, 0, ',', '.'),
                    number_format((float) $d->paid_amount, 0, ',', '.'),
                    number_format((float) $d->remaining_debt, 0, ',', '.'),
                    strtoupper($d->payment_status),
                ]);
            }

            fputcsv($handle, []);
            fputcsv($handle, ['', '', '', '', '', '', '', '', 'TOTAL SISA HUTANG', number_format($sumRemaining, 0, ',', '.'), '']);

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }
}
