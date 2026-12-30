import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Calendar,
    FileSpreadsheet,
    FileText,
    PackageCheck,
    Search,
} from 'lucide-react';
import { useState } from 'react';

export default function IncomingMedicinesReport({
    title,
    items,
    suppliers,
    filters,
    summary,
}) {
    const { auth } = usePage().props;
    const isAdmin = auth?.user?.role === 'admin';

    const [period, setPeriod] = useState(filters.period || 'monthly');
    const [date, setDate] = useState(filters.date || '');
    const [month, setMonth] = useState(filters.month || '');
    const [startDate, setStartDate] = useState(filters.start_date || '');
    const [endDate, setEndDate] = useState(filters.end_date || '');
    const [spType, setSpType] = useState(filters.sp_type || 'all');
    const [supplierId, setSupplierId] = useState(filters.supplier_id || '');
    const [search, setSearch] = useState(filters.search || '');

    const formatCurrency = (val) =>
        new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            maximumFractionDigits: 0,
        }).format(val || 0);

    const buildParams = (overrides = {}) => {
        const p = {
            period,
            sp_type: spType,
            supplier_id: supplierId || undefined,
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
        router.get(route('reports.incoming-medicines'), buildParams(overrides), {
            preserveState: true,
        });
    };

    const getExportUrl = (ext) => {
        const params = new URLSearchParams();
        const raw = buildParams();
        Object.entries(raw).forEach(([k, v]) => {
            if (v !== undefined && v !== null && v !== '') params.append(k, v);
        });
        return route(`reports.incoming-medicines.export.${ext}`) + '?' + params.toString();
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 w-full">
                    <div>
                        <h1 className="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">
                            Laporan Pemasukan Obat (Sesuai Surat Pesanan)
                        </h1>
                        <p className="text-xs sm:text-sm text-slate-500 font-medium">
                            Data obat masuk berdasarkan penerimaan distributor & jenis SP (OOT, Prekursor, Biasa)
                        </p>
                    </div>
                    <div className="flex items-center gap-2 shrink-0">
                        <a
                            href={getExportUrl('pdf')}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:text-red-700 hover:bg-slate-50 shadow-xs"
                        >
                            <FileText className="h-4 w-4 text-red-600" />
                            <span>Cetak PDF</span>
                        </a>
                        <a
                            href={getExportUrl('excel')}
                            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:text-green-700 hover:bg-slate-50 shadow-xs"
                        >
                            <FileSpreadsheet className="h-4 w-4 text-green-600" />
                            <span>Unduh Excel</span>
                        </a>
                    </div>
                </div>
            }
        >
            <Head title="Laporan Pemasukan Obat" />

            {/* Report Module Navigation Tabs */}
            <div className="mb-4 flex overflow-x-auto border-b border-slate-200 bg-white px-4 pt-2 rounded-t-xl shadow-xs no-scrollbar">
                <Link
                    href={route('reports.index')}
                    className="shrink-0 border-b-2 border-transparent px-3.5 py-2.5 text-xs font-bold text-slate-500 hover:text-slate-800"
                >
                    Laporan Penjualan
                </Link>
                <Link
                    href={route('reports.incoming-medicines')}
                    className="shrink-0 border-b-2 border-red-600 px-3.5 py-2.5 text-xs font-bold text-red-700"
                >
                    Laporan Pemasukan Obat (SP)
                </Link>
                <Link
                    href={route('reports.outgoing-medicines')}
                    className="shrink-0 border-b-2 border-transparent px-3.5 py-2.5 text-xs font-bold text-slate-500 hover:text-slate-800"
                >
                    Pengeluaran (Tab/Strip/Box)
                </Link>
                <Link
                    href={route('reports.profit-loss')}
                    className="shrink-0 border-b-2 border-transparent px-3.5 py-2.5 text-xs font-bold text-slate-500 hover:text-slate-800"
                >
                    Laba Rugi
                </Link>
                {isAdmin && (
                    <Link
                        href={route('debts.index')}
                        className="shrink-0 border-b-2 border-transparent px-3.5 py-2.5 text-xs font-bold text-slate-500 hover:text-slate-800"
                    >
                        Laporan Hutang Jatuh Tempo
                    </Link>
                )}
            </div>

            {/* Pemisah Jenis SP Tabs */}
            <div className="mb-4 flex flex-wrap gap-2">
                {[
                    { id: 'all', label: `Semua SP (${summary.totalItemsCount})` },
                    { id: 'biasa', label: `SP Biasa (${summary.bySpType?.biasa || 0})` },
                    { id: 'prekursor', label: `SP Prekursor (${summary.bySpType?.prekursor || 0})` },
                    { id: 'oot', label: `SP OOT (${summary.bySpType?.oot || 0})` },
                ].map((t) => (
                    <button
                        key={t.id}
                        type="button"
                        onClick={() => {
                            setSpType(t.id);
                            applyFilter({ sp_type: t.id });
                        }}
                        className={`rounded-xl px-4 py-2 text-xs font-extrabold border-2 transition ${
                            spType === t.id
                                ? 'bg-red-600 text-white border-red-600'
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                        }`}
                    >
                        {t.label}
                    </button>
                ))}
            </div>

            {/* Filter Form */}
            <div className="mb-6 rounded-2xl bg-white border border-slate-200 p-4 shadow-xs">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        applyFilter();
                    }}
                    className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end text-xs"
                >
                    <div>
                        <label className="block font-bold text-slate-600 mb-1">Periode</label>
                        <select
                            value={period}
                            onChange={(e) => setPeriod(e.target.value)}
                            className="w-full rounded-xl border border-slate-300 px-3 py-2.5 font-bold bg-white"
                        >
                            <option value="daily">Harian</option>
                            <option value="monthly">Bulanan</option>
                            <option value="custom">Rentang Tanggal</option>
                        </select>
                    </div>

                    {period === 'daily' && (
                        <div>
                            <label className="block font-bold text-slate-600 mb-1">Tanggal</label>
                            <input
                                type="date"
                                value={date}
                                onChange={(e) => setDate(e.target.value)}
                                className="w-full rounded-xl border border-slate-300 px-3 py-2.5 font-semibold"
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
                                className="w-full rounded-xl border border-slate-300 px-3 py-2.5 font-semibold"
                            />
                        </div>
                    )}

                    {period === 'custom' && (
                        <>
                            <div>
                                <label className="block font-bold text-slate-600 mb-1">Dari</label>
                                <input
                                    type="date"
                                    value={startDate}
                                    onChange={(e) => setStartDate(e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2.5"
                                />
                            </div>
                            <div>
                                <label className="block font-bold text-slate-600 mb-1">Sampai</label>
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
                        <label className="block font-bold text-slate-600 mb-1">Cari SP / Faktur / Obat</label>
                        <div className="relative">
                            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-slate-400" />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="No. SP / Faktur / Obat..."
                                className="w-full rounded-xl border border-slate-300 pl-8 pr-3 py-2.5"
                            />
                        </div>
                    </div>

                    <div>
                        <button
                            type="submit"
                            className="w-full rounded-xl bg-red-600 px-5 py-2.5 font-extrabold text-white hover:bg-red-700"
                        >
                            Terapkan Filter
                        </button>
                    </div>
                </form>
            </div>

            {/* Summary Cards */}
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
                <div className="p-4 rounded-2xl bg-white border border-slate-200 shadow-xs">
                    <span className="text-[11px] font-bold text-slate-500 uppercase">Total Nilai Obat Masuk</span>
                    <div className="mt-1 text-lg sm:text-xl font-black text-emerald-700">
                        {formatCurrency(summary.totalPurchaseValue)}
                    </div>
                </div>
                <div className="p-4 rounded-2xl bg-white border border-slate-200 shadow-xs">
                    <span className="text-[11px] font-bold text-slate-500 uppercase">Dokumen Faktur PBF</span>
                    <div className="mt-1 text-lg sm:text-xl font-black text-slate-900">
                        {summary.uniqueInvoices} Faktur
                    </div>
                </div>
                <div className="p-4 rounded-2xl bg-white border border-slate-200 shadow-xs">
                    <span className="text-[11px] font-bold text-slate-500 uppercase">Total Kemasan Masuk</span>
                    <div className="mt-1 text-lg sm:text-xl font-black text-blue-700">
                        {summary.totalPackagesReceived} Kemasan
                    </div>
                </div>
                <div className="p-4 rounded-2xl bg-white border border-slate-200 shadow-xs">
                    <span className="text-[11px] font-bold text-slate-500 uppercase">Pemisahan Jenis SP</span>
                    <div className="mt-1 text-xs font-extrabold text-slate-700">
                        Biasa: {summary.bySpType?.biasa || 0} • Prekursor: {summary.bySpType?.prekursor || 0} • OOT: {summary.bySpType?.oot || 0}
                    </div>
                </div>
            </div>

            <div className="mb-3 text-xs font-black text-slate-800 flex items-center gap-2">
                <Calendar className="h-4 w-4 text-red-600" />
                <span>{title}</span>
            </div>

            {/* Table */}
            <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs mb-6">
                <div className="overflow-x-auto">
                    <table className="min-w-full text-left text-xs">
                        <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase text-slate-600">
                            <tr>
                                <th className="px-4 py-3.5">Tgl Terima</th>
                                <th className="px-4 py-3.5">No. Surat Pesanan & Jenis</th>
                                <th className="px-4 py-3.5">No. Faktur & Distributor</th>
                                <th className="px-4 py-3.5">Nama Obat & Batch</th>
                                <th className="px-4 py-3.5 text-center">Qty SP / Masuk</th>
                                <th className="px-4 py-3.5 text-right">Harga Beli</th>
                                <th className="px-4 py-3.5 text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 text-slate-700">
                            {items.data && items.data.length > 0 ? (
                                items.data.map((it) => {
                                    const rcv = it.purchase_receiving;
                                    const po = rcv?.purchase_order;
                                    const spKind = (rcv?.sp_type || 'biasa').toUpperCase();

                                    return (
                                        <tr key={it.id} className="hover:bg-slate-50">
                                            <td className="px-4 py-3.5 whitespace-nowrap">
                                                {rcv?.receiving_date
                                                    ? new Date(rcv.receiving_date).toLocaleDateString('id-ID')
                                                    : '-'}
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <div className="font-mono font-black text-slate-900">
                                                    {po?.sp_number || '-'}
                                                </div>
                                                <span className="inline-block mt-0.5 rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-extrabold text-slate-700">
                                                    SP {spKind}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <div className="font-bold text-slate-900">
                                                    {rcv?.invoice_number || '-'}
                                                </div>
                                                <div className="text-[11px] text-slate-500">
                                                    {rcv?.supplier?.name || '-'}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <div className="font-extrabold text-slate-900">
                                                    {it.medicine?.name || '-'}
                                                </div>
                                                <div className="text-[11px] font-mono text-slate-500">
                                                    Batch: {it.batch_number} • ED:{' '}
                                                    {it.expiry_date
                                                        ? new Date(it.expiry_date).toLocaleDateString('id-ID')
                                                        : '-'}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3.5 text-center">
                                                <span className="font-black text-emerald-700">
                                                    {it.quantity_received} {it.unit_name}
                                                </span>
                                                {it.purchase_order_item && (
                                                    <div className="text-[10px] text-slate-400">
                                                        SP: {it.purchase_order_item.quantity_ordered} {it.purchase_order_item.unit_name}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5 text-right font-mono">
                                                {formatCurrency(it.buy_price)}
                                            </td>
                                            <td className="px-4 py-3.5 text-right font-black text-slate-900">
                                                {formatCurrency(it.subtotal)}
                                            </td>
                                        </tr>
                                    );
                                })
                            ) : (
                                <tr>
                                    <td colSpan="7" className="py-12 text-center text-slate-400">
                                        <PackageCheck className="mx-auto h-8 w-8 text-slate-300 mb-2" />
                                        Belum ada data pemasukan obat dari distributor pada filter ini.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
                {items.links && items.links.length > 3 && (
                    <div className="flex items-center justify-between border-t border-slate-100 px-5 py-3 text-xs">
                        <div className="text-slate-500">
                            Menampilkan {items.from || 0} - {items.to || 0} dari {items.total} item obat masuk
                        </div>
                        <div className="flex gap-1">
                            {items.links.map((link, idx) => (
                                <button
                                    key={idx}
                                    type="button"
                                    disabled={!link.url}
                                    onClick={() => link.url && router.visit(link.url)}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                    className={`rounded-lg px-2.5 py-1 ${
                                        link.active
                                            ? 'bg-red-600 text-white font-bold'
                                            : link.url
                                            ? 'text-slate-600 hover:bg-slate-100'
                                            : 'text-slate-300 cursor-not-allowed'
                                    }`}
                                />
                            ))}
                        </div>
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
