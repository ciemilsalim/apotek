import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Modal from '@/Components/Modal';
import Pagination from '@/Components/Pagination';
import ReportNavTabs from '@/Components/ReportNavTabs';
import { Head, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    Banknote,
    CheckCircle2,
    Clock,
    FileSpreadsheet,
    FileText,
    Filter,
    History,
    Search,
    Wallet,
    X,
} from 'lucide-react';
import { useState } from 'react';

export default function DebtsReport({ debts, suppliers, summary, filters }) {
    const [dueFilter, setDueFilter] = useState(filters.due_filter || 'unpaid_all');
    const [supplierId, setSupplierId] = useState(filters.supplier_id || '');
    const [startDueDate, setStartDueDate] = useState(filters.start_due_date || '');
    const [endDueDate, setEndDueDate] = useState(filters.end_due_date || '');
    const [search, setSearch] = useState(filters.search || '');

    const [payModalOpen, setPayModalOpen] = useState(false);
    const [selectedDebt, setSelectedDebt] = useState(null);
    const [historyModalOpen, setHistoryModalOpen] = useState(false);

    const todayStr = new Date().toISOString().substring(0, 10);

    const payForm = useForm({
        amount: '',
        payment_date: todayStr,
        payment_method: 'transfer',
        reference_number: '',
        notes: '',
    });

    const formatCurrency = (val) =>
        new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            maximumFractionDigits: 0,
        }).format(val || 0);

    const buildParams = (overrides = {}) => ({
        due_filter: dueFilter,
        supplier_id: supplierId || undefined,
        start_due_date: startDueDate || undefined,
        end_due_date: endDueDate || undefined,
        search: search || undefined,
        ...overrides,
    });

    const applyFilter = (overrides = {}) => {
        router.get(route('debts.index'), buildParams(overrides), {
            preserveState: true,
        });
    };

    const getExportUrl = (ext) => {
        const params = new URLSearchParams();
        Object.entries(buildParams()).forEach(([k, v]) => {
            if (v !== undefined && v !== null && v !== '') params.append(k, v);
        });
        return route(`debts.export.${ext}`) + '?' + params.toString();
    };

    const openPayModal = (debt) => {
        setSelectedDebt(debt);
        payForm.clearErrors();
        payForm.setData({
            amount: debt.remaining_debt,
            payment_date: todayStr,
            payment_method: 'transfer',
            reference_number: '',
            notes: '',
        });
        setPayModalOpen(true);
    };

    const submitPay = (e) => {
        e.preventDefault();
        if (!selectedDebt) return;
        payForm.post(route('debts.pay', selectedDebt.id), {
            onSuccess: () => setPayModalOpen(false),
        });
    };

    const renderDueBadge = (d) => {
        if (d.payment_status === 'paid') {
            return (
                <span className="inline-block rounded-xl bg-emerald-100 px-2.5 py-1 text-[10px] font-black text-emerald-800">
                    LUNAS
                </span>
            );
        }
        const diff = d.days_until_due;
        if (diff === null || diff === undefined) {
            return <span className="text-slate-400">-</span>;
        }
        if (diff < 0) {
            return (
                <span className="inline-flex items-center gap-1 rounded-xl bg-rose-100 border border-rose-300 px-2.5 py-1 text-[10px] font-black text-rose-800">
                    <AlertTriangle className="h-3 w-3" />
                    <span>Lewat {Math.abs(diff)} Hari</span>
                </span>
            );
        }
        if (diff <= 7) {
            return (
                <span className="inline-flex items-center gap-1 rounded-xl bg-amber-100 border border-amber-300 px-2.5 py-1 text-[10px] font-black text-amber-900">
                    <Clock className="h-3 w-3" />
                    <span>{diff === 0 ? 'Jatuh Tempo Hari Ini!' : `H-${diff} Hari`}</span>
                </span>
            );
        }
        return (
            <span className="inline-block rounded-xl bg-blue-50 border border-blue-200 px-2.5 py-1 text-[10px] font-bold text-blue-800">
                H-{diff} Hari
            </span>
        );
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-2.5 xl:gap-4 w-full min-w-0">
                    <div className="min-w-0 flex-1">
                        <h1 className="text-lg sm:text-xl lg:text-2xl font-black text-slate-900 tracking-tight">
                            Laporan Hutang (Berdasarkan Waktu Jatuh Tempo)
                        </h1>
                        <p className="mt-0.5 text-xs sm:text-sm text-slate-500 font-medium leading-snug break-words">
                            Monitoring faktur kredit distributor &amp; pelunasan otomatis ke Keuangan &amp; Arus Kas (Khusus Admin)
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 shrink-0">
                        <a
                            href={getExportUrl('pdf')}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:text-red-700 hover:bg-slate-50 shadow-xs"
                        >
                            <FileText className="h-4 w-4 text-red-600 shrink-0" />
                            <span>Cetak PDF</span>
                        </a>
                        <a
                            href={getExportUrl('excel')}
                            className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:text-green-700 hover:bg-slate-50 shadow-xs"
                        >
                            <FileSpreadsheet className="h-4 w-4 text-green-600 shrink-0" />
                            <span>Unduh Excel</span>
                        </a>
                    </div>
                </div>
            }
        >
            <Head title="Laporan Hutang Jatuh Tempo" />

            {/* Report Module Navigation Tabs */}
            <ReportNavTabs active="debts" />

            {/* Summary Cards */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
                <div className="p-4 rounded-2xl bg-white border border-slate-200 shadow-xs">
                    <span className="text-[11px] font-bold text-slate-500 uppercase">
                        Total Sisa Hutang Aktif
                    </span>
                    <div className="mt-1 text-lg sm:text-xl font-black text-slate-900">
                        {formatCurrency(summary.totalRemainingDebt)}
                    </div>
                    <div className="text-[11px] text-slate-500">{summary.activeInvoicesCount} faktur belum lunas</div>
                </div>

                <div className="p-4 rounded-2xl bg-rose-50/70 border-2 border-rose-200 shadow-xs">
                    <span className="text-[11px] font-extrabold text-rose-700 uppercase">
                        Lewat Jatuh Tempo (Overdue)
                    </span>
                    <div className="mt-1 text-lg sm:text-xl font-black text-rose-700">
                        {formatCurrency(summary.overdueAmount)}
                    </div>
                    <div className="text-[11px] text-rose-600 font-bold">{summary.overdueCount} faktur lewat tempo</div>
                </div>

                <div className="p-4 rounded-2xl bg-amber-50/70 border-2 border-amber-200 shadow-xs">
                    <span className="text-[11px] font-extrabold text-amber-800 uppercase">
                        Jatuh Tempo &le; 7 Hari
                    </span>
                    <div className="mt-1 text-lg sm:text-xl font-black text-amber-800">
                        {formatCurrency(summary.dueSoonAmount)}
                    </div>
                    <div className="text-[11px] text-amber-700 font-bold">{summary.dueSoonCount} faktur segera tempo</div>
                </div>

                <div className="p-4 rounded-2xl bg-white border border-slate-200 shadow-xs">
                    <span className="text-[11px] font-bold text-slate-500 uppercase">
                        Total Hutang Sudah Dibayar
                    </span>
                    <div className="mt-1 text-lg sm:text-xl font-black text-emerald-700">
                        {formatCurrency(summary.totalPaidAmount)}
                    </div>
                </div>
            </div>

            {/* Due Status Quick Tabs */}
            <div className="mb-4 flex gap-2 overflow-x-auto pb-1 no-scrollbar">
                {[
                    { id: 'unpaid_all', label: 'Semua Belum Lunas' },
                    { id: 'overdue', label: `Lewat Jatuh Tempo (${summary.overdueCount})` },
                    { id: 'due_soon', label: `Segera Tempo <= 7 Hari (${summary.dueSoonCount})` },
                    { id: 'upcoming', label: 'Belum Jatuh Tempo (> 7 Hari)' },
                    { id: 'paid', label: 'Sudah Lunas' },
                    { id: 'all', label: 'Semua Faktur Kredit' },
                ].map((t) => (
                    <button
                        key={t.id}
                        type="button"
                        onClick={() => {
                            setDueFilter(t.id);
                            applyFilter({ due_filter: t.id });
                        }}
                        className={`shrink-0 rounded-xl px-3.5 py-2 text-xs font-extrabold border-2 transition ${
                            dueFilter === t.id
                                ? 'bg-red-600 text-white border-red-600 shadow-xs'
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                        }`}
                    >
                        {t.label}
                    </button>
                ))}
            </div>

            {/* Filter Bar */}
            <div className="mb-6 rounded-2xl bg-white border border-slate-200/90 p-4 shadow-xs">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        applyFilter();
                    }}
                    className="space-y-3"
                >
                    <div className="flex items-center gap-2 border-b border-slate-100 pb-2.5 text-xs font-bold uppercase tracking-wider text-slate-600">
                        <Filter className="h-4 w-4 text-red-600" />
                        <span>Filter Waktu Jatuh Tempo &amp; Distributor</span>
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end text-xs">
                        <div>
                            <label className="block font-bold text-slate-600 mb-1">Distributor (PBF)</label>
                            <select
                                value={supplierId}
                                onChange={(e) => setSupplierId(e.target.value)}
                                className="w-full rounded-xl border border-slate-300 px-3 py-2.5 font-bold bg-white"
                            >
                                <option value="">Semua Distributor</option>
                                {suppliers.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <label className="block font-bold text-slate-600 mb-1">Jatuh Tempo Dari</label>
                            <input
                                type="date"
                                value={startDueDate}
                                onChange={(e) => setStartDueDate(e.target.value)}
                                className="w-full rounded-xl border border-slate-300 px-3 py-2.5"
                            />
                        </div>
                        <div>
                            <label className="block font-bold text-slate-600 mb-1">Jatuh Tempo Sampai</label>
                            <input
                                type="date"
                                value={endDueDate}
                                onChange={(e) => setEndDueDate(e.target.value)}
                                className="w-full rounded-xl border border-slate-300 px-3 py-2.5"
                            />
                        </div>
                        <div>
                            <label className="block font-bold text-slate-600 mb-1">Cari No. Faktur / SP</label>
                            <div className="relative">
                                <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-slate-400 pointer-events-none" />
                                <input
                                    type="text"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="No. Faktur / SP..."
                                    className="w-full rounded-xl border border-slate-300 pl-8 pr-3 py-2.5"
                                />
                            </div>
                        </div>
                        <div>
                            <button
                                type="submit"
                                className="w-full rounded-xl bg-red-600 px-5 py-2.5 font-extrabold text-white hover:bg-red-700 transition shadow-xs"
                            >
                                Filter Jatuh Tempo
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            {/* Mobile Card View (< 768px) */}
            <div className="grid grid-cols-1 gap-3 md:hidden mb-6">
                {debts.data && debts.data.length > 0 ? (
                    debts.data.map((d) => (
                        <div key={d.id} className="p-4 rounded-2xl bg-white border border-slate-200/90 shadow-xs space-y-3">
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <div className="text-sm font-black text-slate-900 break-all">
                                        Faktur: {d.invoice_number}
                                    </div>
                                    <div className="text-xs font-bold text-slate-700 mt-0.5">
                                        {d.supplier?.name || '-'}
                                    </div>
                                    <div className="text-[11px] font-mono text-slate-500">
                                        Tempo: {d.due_date ? new Date(d.due_date).toLocaleDateString('id-ID') : '-'}
                                    </div>
                                </div>
                                <div className="shrink-0">{renderDueBadge(d)}</div>
                            </div>

                            <div className="rounded-xl bg-slate-50 border border-slate-100 p-3 text-xs space-y-1">
                                <div className="flex justify-between">
                                    <span className="text-slate-500">Total Faktur:</span>
                                    <span className="font-semibold text-slate-800">{formatCurrency(d.grand_total)}</span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-slate-500">Sudah Dibayar:</span>
                                    <span className="font-bold text-emerald-700">{formatCurrency(d.paid_amount)}</span>
                                </div>
                                <div className="flex justify-between border-t border-slate-200 pt-1">
                                    <span className="font-bold text-slate-700">Sisa Hutang:</span>
                                    <span className="font-black text-rose-700">{formatCurrency(d.remaining_debt)}</span>
                                </div>
                            </div>

                            <div className="flex items-center gap-2 pt-0.5">
                                {d.debt_payments?.length > 0 && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setSelectedDebt(d);
                                            setHistoryModalOpen(true);
                                        }}
                                        className="inline-flex items-center justify-center gap-1 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700"
                                    >
                                        <History className="h-3.5 w-3.5" />
                                        <span>Riwayat ({d.debt_payments.length})</span>
                                    </button>
                                )}
                                {d.payment_status !== 'paid' && (
                                    <button
                                        type="button"
                                        onClick={() => openPayModal(d)}
                                        className="flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl bg-emerald-600 py-2.5 text-xs font-extrabold text-white"
                                    >
                                        <Banknote className="h-4 w-4" />
                                        <span>Bayar / Lunasi</span>
                                    </button>
                                )}
                            </div>
                        </div>
                    ))
                ) : (
                    <div className="py-12 text-center text-xs text-slate-400 bg-white rounded-2xl border border-slate-200">
                        Tidak ada faktur hutang pada filter jatuh tempo ini.
                    </div>
                )}
                <div className="rounded-2xl border border-slate-200 overflow-hidden">
                    <Pagination
                        links={debts.links}
                        from={debts.from}
                        to={debts.to}
                        total={debts.total}
                        label="faktur hutang"
                    />
                </div>
            </div>

            {/* Desktop & Tablet Debts Table (>= 768px) */}
            <div className="hidden md:block overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs mb-6">
                <div className="overflow-x-auto">
                    <table className="min-w-full text-left text-xs">
                        <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase text-slate-600">
                            <tr>
                                <th className="px-4 py-3.5">Tgl Jatuh Tempo</th>
                                <th className="px-4 py-3.5 text-center">Umur / Status Tempo</th>
                                <th className="px-4 py-3.5">No. Faktur & SP</th>
                                <th className="px-4 py-3.5">Distributor (PBF)</th>
                                <th className="px-4 py-3.5 text-right">Total Faktur</th>
                                <th className="px-4 py-3.5 text-right">Terbayar</th>
                                <th className="px-4 py-3.5 text-right">Sisa Hutang</th>
                                <th className="px-4 py-3.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 text-slate-700">
                            {debts.data && debts.data.length > 0 ? (
                                debts.data.map((d) => (
                                    <tr key={d.id} className="hover:bg-slate-50">
                                        <td className="px-4 py-3.5 font-black text-slate-900 whitespace-nowrap">
                                            {d.due_date
                                                ? new Date(d.due_date).toLocaleDateString('id-ID')
                                                : '-'}
                                        </td>
                                        <td className="px-4 py-3.5 text-center whitespace-nowrap">
                                            {renderDueBadge(d)}
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <div className="font-bold text-slate-900">
                                                {d.invoice_number}
                                            </div>
                                            <div className="text-[11px] font-mono text-slate-500">
                                                SP: {d.purchase_order?.sp_number || '-'} • Terima:{' '}
                                                {d.receiving_date
                                                    ? new Date(d.receiving_date).toLocaleDateString('id-ID')
                                                    : '-'}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3.5 font-bold text-slate-800">
                                            {d.supplier?.name || '-'}
                                        </td>
                                        <td className="px-4 py-3.5 text-right font-semibold">
                                            {formatCurrency(d.grand_total)}
                                        </td>
                                        <td className="px-4 py-3.5 text-right text-emerald-700 font-bold">
                                            {formatCurrency(d.paid_amount)}
                                        </td>
                                        <td className="px-4 py-3.5 text-right font-black text-rose-700">
                                            {formatCurrency(d.remaining_debt)}
                                        </td>
                                        <td className="px-4 py-3.5 text-right whitespace-nowrap">
                                            <div className="flex items-center justify-end gap-1.5">
                                                {d.debt_payments?.length > 0 && (
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            setSelectedDebt(d);
                                                            setHistoryModalOpen(true);
                                                        }}
                                                        className="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50"
                                                    >
                                                        <History className="h-3.5 w-3.5" />
                                                        <span>Riwayat ({d.debt_payments.length})</span>
                                                    </button>
                                                )}
                                                {d.payment_status !== 'paid' && (
                                                    <button
                                                        type="button"
                                                        onClick={() => openPayModal(d)}
                                                        className="inline-flex items-center gap-1 rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-extrabold text-white hover:bg-emerald-700 shadow-2xs"
                                                    >
                                                        <Banknote className="h-3.5 w-3.5" />
                                                        <span>Bayar / Lunasi</span>
                                                    </button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            ) : (
                                <tr>
                                    <td colSpan="8" className="py-12 text-center text-slate-400">
                                        Tidak ada faktur hutang pada filter jatuh tempo ini.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
                <Pagination
                    links={debts.links}
                    from={debts.from}
                    to={debts.to}
                    total={debts.total}
                    label="faktur hutang"
                />
            </div>

            {/* Modal Pembayaran / Pelunasan Hutang */}
            <Modal show={payModalOpen} onClose={() => setPayModalOpen(false)} maxWidth="md">
                <form onSubmit={submitPay}>
                    <div className="p-5 border-b border-slate-200 flex items-center justify-between">
                        <div>
                            <h2 className="text-base font-extrabold text-slate-900">
                                Bayar / Lunasi Hutang Faktur PBF
                            </h2>
                            <p className="text-xs text-slate-500">
                                Faktur #{selectedDebt?.invoice_number} • {selectedDebt?.supplier?.name}
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setPayModalOpen(false)}
                            className="rounded-lg p-1 text-slate-400 hover:bg-slate-100"
                        >
                            <X className="h-5 w-5" />
                        </button>
                    </div>

                    <div className="p-5 space-y-4 text-xs">
                        <div className="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 flex items-center gap-2.5 text-emerald-900">
                            <Wallet className="h-5 w-5 text-emerald-600 shrink-0" />
                            <div className="text-[11px] font-semibold">
                                Pembayaran ini akan <strong>otomatis dicatat sebagai Pengeluaran (Pembelian Obat PBF)</strong> pada menu <strong>Keuangan & Arus Kas</strong>.
                            </div>
                        </div>

                        <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 flex justify-between">
                            <span className="font-bold text-slate-600">Sisa Hutang Saat Ini:</span>
                            <span className="font-black text-sm text-rose-700">
                                {formatCurrency(selectedDebt?.remaining_debt)}
                            </span>
                        </div>

                        <div>
                            <div className="flex items-center justify-between mb-1">
                                <label className="font-bold text-slate-700">
                                    Nominal Pembayaran (Rp) *
                                </label>
                                <button
                                    type="button"
                                    onClick={() => payForm.setData('amount', selectedDebt?.remaining_debt || 0)}
                                    className="text-[11px] font-extrabold text-emerald-700 hover:underline"
                                >
                                    Isi Pelunasan Penuh
                                </button>
                            </div>
                            <input
                                type="number"
                                min="1"
                                max={selectedDebt?.remaining_debt || undefined}
                                step="0.01"
                                value={payForm.data.amount}
                                onChange={(e) => payForm.setData('amount', e.target.value)}
                                className="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-base font-black text-slate-900"
                                required
                            />
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="block font-bold text-slate-700 mb-1">
                                    Tanggal Bayar *
                                </label>
                                <input
                                    type="date"
                                    value={payForm.data.payment_date}
                                    onChange={(e) => payForm.setData('payment_date', e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold"
                                    required
                                />
                            </div>
                            <div>
                                <label className="block font-bold text-slate-700 mb-1">
                                    Metode Pembayaran *
                                </label>
                                <select
                                    value={payForm.data.payment_method}
                                    onChange={(e) => payForm.setData('payment_method', e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold bg-white"
                                >
                                    <option value="transfer">Transfer Bank</option>
                                    <option value="cash">Kas Tunai</option>
                                    <option value="qris">QRIS</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label className="block font-bold text-slate-700 mb-1">
                                No. Bukti Transfer / Referensi
                            </label>
                            <input
                                type="text"
                                value={payForm.data.reference_number}
                                onChange={(e) => payForm.setData('reference_number', e.target.value)}
                                placeholder="Contoh: TRF-BCA-99281"
                                className="w-full rounded-xl border border-slate-300 px-3 py-2"
                            />
                        </div>

                        <div>
                            <label className="block font-bold text-slate-700 mb-1">
                                Catatan Pembayaran
                            </label>
                            <input
                                type="text"
                                value={payForm.data.notes}
                                onChange={(e) => payForm.setData('notes', e.target.value)}
                                placeholder="Cicilan ke-1 / Pelunasan faktur..."
                                className="w-full rounded-xl border border-slate-300 px-3 py-2"
                            />
                        </div>
                    </div>

                    <div className="p-4 border-t border-slate-200 bg-slate-50 flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => setPayModalOpen(false)}
                            className="rounded-xl px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-200"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={payForm.processing}
                            className="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-5 py-2.5 text-xs font-extrabold text-white hover:bg-emerald-700 disabled:opacity-50"
                        >
                            <CheckCircle2 className="h-4 w-4" />
                            <span>{payForm.processing ? 'Memproses...' : 'Simpan & Catat ke Buku Kas'}</span>
                        </button>
                    </div>
                </form>
            </Modal>

            {/* Modal Riwayat Pembayaran Faktur */}
            <Modal show={historyModalOpen} onClose={() => setHistoryModalOpen(false)} maxWidth="md">
                <div className="p-5 border-b border-slate-200 flex items-center justify-between">
                    <h3 className="text-base font-extrabold text-slate-900">
                        Riwayat Pembayaran Faktur #{selectedDebt?.invoice_number}
                    </h3>
                    <button
                        type="button"
                        onClick={() => setHistoryModalOpen(false)}
                        className="rounded-lg p-1 text-slate-400 hover:bg-slate-100"
                    >
                        <X className="h-5 w-5" />
                    </button>
                </div>
                <div className="p-5 space-y-2.5 text-xs">
                    {selectedDebt?.debt_payments?.map((p) => (
                        <div key={p.id} className="p-3 rounded-xl border border-slate-200 bg-slate-50 flex justify-between items-center">
                            <div>
                                <div className="font-black text-slate-900">
                                    {formatCurrency(p.amount)} ({p.payment_method.toUpperCase()})
                                </div>
                                <div className="text-[11px] text-slate-500">
                                    {p.payment_date ? new Date(p.payment_date).toLocaleDateString('id-ID') : '-'} • Oleh: {p.payer?.name || '-'}
                                </div>
                                {p.financial_transaction && (
                                    <div className="text-[10px] font-mono text-emerald-700 font-bold">
                                        Buku Kas: #{p.financial_transaction.transaction_number}
                                    </div>
                                )}
                            </div>
                            <span className="font-mono text-[11px] text-slate-500">{p.payment_number}</span>
                        </div>
                    ))}
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
