import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import ReportNavTabs from '@/Components/ReportNavTabs';
import { Head, router } from '@inertiajs/react';
import {
    Boxes,
    Calendar,
    FileSpreadsheet,
    FileText,
    Filter,
    Layers,
    Pill,
    Search,
} from 'lucide-react';
import { useState } from 'react';

export default function OutgoingMedicinesReport({
    title,
    medicineBreakdown,
    logs,
    summary,
    categories,
    filters,
}) {

    const [viewMode, setViewMode] = useState('rekap'); // 'rekap' or 'logs'
    const [period, setPeriod] = useState(filters.period || 'monthly');
    const [date, setDate] = useState(filters.date || '');
    const [month, setMonth] = useState(filters.month || '');
    const [startDate, setStartDate] = useState(filters.start_date || '');
    const [endDate, setEndDate] = useState(filters.end_date || '');
    const [source, setSource] = useState(filters.source || 'all');
    const [unitFilter, setUnitFilter] = useState(filters.unit_filter || 'all');
    const [categoryId, setCategoryId] = useState(filters.category_id || '');
    const [search, setSearch] = useState(filters.search || '');

    const buildParams = (overrides = {}) => {
        const p = {
            period,
            source,
            unit_filter: unitFilter,
            category_id: categoryId || undefined,
            search: search || undefined,
            ...overrides,
        };
        if (p.period === 'daily') p.date = date;
        if (p.period === 'monthly') p.month = month;
        if (p.period === 'custom') {
            p.start_date = startDate;
            p.end_date = endDate;
        }
        return p;
    };

    const applyFilter = (overrides = {}) => {
        router.get(route('reports.outgoing-medicines'), buildParams(overrides), {
            preserveState: true,
        });
    };

    const getExportUrl = (ext) => {
        const params = new URLSearchParams();
        Object.entries(buildParams()).forEach(([k, v]) => {
            if (v !== undefined && v !== null && v !== '') params.append(k, v);
        });
        return route(`reports.outgoing-medicines.export.${ext}`) + '?' + params.toString();
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-2.5 xl:gap-4 w-full min-w-0">
                    <div className="min-w-0 flex-1">
                        <h1 className="text-lg sm:text-xl lg:text-2xl font-black text-slate-900 tracking-tight">
                            Laporan Pengeluaran Obat (Tab, Strip, dan Box)
                        </h1>
                        <p className="mt-0.5 text-xs sm:text-sm text-slate-500 font-medium leading-snug break-words">
                            Rincian kuantitas obat keluar berdasarkan satuan Tablet (Tab), Strip, dan Box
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
            <Head title="Laporan Pengeluaran Obat (Tab, Strip, Box)" />

            {/* Report Module Navigation Tabs */}
            <ReportNavTabs active="outgoing" />

            {/* 4 Prominent Unit Summary Cards: Tab | Strip | Box | Lainnya */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
                <div className="p-4 rounded-2xl bg-white border-2 border-blue-200 shadow-xs">
                    <div className="flex items-center justify-between">
                        <span className="text-[11px] font-extrabold text-blue-700 uppercase">
                            Keluar Satuan TAB
                        </span>
                        <Pill className="h-4 w-4 text-blue-600" />
                    </div>
                    <div className="mt-1 text-2xl font-black text-slate-900">
                        {summary.total_tab} <span className="text-xs font-bold text-slate-500">Tab</span>
                    </div>
                </div>

                <div className="p-4 rounded-2xl bg-white border-2 border-emerald-200 shadow-xs">
                    <div className="flex items-center justify-between">
                        <span className="text-[11px] font-extrabold text-emerald-700 uppercase">
                            Keluar Satuan STRIP
                        </span>
                        <Layers className="h-4 w-4 text-emerald-600" />
                    </div>
                    <div className="mt-1 text-2xl font-black text-slate-900">
                        {summary.total_strip} <span className="text-xs font-bold text-slate-500">Strip</span>
                    </div>
                </div>

                <div className="p-4 rounded-2xl bg-white border-2 border-red-200 shadow-xs">
                    <div className="flex items-center justify-between">
                        <span className="text-[11px] font-extrabold text-red-700 uppercase">
                            Keluar Satuan BOX
                        </span>
                        <Boxes className="h-4 w-4 text-red-600" />
                    </div>
                    <div className="mt-1 text-2xl font-black text-slate-900">
                        {summary.total_box} <span className="text-xs font-bold text-slate-500">Box</span>
                    </div>
                </div>

                <div className="p-4 rounded-2xl bg-white border border-slate-200 shadow-xs">
                    <span className="text-[11px] font-extrabold text-slate-500 uppercase">
                        Satuan Lain (Botol/Tube/dll)
                    </span>
                    <div className="mt-1 text-2xl font-black text-slate-800">
                        {summary.total_other}
                    </div>
                </div>
            </div>

            {/* Quick Unit Filter Pills */}
            <div className="mb-4 flex gap-2 overflow-x-auto pb-1 no-scrollbar">
                {[
                    { id: 'all', label: 'Semua Satuan' },
                    { id: 'tab', label: 'Khusus Tab / Tablet' },
                    { id: 'strip', label: 'Khusus Strip' },
                    { id: 'box', label: 'Khusus Box' },
                    { id: 'other', label: 'Satuan Lainnya' },
                ].map((u) => (
                    <button
                        key={u.id}
                        type="button"
                        onClick={() => {
                            setUnitFilter(u.id);
                            applyFilter({ unit_filter: u.id });
                        }}
                        className={`shrink-0 rounded-xl px-3.5 py-2 text-xs font-extrabold border-2 transition ${
                            unitFilter === u.id
                                ? 'bg-slate-900 text-white border-slate-900'
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                        }`}
                    >
                        {u.label}
                    </button>
                ))}
            </div>

            {/* 2-Tier Filter Bar (Spacious columns, zero w-1/2 cramping) */}
            <div className="mb-6 rounded-2xl bg-white border border-slate-200/90 p-4 shadow-xs">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        applyFilter();
                    }}
                    className="space-y-3"
                >
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                        <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-600">
                            <Filter className="h-4 w-4 text-red-600" />
                            <span>Filter Pengeluaran Obat</span>
                        </div>
                        <div className="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-0.5 text-xs font-medium">
                            {[
                                { id: 'monthly', label: 'Bulanan' },
                                { id: 'daily', label: 'Harian' },
                                { id: 'custom', label: 'Rentang Tanggal' },
                            ].map((p) => (
                                <button
                                    key={p.id}
                                    type="button"
                                    onClick={() => setPeriod(p.id)}
                                    className={`rounded-lg px-3 py-1.5 transition ${
                                        period === p.id
                                            ? 'bg-white font-bold text-red-700 shadow-xs'
                                            : 'text-slate-600 hover:text-slate-900'
                                    }`}
                                >
                                    {p.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end text-xs">
                        {period === 'daily' && (
                            <div>
                                <label className="block font-bold text-slate-600 mb-1">Tanggal</label>
                                <input
                                    type="date"
                                    value={date}
                                    onChange={(e) => setDate(e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5"
                                />
                            </div>
                        )}

                        {period === 'monthly' && (
                            <div>
                                <label className="block font-bold text-slate-600 mb-1">Bulan</label>
                                <input
                                    type="month"
                                    value={month}
                                    onChange={(e) => setMonth(e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5"
                                />
                            </div>
                        )}

                        {period === 'custom' && (
                            <>
                                <div>
                                    <label className="block font-bold text-slate-600 mb-1">Dari Tanggal</label>
                                    <input
                                        type="date"
                                        value={startDate}
                                        onChange={(e) => setStartDate(e.target.value)}
                                        className="w-full rounded-xl border border-slate-300 px-3 py-2.5"
                                    />
                                </div>
                                <div>
                                    <label className="block font-bold text-slate-600 mb-1">Sampai Tanggal</label>
                                    <input
                                        type="date"
                                        value={endDate}
                                        onChange={(e) => setEndDate(e.target.value)}
                                        className="w-full rounded-xl border border-slate-300 px-3 py-2.5"
                                    />
                                </div>
                            </>
                        )}

                        <div>
                            <label className="block font-bold text-slate-600 mb-1">Sumber Pengeluaran</label>
                            <select
                                value={source}
                                onChange={(e) => setSource(e.target.value)}
                                className="w-full rounded-xl border border-slate-300 px-3 py-2.5 font-bold bg-white"
                            >
                                <option value="all">Semua (Kasir POS + Stok Keluar)</option>
                                <option value="sale">Penjualan Kasir / Resep</option>
                                <option value="manual">Mutasi Stok Keluar Manual</option>
                            </select>
                        </div>

                        <div>
                            <label className="block font-bold text-slate-600 mb-1">Kategori Obat</label>
                            <select
                                value={categoryId}
                                onChange={(e) => setCategoryId(e.target.value)}
                                className="w-full rounded-xl border border-slate-300 px-3 py-2.5 font-bold bg-white"
                            >
                                <option value="">Semua Kategori</option>
                                {categories.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="block font-bold text-slate-600 mb-1">Cari Nama / Kode Obat</label>
                            <div className="relative">
                                <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-slate-400 pointer-events-none" />
                                <input
                                    type="text"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Nama / kode obat..."
                                    className="w-full rounded-xl border border-slate-300 pl-8 pr-3 py-2.5"
                                />
                            </div>
                        </div>

                        <div>
                            <button
                                type="submit"
                                className="w-full rounded-xl bg-red-600 px-5 py-2.5 font-extrabold text-white hover:bg-red-700 transition shadow-xs"
                            >
                                Terapkan Filter
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            {/* Sub-view Switcher: Rekap Per Obat vs Log Transaksi */}
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div className="text-xs font-black text-slate-800 flex items-center gap-2">
                    <Calendar className="h-4 w-4 text-red-600" />
                    <span>{title}</span>
                </div>
                <div className="flex gap-1.5">
                    <button
                        type="button"
                        onClick={() => setViewMode('rekap')}
                        className={`rounded-xl px-3 py-1.5 text-xs font-extrabold border ${
                            viewMode === 'rekap'
                                ? 'bg-red-600 text-white border-red-600'
                                : 'bg-white text-slate-700 border-slate-200'
                        }`}
                    >
                        Rekap Per Obat (Tab / Strip / Box)
                    </button>
                    <button
                        type="button"
                        onClick={() => setViewMode('logs')}
                        className={`rounded-xl px-3 py-1.5 text-xs font-extrabold border ${
                            viewMode === 'logs'
                                ? 'bg-red-600 text-white border-red-600'
                                : 'bg-white text-slate-700 border-slate-200'
                        }`}
                    >
                        Riwayat Transaksi Keluar ({logs.length})
                    </button>
                </div>
            </div>

            {viewMode === 'rekap' ? (
                <>
                {/* Mobile Card View Rekap (< 768px) */}
                <div className="grid grid-cols-1 gap-3 md:hidden mb-6">
                    {medicineBreakdown && medicineBreakdown.length > 0 ? (
                        medicineBreakdown.map((row) => (
                            <div key={row.medicine_id} className="p-4 rounded-2xl bg-white border border-slate-200/90 shadow-xs space-y-3">
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <div className="text-sm font-extrabold text-slate-900 break-words">{row.medicine_name}</div>
                                        <div className="text-[11px] font-mono text-slate-500">{row.medicine_code} • {row.category_name}</div>
                                    </div>
                                    <span className="shrink-0 rounded-xl bg-slate-100 px-2.5 py-1 text-[11px] font-black text-slate-800">
                                        Total: {row.total_base_qty} {row.base_unit}
                                    </span>
                                </div>
                                <div className="grid grid-cols-3 gap-2 text-center text-xs">
                                    <div className="rounded-xl bg-blue-50 border border-blue-200 p-2">
                                        <div className="text-[10px] font-bold text-blue-700 uppercase">TAB</div>
                                        <div className="font-black text-blue-900 mt-0.5">{row.qty_tab > 0 ? row.qty_tab : '-'}</div>
                                    </div>
                                    <div className="rounded-xl bg-emerald-50 border border-emerald-200 p-2">
                                        <div className="text-[10px] font-bold text-emerald-700 uppercase">STRIP</div>
                                        <div className="font-black text-emerald-900 mt-0.5">{row.qty_strip > 0 ? row.qty_strip : '-'}</div>
                                    </div>
                                    <div className="rounded-xl bg-red-50 border border-red-200 p-2">
                                        <div className="text-[10px] font-bold text-red-700 uppercase">BOX</div>
                                        <div className="font-black text-red-900 mt-0.5">{row.qty_box > 0 ? row.qty_box : '-'}</div>
                                    </div>
                                </div>
                                {row.qty_other > 0 && (
                                    <div className="text-[11px] text-slate-600 font-semibold">
                                        Satuan Lain: {row.qty_other} ({row.other_unit_labels})
                                    </div>
                                )}
                            </div>
                        ))
                    ) : (
                        <div className="py-12 text-center text-xs text-slate-400 bg-white rounded-2xl border border-slate-200">
                            Belum ada data pengeluaran obat pada filter periode ini.
                        </div>
                    )}
                </div>

                {/* Desktop & Tablet Table Rekap (>= 768px) */}
                <div className="hidden md:block overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs mb-6">
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-left text-xs">
                            <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase text-slate-600">
                                <tr>
                                    <th className="px-4 py-3.5">Kode & Nama Obat</th>
                                    <th className="px-4 py-3.5">Kategori</th>
                                    <th className="px-4 py-3.5 text-center bg-blue-50/70 text-blue-800">
                                        Keluar (TAB)
                                    </th>
                                    <th className="px-4 py-3.5 text-center bg-emerald-50/70 text-emerald-800">
                                        Keluar (STRIP)
                                    </th>
                                    <th className="px-4 py-3.5 text-center bg-red-50/70 text-red-800">
                                        Keluar (BOX)
                                    </th>
                                    <th className="px-4 py-3.5 text-center">Satuan Lain</th>
                                    <th className="px-4 py-3.5 text-right">Total Setara Stok Dasar</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-slate-700">
                                {medicineBreakdown && medicineBreakdown.length > 0 ? (
                                    medicineBreakdown.map((row) => (
                                        <tr key={row.medicine_id} className="hover:bg-slate-50">
                                            <td className="px-4 py-3.5">
                                                <div className="font-extrabold text-slate-900">
                                                    {row.medicine_name}
                                                </div>
                                                <div className="text-[11px] font-mono text-slate-500">
                                                    {row.medicine_code}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3.5 text-slate-600">
                                                {row.category_name}
                                            </td>
                                            <td className="px-4 py-3.5 text-center bg-blue-50/30 font-black text-blue-800">
                                                {row.qty_tab > 0 ? `${row.qty_tab} Tab` : '-'}
                                            </td>
                                            <td className="px-4 py-3.5 text-center bg-emerald-50/30 font-black text-emerald-800">
                                                {row.qty_strip > 0 ? `${row.qty_strip} Strip` : '-'}
                                            </td>
                                            <td className="px-4 py-3.5 text-center bg-red-50/30 font-black text-red-700">
                                                {row.qty_box > 0 ? `${row.qty_box} Box` : '-'}
                                            </td>
                                            <td className="px-4 py-3.5 text-center text-slate-600">
                                                {row.qty_other > 0
                                                    ? `${row.qty_other} (${row.other_unit_labels})`
                                                    : '-'}
                                            </td>
                                            <td className="px-4 py-3.5 text-right font-black text-slate-900">
                                                {row.total_base_qty} {row.base_unit}
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td colSpan="7" className="py-12 text-center text-slate-400">
                                            Belum ada data pengeluaran obat pada filter periode ini.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
                </>
            ) : (
                <>
                {/* Mobile Card View Logs (< 768px) */}
                <div className="grid grid-cols-1 gap-3 md:hidden mb-6">
                    {logs && logs.length > 0 ? (
                        logs.map((log) => (
                            <div key={log.id} className="p-4 rounded-2xl bg-white border border-slate-200/90 shadow-xs space-y-2">
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <div className="text-sm font-extrabold text-slate-900 break-words">
                                            {log.medicine?.name || '-'}
                                        </div>
                                        <div className="text-[11px] font-mono text-slate-500">
                                            Batch: {log.batch_number || '-'}
                                        </div>
                                    </div>
                                    <span className="shrink-0 rounded-xl bg-red-100 px-2.5 py-1 text-xs font-black text-red-800">
                                        {log.resolved_unit_qty} {log.resolved_unit}
                                    </span>
                                </div>
                                <div className="text-xs text-slate-600">{log.notes || '-'}</div>
                                <div className="flex items-center justify-between text-[11px] text-slate-500 pt-1 border-t border-slate-100">
                                    <span>{new Date(log.created_at).toLocaleString('id-ID')}</span>
                                    <span className="font-semibold text-slate-700">{log.user?.name || '-'}</span>
                                </div>
                            </div>
                        ))
                    ) : (
                        <div className="py-12 text-center text-xs text-slate-400 bg-white rounded-2xl border border-slate-200">
                            Tidak ada riwayat pengeluaran obat.
                        </div>
                    )}
                </div>

                {/* Desktop & Tablet Table Logs (>= 768px) */}
                <div className="hidden md:block overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs mb-6">
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-left text-xs">
                            <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase text-slate-600">
                                <tr>
                                    <th className="px-4 py-3.5">Waktu</th>
                                    <th className="px-4 py-3.5">Nama Obat & Batch</th>
                                    <th className="px-4 py-3.5 text-center">Jumlah & Satuan Keluar</th>
                                    <th className="px-4 py-3.5 text-center">Potong Stok Dasar</th>
                                    <th className="px-4 py-3.5">Keterangan / Faktur</th>
                                    <th className="px-4 py-3.5">Petugas</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-slate-700">
                                {logs && logs.length > 0 ? (
                                    logs.map((log) => (
                                        <tr key={log.id} className="hover:bg-slate-50">
                                            <td className="px-4 py-3.5 whitespace-nowrap">
                                                {new Date(log.created_at).toLocaleString('id-ID')}
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <div className="font-extrabold text-slate-900">
                                                    {log.medicine?.name || '-'}
                                                </div>
                                                <div className="text-[11px] font-mono text-slate-500">
                                                    Batch: {log.batch_number || '-'}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3.5 text-center">
                                                <span className="inline-block rounded-xl bg-red-100 px-2.5 py-1 font-black text-red-800">
                                                    {log.resolved_unit_qty} {log.resolved_unit}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3.5 text-center font-bold text-slate-700">
                                                -{log.quantity} {log.medicine?.unit || ''}
                                            </td>
                                            <td className="px-4 py-3.5 text-slate-600">
                                                {log.notes || '-'}
                                            </td>
                                            <td className="px-4 py-3.5 text-slate-600">
                                                {log.user?.name || '-'}
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td colSpan="6" className="py-12 text-center text-slate-400">
                                            Tidak ada riwayat pengeluaran obat.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
                </>
            )}
        </AuthenticatedLayout>
    );
}
