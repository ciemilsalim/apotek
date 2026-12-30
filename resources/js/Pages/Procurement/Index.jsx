import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Modal from '@/Components/Modal';
import Pagination from '@/Components/Pagination';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    CheckCircle2,
    ClipboardCheck,
    FilePlus2,
    FileText,
    PackageCheck,
    Plus,
    Printer,
    Search,
    ShieldAlert,
    Trash2,
    Truck,
    X,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';

const SP_BADGES = {
    biasa: {
        label: 'SP Biasa (Reguler)',
        short: 'BIASA',
        cls: 'bg-blue-100 text-blue-800 border-blue-200',
    },
    prekursor: {
        label: 'SP Prekursor',
        short: 'PREKURSOR',
        cls: 'bg-amber-100 text-amber-900 border-amber-300',
    },
    oot: {
        label: 'SP OOT (Obat-Obat Tertentu)',
        short: 'OOT',
        cls: 'bg-purple-100 text-purple-900 border-purple-300',
    },
};

export default function ProcurementIndex({
    orders,
    receivings,
    openOrders,
    suppliers,
    medicines,
    summary,
    filters,
}) {
    const [tab, setTab] = useState(filters.tab || 'orders');
    const [spType, setSpType] = useState(filters.sp_type || 'all');
    const [supplierId, setSupplierId] = useState(filters.supplier_id || '');
    const [search, setSearch] = useState(filters.search || '');

    const [orderModalOpen, setOrderModalOpen] = useState(false);
    const [receiveModalOpen, setReceiveModalOpen] = useState(false);

    const todayStr = new Date().toISOString().substring(0, 10);
    const defaultExpStr = (() => {
        const d = new Date();
        d.setFullYear(d.getFullYear() + 2);
        return d.toISOString().substring(0, 10);
    })();

    // Form Tahap 1: Buat Surat Pesanan (SP)
    const orderForm = useForm({
        sp_type: 'biasa',
        sp_number: summary?.next_sp_numbers?.biasa || '',
        sp_date: todayStr,
        supplier_id: suppliers[0]?.id || '',
        notes: '',
        items: [
            {
                medicine_id: medicines[0]?.id || '',
                unit_name: medicines[0]?.unit || 'Box',
                quantity_ordered: 1,
                estimated_buy_price: medicines[0]?.buy_price || 0,
                notes: '',
            },
        ],
    });

    // Form Tahap 2: Terima Barang dari SP
    const receiveForm = useForm({
        purchase_order_id: '',
        invoice_number: '',
        receiving_date: todayStr,
        payment_type: 'credit',
        payment_method: 'transfer',
        due_date: '',
        discount_amount: 0,
        tax_amount: 0,
        notes: '',
        items: [],
    });

    const formatCurrency = (val) =>
        new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            maximumFractionDigits: 0,
        }).format(val || 0);

    const applyFilter = (overrides = {}) => {
        const next = {
            tab,
            sp_type: spType,
            supplier_id: supplierId,
            search,
            ...overrides,
        };
        router.get(route('procurement.index'), next, { preserveState: true });
    };

    const openCreateOrderModal = (presetSpType = null) => {
        const chosenType = presetSpType && presetSpType !== 'all' ? presetSpType : (spType !== 'all' ? spType : 'biasa');
        const firstMed = medicines.find((m) => (m.sp_category || 'biasa') === chosenType) || medicines[0];
        orderForm.clearErrors();
        orderForm.setData({
            sp_type: chosenType,
            sp_number: summary?.next_sp_numbers?.[chosenType] || '',
            sp_date: todayStr,
            supplier_id: suppliers[0]?.id || '',
            notes: '',
            items: firstMed
                ? [
                      {
                          medicine_id: firstMed.id,
                          unit_name: firstMed.unit || 'Box',
                          quantity_ordered: 1,
                          estimated_buy_price: firstMed.buy_price || 0,
                          notes: '',
                      },
                  ]
                : [],
        });
        setOrderModalOpen(true);
    };

    const handleSpTypeSelectInModal = (newType) => {
        orderForm.setData((prev) => ({
            ...prev,
            sp_type: newType,
            sp_number: summary?.next_sp_numbers?.[newType] || '',
        }));
    };

    const addOrderItemRow = () => {
        const firstMed =
            medicines.find((m) => (m.sp_category || 'biasa') === orderForm.data.sp_type) ||
            medicines[0];
        if (!firstMed) return;
        orderForm.setData('items', [
            ...orderForm.data.items,
            {
                medicine_id: firstMed.id,
                unit_name: firstMed.unit || 'Box',
                quantity_ordered: 1,
                estimated_buy_price: firstMed.buy_price || 0,
                notes: '',
            },
        ]);
    };

    const updateOrderItemRow = (idx, field, value) => {
        const next = [...orderForm.data.items];
        next[idx] = { ...next[idx], [field]: value };

        if (field === 'medicine_id') {
            const med = medicines.find((m) => String(m.id) === String(value));
            if (med) {
                const defaultUnit = med.available_units?.[0] || {
                    unit_name: med.unit,
                    buy_price: med.buy_price,
                };
                next[idx].unit_name = defaultUnit.unit_name;
                next[idx].estimated_buy_price = defaultUnit.buy_price || med.buy_price || 0;
            }
        } else if (field === 'unit_name') {
            const med = medicines.find((m) => String(m.id) === String(next[idx].medicine_id));
            const foundUnit = med?.available_units?.find(
                (u) => u.unit_name.toLowerCase() === String(value).toLowerCase(),
            );
            if (foundUnit) {
                next[idx].estimated_buy_price = foundUnit.buy_price || 0;
            }
        }

        orderForm.setData('items', next);
    };

    const removeOrderItemRow = (idx) => {
        if (orderForm.data.items.length <= 1) return;
        orderForm.setData(
            'items',
            orderForm.data.items.filter((_, i) => i !== idx),
        );
    };

    const submitOrder = (e) => {
        e.preventDefault();
        orderForm.post(route('procurement.orders.store'), {
            onSuccess: () => setOrderModalOpen(false),
        });
    };

    // Tahap 2: Populate Receive Modal from selected SP
    const populateReceivingFromOrder = (po) => {
        if (!po) return;
        const termDays = po.supplier?.default_term_days ?? 30;
        const due = new Date();
        due.setDate(due.getDate() + termDays);
        const dueStr = due.toISOString().substring(0, 10);

        const mappedItems = (po.items || [])
            .map((it) => {
                const remaining = Math.max(0, (it.quantity_ordered || 0) - (it.quantity_received || 0));
                if (remaining <= 0) return null;
                const cleanCode = (it.medicine?.code || 'MED')
                    .replace(/[^A-Za-z0-9]/g, '')
                    .substring(0, 4)
                    .toUpperCase();
                return {
                    purchase_order_item_id: it.id,
                    medicine_id: it.medicine_id,
                    medicine_name: it.medicine?.name || 'Obat',
                    unit_name: it.unit_name,
                    quantity_ordered: it.quantity_ordered,
                    quantity_received: remaining,
                    buy_price: it.estimated_buy_price || 0,
                    discount_percent: 0,
                    batch_number: `B-${cleanCode}-${new Date().getFullYear().toString().slice(-2)}${String(new Date().getMonth() + 1).padStart(2, '0')}`,
                    expiry_date: defaultExpStr,
                };
            })
            .filter(Boolean);

        receiveForm.clearErrors();
        receiveForm.setData({
            purchase_order_id: po.id,
            invoice_number: '',
            receiving_date: todayStr,
            payment_type: 'credit',
            payment_method: 'transfer',
            due_date: dueStr,
            discount_amount: 0,
            tax_amount: 0,
            notes: '',
            items: mappedItems,
        });
        setReceiveModalOpen(true);
    };

    const openGenericReceiveModal = () => {
        if (!openOrders || openOrders.length === 0) {
            alert('Belum ada Surat Pesanan (SP) aktif yang menunggu penerimaan barang. Silakan buat Surat Pesanan (Tahap 1) terlebih dahulu.');
            return;
        }
        populateReceivingFromOrder(openOrders[0]);
    };

    const handleChangeSelectedOrderInReceive = (orderId) => {
        const po = openOrders.find((o) => String(o.id) === String(orderId));
        if (po) {
            populateReceivingFromOrder(po);
        }
    };

    const updateReceiveItem = (idx, field, val) => {
        const next = [...receiveForm.data.items];
        next[idx] = { ...next[idx], [field]: val };
        receiveForm.setData('items', next);
    };

    const removeReceiveItem = (idx) => {
        if (receiveForm.data.items.length <= 1) return;
        receiveForm.setData(
            'items',
            receiveForm.data.items.filter((_, i) => i !== idx),
        );
    };

    const submitReceiving = (e) => {
        e.preventDefault();
        receiveForm.post(route('procurement.receivings.store'), {
            onSuccess: () => setReceiveModalOpen(false),
        });
    };

    const receiveSubtotal = receiveForm.data.items.reduce((acc, it) => {
        const qty = parseFloat(it.quantity_received || 0);
        const price = parseFloat(it.buy_price || 0);
        const disc = parseFloat(it.discount_percent || 0);
        return acc + qty * price * (1 - disc / 100);
    }, 0);
    const receiveGrandTotal = Math.max(
        0,
        receiveSubtotal -
            parseFloat(receiveForm.data.discount_amount || 0) +
            parseFloat(receiveForm.data.tax_amount || 0),
    );

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-2.5 xl:gap-4 w-full min-w-0">
                    <div className="min-w-0 flex-1">
                        <h1 className="text-lg sm:text-xl lg:text-2xl font-black tracking-tight text-slate-900">
                            Surat Pesanan & Penerimaan Obat (2 Tahap)
                        </h1>
                        <p className="mt-0.5 text-xs sm:text-sm text-slate-500 font-medium leading-snug break-words">
                            Pisahkan pengadaan & data obat masuk berdasarkan SP OOT, Prekursor, dan Biasa
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 shrink-0">
                        <button
                            type="button"
                            onClick={() => openCreateOrderModal()}
                            className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-xl bg-red-600 px-3.5 py-2.5 text-xs font-black text-white shadow-xs hover:bg-red-700 active:scale-[0.98] transition"
                        >
                            <FilePlus2 className="h-4 w-4 shrink-0" />
                            <span>1. Buat Surat Pesanan (SP)</span>
                        </button>
                        <button
                            type="button"
                            onClick={openGenericReceiveModal}
                            className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-xl bg-emerald-600 px-3.5 py-2.5 text-xs font-black text-white shadow-xs hover:bg-emerald-700 active:scale-[0.98] transition"
                        >
                            <PackageCheck className="h-4 w-4 shrink-0" />
                            <span>2. Terima Barang Masuk ({summary?.orders_pending || 0})</span>
                        </button>
                    </div>
                </div>
            }
        >
            <Head title="Surat Pesanan & Penerimaan Obat" />

            {/* 2-Stage Navigation Switcher */}
            <div className="mb-4 grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <button
                    type="button"
                    onClick={() => {
                        setTab('orders');
                        applyFilter({ tab: 'orders' });
                    }}
                    className={`flex items-center justify-between p-4 rounded-2xl border-2 text-left transition ${
                        tab === 'orders'
                            ? 'border-red-600 bg-red-50/70 shadow-xs'
                            : 'border-slate-200 bg-white hover:bg-slate-50'
                    }`}
                >
                    <div className="flex items-center gap-3">
                        <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-red-600 text-white font-black">
                            1
                        </div>
                        <div>
                            <div className="text-sm font-black text-slate-900">
                                Tahap 1: Daftar Surat Pesanan (SP)
                            </div>
                            <div className="text-xs text-slate-500">
                                Buat & cetak SP resmi ke Distributor ({summary?.orders_total || 0} dokumen)
                            </div>
                        </div>
                    </div>
                    <FileText className="h-5 w-5 text-red-600" />
                </button>

                <button
                    type="button"
                    onClick={() => {
                        setTab('receivings');
                        applyFilter({ tab: 'receivings' });
                    }}
                    className={`flex items-center justify-between p-4 rounded-2xl border-2 text-left transition ${
                        tab === 'receivings'
                            ? 'border-emerald-600 bg-emerald-50/70 shadow-xs'
                            : 'border-slate-200 bg-white hover:bg-slate-50'
                    }`}
                >
                    <div className="flex items-center gap-3">
                        <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-600 text-white font-black">
                            2
                        </div>
                        <div>
                            <div className="text-sm font-black text-slate-900">
                                Tahap 2: Data Obat Masuk (Sesuai SP)
                            </div>
                            <div className="text-xs text-slate-500">
                                Terpisah per OOT, Prekursor & Biasa ({summary?.receivings_all || 0} faktur masuk)
                            </div>
                        </div>
                    </div>
                    <ClipboardCheck className="h-5 w-5 text-emerald-600" />
                </button>
            </div>

            {/* Pemisah Jenis Surat Pesanan: Semua | Biasa | Prekursor | OOT */}
            <div className="mb-4 flex flex-wrap items-center gap-2">
                {[
                    { id: 'all', label: 'Semua Golongan SP', count: summary?.receivings_all },
                    { id: 'biasa', label: 'SP Biasa (Reguler)', count: summary?.receivings_biasa },
                    { id: 'prekursor', label: 'SP Prekursor', count: summary?.receivings_prekursor },
                    { id: 'oot', label: 'SP Obat-Obat Tertentu (OOT)', count: summary?.receivings_oot },
                ].map((pill) => (
                    <button
                        key={pill.id}
                        type="button"
                        onClick={() => {
                            setSpType(pill.id);
                            applyFilter({ sp_type: pill.id });
                        }}
                        className={`rounded-xl px-4 py-2 text-xs font-extrabold border-2 transition ${
                            spType === pill.id
                                ? 'bg-slate-900 text-white border-slate-900 shadow-xs'
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                        }`}
                    >
                        <span>{pill.label}</span>
                        {tab === 'receivings' && pill.count !== undefined && (
                            <span className="ml-1.5 rounded-md bg-white/20 px-1.5 py-0.5 text-[10px]">
                                {pill.count}
                            </span>
                        )}
                    </button>
                ))}
            </div>

            {/* Search & Supplier Filter */}
            <div className="mb-6 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        applyFilter();
                    }}
                    className="flex flex-col sm:flex-row gap-2.5"
                >
                    <div className="relative flex-1">
                        <Search className="absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400" />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari Nomor SP, Nomor Faktur PBF, Nama Supplier, atau Nama Obat..."
                            className="w-full rounded-xl border border-slate-200 bg-slate-50/70 pl-10 pr-4 py-2.5 text-xs font-semibold focus:border-red-500 focus:bg-white focus:outline-none"
                        />
                    </div>
                    <select
                        value={supplierId}
                        onChange={(e) => {
                            setSupplierId(e.target.value);
                            applyFilter({ supplier_id: e.target.value });
                        }}
                        className="rounded-xl border border-slate-200 px-3.5 py-2.5 text-xs font-bold text-slate-700 bg-white"
                    >
                        <option value="">Semua Distributor (PBF)</option>
                        {suppliers.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name}
                            </option>
                        ))}
                    </select>
                    <button
                        type="submit"
                        className="rounded-xl bg-red-600 px-5 py-2.5 text-xs font-bold text-white hover:bg-red-700 transition"
                    >
                        Filter
                    </button>
                </form>
            </div>

            {/* VIEW 1: TAHAP 1 - DAFTAR SURAT PESANAN */}
            {tab === 'orders' ? (
                <>
                {/* Mobile View Orders (< 768px) */}
                <div className="grid grid-cols-1 gap-3 md:hidden mb-6">
                    {orders.data && orders.data.length > 0 ? (
                        orders.data.map((po) => {
                            const badge = SP_BADGES[po.sp_type] || SP_BADGES.biasa;
                            const canReceive = ['ordered', 'partial'].includes(po.status);
                            const fullOpenPo = openOrders.find((o) => o.id === po.id) || po;
                            return (
                                <div key={po.id} className="p-4 rounded-2xl bg-white border border-slate-200/90 shadow-xs space-y-3">
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <div className="font-mono font-black text-sm text-slate-900 break-all">
                                                {po.sp_number}
                                            </div>
                                            <div className="text-xs font-bold text-slate-700 mt-0.5">
                                                {po.supplier?.name || '-'}
                                            </div>
                                            <div className="text-[11px] text-slate-500">
                                                Tgl SP: {po.sp_date ? new Date(po.sp_date).toLocaleDateString('id-ID') : '-'}
                                            </div>
                                        </div>
                                        <span className={`shrink-0 rounded-lg border px-2.5 py-1 text-[10px] font-black ${badge.cls}`}>
                                            {badge.short}
                                        </span>
                                    </div>

                                    <div className="rounded-xl bg-slate-50 border border-slate-100 p-3 space-y-1">
                                        {po.items?.map((it) => (
                                            <div key={it.id} className="text-xs flex justify-between gap-2">
                                                <span className="font-bold text-slate-800">{it.medicine?.name}</span>
                                                <span className="shrink-0 font-semibold text-slate-600">
                                                    {it.quantity_received}/{it.quantity_ordered} {it.unit_name}
                                                </span>
                                            </div>
                                        ))}
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2 pt-1">
                                        <a
                                            href={route('procurement.orders.pdf', po.id)}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white py-2.5 text-xs font-bold text-slate-700"
                                        >
                                            <Printer className="h-3.5 w-3.5 text-red-600" />
                                            <span>Cetak SP</span>
                                        </a>
                                        {canReceive && (
                                            <button
                                                type="button"
                                                onClick={() => populateReceivingFromOrder(fullOpenPo)}
                                                className="flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl bg-emerald-600 py-2.5 text-xs font-extrabold text-white"
                                            >
                                                <PackageCheck className="h-3.5 w-3.5" />
                                                <span>Terima Barang</span>
                                            </button>
                                        )}
                                    </div>
                                </div>
                            );
                        })
                    ) : (
                        <div className="py-12 text-center text-xs text-slate-400 bg-white rounded-2xl border border-slate-200">
                            Belum ada Surat Pesanan pada kategori ini.
                        </div>
                    )}
                    <div className="rounded-2xl border border-slate-200 overflow-hidden">
                        <Pagination
                            links={orders.links}
                            from={orders.from}
                            to={orders.to}
                            total={orders.total}
                            label="Surat Pesanan"
                        />
                    </div>
                </div>

                {/* Desktop & Tablet Table Orders (>= 768px) */}
                <div className="hidden md:block overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-xs mb-6">
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-left text-xs">
                            <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                                <tr>
                                    <th className="px-4 py-3.5">No. Surat Pesanan & Tanggal</th>
                                    <th className="px-4 py-3.5 text-center">Golongan SP</th>
                                    <th className="px-4 py-3.5">Distributor (PBF)</th>
                                    <th className="px-4 py-3.5">Daftar Obat Dipesan</th>
                                    <th className="px-4 py-3.5 text-center">Status SP</th>
                                    <th className="px-4 py-3.5 text-right">Aksi Tahap 1 & 2</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-slate-700">
                                {orders.data && orders.data.length > 0 ? (
                                    orders.data.map((po) => {
                                        const badge = SP_BADGES[po.sp_type] || SP_BADGES.biasa;
                                        const canReceive = ['ordered', 'partial'].includes(po.status);
                                        const fullOpenPo = openOrders.find((o) => o.id === po.id) || po;

                                        return (
                                            <tr key={po.id} className="hover:bg-slate-50/80">
                                                <td className="px-4 py-3.5">
                                                    <div className="font-mono font-black text-slate-900 text-xs">
                                                        {po.sp_number}
                                                    </div>
                                                    <div className="text-[11px] text-slate-500">
                                                        Tgl SP: {po.sp_date ? new Date(po.sp_date).toLocaleDateString('id-ID') : '-'}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3.5 text-center">
                                                    <span className={`inline-block rounded-lg border px-2.5 py-1 text-[10px] font-black ${badge.cls}`}>
                                                        {badge.short}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3.5 font-bold text-slate-800">
                                                    {po.supplier?.name || '-'}
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    <div className="space-y-0.5">
                                                        {po.items?.map((it) => (
                                                            <div key={it.id} className="text-[11px]">
                                                                <span className="font-bold text-slate-900">
                                                                    {it.medicine?.name}
                                                                </span>{' '}
                                                                — Pesan: <strong>{it.quantity_ordered} {it.unit_name}</strong>{' '}
                                                                <span className="text-slate-400">
                                                                    (Diterima: {it.quantity_received}/{it.quantity_ordered})
                                                                </span>
                                                            </div>
                                                        ))}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3.5 text-center">
                                                    {po.status === 'received' && (
                                                        <span className="rounded-full bg-emerald-100 px-2.5 py-1 text-[10px] font-black text-emerald-800">
                                                            Selesai Diterima
                                                        </span>
                                                    )}
                                                    {po.status === 'partial' && (
                                                        <span className="rounded-full bg-amber-100 px-2.5 py-1 text-[10px] font-black text-amber-800">
                                                            Diterima Sebagian
                                                        </span>
                                                    )}
                                                    {po.status === 'ordered' && (
                                                        <span className="rounded-full bg-blue-100 px-2.5 py-1 text-[10px] font-black text-blue-800">
                                                            Menunggu Barang
                                                        </span>
                                                    )}
                                                    {po.status === 'cancelled' && (
                                                        <span className="rounded-full bg-slate-200 px-2.5 py-1 text-[10px] font-black text-slate-600">
                                                            Dibatalkan
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3.5 text-right whitespace-nowrap">
                                                    <div className="flex items-center justify-end gap-1.5">
                                                        <a
                                                            href={route('procurement.orders.pdf', po.id)}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50"
                                                            title="Cetak Dokumen Surat Pesanan PDF"
                                                        >
                                                            <Printer className="h-3.5 w-3.5 text-red-600" />
                                                            <span>Cetak SP</span>
                                                        </a>
                                                        {canReceive && (
                                                            <button
                                                                type="button"
                                                                onClick={() => populateReceivingFromOrder(fullOpenPo)}
                                                                className="inline-flex items-center gap-1 rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-extrabold text-white hover:bg-emerald-700 shadow-2xs"
                                                            >
                                                                <PackageCheck className="h-3.5 w-3.5" />
                                                                <span>Terima Barang</span>
                                                            </button>
                                                        )}
                                                        {po.status === 'ordered' && (
                                                            <button
                                                                type="button"
                                                                onClick={() => {
                                                                    if (confirm(`Batalkan Surat Pesanan ${po.sp_number}?`)) {
                                                                        router.patch(route('procurement.orders.cancel', po.id));
                                                                    }
                                                                }}
                                                                className="rounded-xl border border-rose-200 p-1.5 text-rose-600 hover:bg-rose-50"
                                                                title="Batalkan SP"
                                                            >
                                                                <XCircle className="h-4 w-4" />
                                                            </button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })
                                ) : (
                                    <tr>
                                        <td colSpan="6" className="py-12 text-center text-slate-400">
                                            Belum ada Surat Pesanan pada kategori ini. Klik &ldquo;1. Buat Surat Pesanan (SP)&rdquo; di kanan atas.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <Pagination
                        links={orders.links}
                        from={orders.from}
                        to={orders.to}
                        total={orders.total}
                        label="Surat Pesanan"
                    />
                </div>
                </>
            ) : (
                /* VIEW 2: TAHAP 2 - DATA OBAT MASUK TERPISAH BERDASARKAN SP (OOT, PREKURSOR, BIASA) */
                <div className="space-y-3 mb-6">
                    <div className="flex items-center justify-between px-1">
                        <div className="text-xs font-bold text-slate-600">
                            Menampilkan data obat masuk untuk:{' '}
                            <span className="font-black text-slate-900">
                                {spType === 'all'
                                    ? 'Semua Surat Pesanan (Biasa, Prekursor, OOT)'
                                    : SP_BADGES[spType]?.label}
                            </span>
                        </div>
                        <Link
                            href={route('reports.incoming-medicines', {
                                sp_type: spType !== 'all' ? spType : undefined,
                            })}
                            className="text-xs font-extrabold text-red-600 hover:underline"
                        >
                            Buka Laporan Pemasukan Lengkap (PDF/Excel) &rarr;
                        </Link>
                    </div>

                    {/* Mobile View Receivings (< 768px) */}
                    <div className="grid grid-cols-1 gap-3 md:hidden">
                        {receivings.data && receivings.data.length > 0 ? (
                            receivings.data.map((rcv) => {
                                const badge = SP_BADGES[rcv.sp_type] || SP_BADGES.biasa;
                                return (
                                    <div key={rcv.id} className="p-4 rounded-2xl bg-white border border-slate-200/90 shadow-xs space-y-3">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <div className="font-black text-sm text-slate-900 break-all">
                                                    Faktur: {rcv.invoice_number}
                                                </div>
                                                <div className="text-[11px] font-mono text-slate-500">
                                                    SP: {rcv.purchase_order?.sp_number || '-'} • {rcv.receiving_date ? new Date(rcv.receiving_date).toLocaleDateString('id-ID') : '-'}
                                                </div>
                                                <div className="text-xs font-bold text-slate-700 mt-0.5">
                                                    {rcv.supplier?.name || '-'}
                                                </div>
                                            </div>
                                            <span className={`shrink-0 rounded-lg border px-2 py-0.5 text-[10px] font-black ${badge.cls}`}>
                                                {badge.short}
                                            </span>
                                        </div>

                                        <div className="rounded-xl bg-slate-50 border border-slate-100 p-3 space-y-1">
                                            {rcv.items?.map((it) => (
                                                <div key={it.id} className="text-xs">
                                                    <span className="font-bold text-slate-900">{it.medicine?.name}</span>{' '}
                                                    <span className="font-black text-emerald-700">+{it.quantity_received} {it.unit_name}</span>
                                                    <div className="text-[11px] font-mono text-slate-500">
                                                        Batch: {it.batch_number} • ED: {it.expiry_date ? new Date(it.expiry_date).toLocaleDateString('id-ID') : '-'}
                                                    </div>
                                                </div>
                                            ))}
                                        </div>

                                        <div className="flex items-center justify-between text-xs pt-1">
                                            <div className="font-black text-sm text-slate-900">
                                                {formatCurrency(rcv.grand_total)}
                                            </div>
                                            {rcv.payment_status === 'paid' ? (
                                                <span className="rounded-full bg-emerald-100 px-2.5 py-1 text-[10px] font-black text-emerald-800">
                                                    LUNAS
                                                </span>
                                            ) : (
                                                <span className="rounded-full bg-rose-100 px-2.5 py-1 text-[10px] font-black text-rose-800">
                                                    HUTANG • Tempo {rcv.due_date ? new Date(rcv.due_date).toLocaleDateString('id-ID') : '-'}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                );
                            })
                        ) : (
                            <div className="py-12 text-center text-xs text-slate-400 bg-white rounded-2xl border border-slate-200">
                                Belum ada data penerimaan obat masuk.
                            </div>
                        )}
                        <div className="rounded-2xl border border-slate-200 overflow-hidden">
                            <Pagination
                                links={receivings.links}
                                from={receivings.from}
                                to={receivings.to}
                                total={receivings.total}
                                label="penerimaan"
                                activeColor="bg-emerald-600 text-white font-bold"
                            />
                        </div>
                    </div>

                    {/* Desktop & Tablet Table Receivings (>= 768px) */}
                    <div className="hidden md:block overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-xs">
                        <div className="overflow-x-auto">
                            <table className="min-w-full text-left text-xs">
                                <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                                    <tr>
                                        <th className="px-4 py-3.5">Tgl Masuk & No. Faktur</th>
                                        <th className="px-4 py-3.5">No. Surat Pesanan & Jenis</th>
                                        <th className="px-4 py-3.5">Distributor (PBF)</th>
                                        <th className="px-4 py-3.5">Rincian Obat Masuk & Batch</th>
                                        <th className="px-4 py-3.5 text-right">Total Faktur</th>
                                        <th className="px-4 py-3.5 text-center">Pembayaran / Tempo</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 text-slate-700">
                                    {receivings.data && receivings.data.length > 0 ? (
                                        receivings.data.map((rcv) => {
                                            const badge = SP_BADGES[rcv.sp_type] || SP_BADGES.biasa;
                                            return (
                                                <tr key={rcv.id} className="hover:bg-slate-50/80">
                                                    <td className="px-4 py-3.5">
                                                        <div className="font-black text-slate-900">
                                                            Faktur: {rcv.invoice_number}
                                                        </div>
                                                        <div className="text-[11px] text-slate-500 font-mono">
                                                            {rcv.receiving_number} •{' '}
                                                            {rcv.receiving_date
                                                                ? new Date(rcv.receiving_date).toLocaleDateString('id-ID')
                                                                : '-'}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3.5">
                                                        <span className={`inline-block rounded-lg border px-2 py-0.5 text-[10px] font-black mb-1 ${badge.cls}`}>
                                                            {badge.short}
                                                        </span>
                                                        <div className="font-mono font-bold text-slate-800 text-[11px]">
                                                            {rcv.purchase_order?.sp_number || '-'}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3.5 font-bold text-slate-800">
                                                        {rcv.supplier?.name || '-'}
                                                    </td>
                                                    <td className="px-4 py-3.5">
                                                        <div className="space-y-1">
                                                            {rcv.items?.map((it) => (
                                                                <div key={it.id} className="text-[11px]">
                                                                    <span className="font-extrabold text-slate-900">
                                                                        {it.medicine?.name}
                                                                    </span>{' '}
                                                                    — <strong className="text-emerald-700">+{it.quantity_received} {it.unit_name}</strong>{' '}
                                                                    <span className="text-slate-400 font-mono">
                                                                        (Batch: {it.batch_number} • ED:{' '}
                                                                        {it.expiry_date
                                                                            ? new Date(it.expiry_date).toLocaleDateString('id-ID')
                                                                            : '-'}
                                                                        )
                                                                    </span>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3.5 text-right font-black text-slate-900">
                                                        {formatCurrency(rcv.grand_total)}
                                                    </td>
                                                    <td className="px-4 py-3.5 text-center">
                                                        {rcv.payment_status === 'paid' ? (
                                                            <span className="inline-block rounded-full bg-emerald-100 px-2.5 py-1 text-[10px] font-black text-emerald-800">
                                                                LUNAS ({rcv.payment_type === 'cash' ? 'TUNAI' : 'KREDIT'})
                                                            </span>
                                                        ) : (
                                                            <div>
                                                                <span className="inline-block rounded-full bg-rose-100 px-2.5 py-0.5 text-[10px] font-black text-rose-800">
                                                                    HUTANG ({rcv.payment_status.toUpperCase()})
                                                                </span>
                                                                {rcv.due_date && (
                                                                    <div className="text-[10px] text-slate-500 mt-0.5 font-semibold">
                                                                        Tempo: {new Date(rcv.due_date).toLocaleDateString('id-ID')}
                                                                    </div>
                                                                )}
                                                            </div>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })
                                    ) : (
                                        <tr>
                                            <td colSpan="6" className="py-12 text-center text-slate-400">
                                                Belum ada data penerimaan obat masuk pada kategori Surat Pesanan ini.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                        <Pagination
                            links={receivings.links}
                            from={receivings.from}
                            to={receivings.to}
                            total={receivings.total}
                            label="penerimaan"
                            activeColor="bg-emerald-600 text-white font-bold"
                        />
                    </div>
                </div>
            )}

            {/* MODAL TAHAP 1: BUAT SURAT PESANAN BARU */}
            <Modal show={orderModalOpen} onClose={() => setOrderModalOpen(false)} maxWidth="2xl">
                <form onSubmit={submitOrder} className="flex flex-col max-h-[90vh]">
                    <div className="p-5 border-b border-slate-200 flex items-center justify-between">
                        <div>
                            <h2 className="text-base font-extrabold text-slate-900">
                                Tahap 1: Buat Surat Pesanan (SP) ke Distributor
                            </h2>
                            <p className="text-xs text-slate-500">
                                Pilih golongan SP (Biasa / Prekursor / OOT) dan daftar obat yang dipesan
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setOrderModalOpen(false)}
                            className="rounded-lg p-1 text-slate-400 hover:bg-slate-100"
                        >
                            <X className="h-5 w-5" />
                        </button>
                    </div>

                    <div className="p-5 overflow-y-auto space-y-4 text-xs">
                        {/* Pilihan Jenis SP */}
                        <div>
                            <label className="block font-bold text-slate-700 mb-1.5">
                                Jenis Surat Pesanan (Pemisahan Regulasi) *
                            </label>
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                {[
                                    { id: 'biasa', title: 'SP Biasa (Reguler)' },
                                    { id: 'prekursor', title: 'SP Prekursor' },
                                    { id: 'oot', title: 'SP OOT' },
                                ].map((t) => (
                                    <button
                                        key={t.id}
                                        type="button"
                                        onClick={() => handleSpTypeSelectInModal(t.id)}
                                        className={`rounded-xl py-2.5 px-3 font-extrabold border-2 transition ${
                                            orderForm.data.sp_type === t.id
                                                ? 'bg-red-600 text-white border-red-600'
                                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                                        }`}
                                    >
                                        {t.title}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label className="block font-bold text-slate-700 mb-1">
                                    Nomor Surat Pesanan
                                </label>
                                <input
                                    type="text"
                                    value={orderForm.data.sp_number}
                                    onChange={(e) => orderForm.setData('sp_number', e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono font-bold"
                                    required
                                />
                                {orderForm.errors.sp_number && (
                                    <p className="text-rose-600 font-bold mt-1">{orderForm.errors.sp_number}</p>
                                )}
                            </div>
                            <div>
                                <label className="block font-bold text-slate-700 mb-1">
                                    Tanggal SP
                                </label>
                                <input
                                    type="date"
                                    value={orderForm.data.sp_date}
                                    onChange={(e) => orderForm.setData('sp_date', e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold"
                                    required
                                />
                            </div>
                            <div>
                                <label className="block font-bold text-slate-700 mb-1">
                                    Distributor / Supplier (PBF) *
                                </label>
                                <select
                                    value={orderForm.data.supplier_id}
                                    onChange={(e) => orderForm.setData('supplier_id', e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold bg-white"
                                    required
                                >
                                    <option value="">-- Pilih Supplier --</option>
                                    {suppliers.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name}
                                        </option>
                                    ))}
                                </select>
                                {suppliers.length === 0 && (
                                    <Link href={route('suppliers.index')} className="text-red-600 font-bold underline block mt-1">
                                        + Tambah Supplier terlebih dahulu
                                    </Link>
                                )}
                            </div>
                        </div>

                        {/* Items List */}
                        <div className="space-y-2">
                            <div className="flex items-center justify-between">
                                <span className="font-extrabold text-slate-800 uppercase tracking-wider text-[11px]">
                                    Daftar Obat yang Dipesan
                                </span>
                                <button
                                    type="button"
                                    onClick={addOrderItemRow}
                                    className="inline-flex items-center gap-1 rounded-xl bg-slate-900 px-3 py-1.5 text-xs font-bold text-white hover:bg-slate-800"
                                >
                                    <Plus className="h-3.5 w-3.5" />
                                    <span>Tambah Baris Obat</span>
                                </button>
                            </div>

                            {orderForm.data.items.map((row, idx) => {
                                const selectedMed = medicines.find(
                                    (m) => String(m.id) === String(row.medicine_id),
                                );
                                const unitChoices = selectedMed?.available_units || [
                                    { unit_name: selectedMed?.unit || 'Box' },
                                ];

                                return (
                                    <div
                                        key={idx}
                                        className="p-3 rounded-2xl border border-slate-200 bg-slate-50/70 grid grid-cols-2 lg:grid-cols-12 gap-2.5 items-end"
                                    >
                                        <div className="col-span-2 lg:col-span-5">
                                            <label className="block text-[11px] font-bold text-slate-600 mb-1">
                                                Obat
                                            </label>
                                            <select
                                                value={row.medicine_id}
                                                onChange={(e) =>
                                                    updateOrderItemRow(idx, 'medicine_id', e.target.value)
                                                }
                                                className="w-full rounded-xl border border-slate-300 px-2.5 py-2 font-bold bg-white"
                                                required
                                            >
                                                {[...medicines]
                                                    .sort((a, b) => {
                                                        const aMatch = (a.sp_category || 'biasa') === orderForm.data.sp_type ? 0 : 1;
                                                        const bMatch = (b.sp_category || 'biasa') === orderForm.data.sp_type ? 0 : 1;
                                                        return aMatch - bMatch;
                                                    })
                                                    .map((m) => (
                                                    <option key={m.id} value={m.id}>
                                                        {m.name} [{(m.sp_category || 'biasa').toUpperCase()}]
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <div className="col-span-1 lg:col-span-2">
                                            <label className="block text-[11px] font-bold text-slate-600 mb-1">
                                                Qty Pesan
                                            </label>
                                            <input
                                                type="number"
                                                min="1"
                                                value={row.quantity_ordered}
                                                onChange={(e) =>
                                                    updateOrderItemRow(idx, 'quantity_ordered', e.target.value)
                                                }
                                                className="w-full rounded-xl border border-slate-300 px-2.5 py-2 font-black bg-white"
                                                required
                                            />
                                        </div>
                                        <div className="col-span-1 lg:col-span-2">
                                            <label className="block text-[11px] font-bold text-slate-600 mb-1">
                                                Satuan
                                            </label>
                                            <input
                                                type="text"
                                                list={`sp-units-${idx}`}
                                                value={row.unit_name}
                                                onChange={(e) =>
                                                    updateOrderItemRow(idx, 'unit_name', e.target.value)
                                                }
                                                className="w-full rounded-xl border border-slate-300 px-2.5 py-2 font-bold bg-white"
                                                required
                                            />
                                            <datalist id={`sp-units-${idx}`}>
                                                {unitChoices.map((u) => (
                                                    <option key={u.unit_name} value={u.unit_name} />
                                                ))}
                                                <option value="Box" />
                                                <option value="Strip" />
                                                <option value="Tab" />
                                            </datalist>
                                        </div>
                                        <div className="col-span-1 lg:col-span-2">
                                            <label className="block text-[11px] font-bold text-slate-600 mb-1">
                                                Est. Harga Beli
                                            </label>
                                            <input
                                                type="number"
                                                min="0"
                                                value={row.estimated_buy_price}
                                                onChange={(e) =>
                                                    updateOrderItemRow(idx, 'estimated_buy_price', e.target.value)
                                                }
                                                className="w-full rounded-xl border border-slate-300 px-2.5 py-2 bg-white"
                                                required
                                            />
                                        </div>
                                        <div className="col-span-1 lg:col-span-1 flex justify-end">
                                            <button
                                                type="button"
                                                onClick={() => removeOrderItemRow(idx)}
                                                className="rounded-xl border border-rose-200 bg-white p-2 text-rose-600 hover:bg-rose-50"
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </button>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>

                        <div>
                            <label className="block font-bold text-slate-700 mb-1">
                                Catatan Surat Pesanan (Opsional)
                            </label>
                            <input
                                type="text"
                                value={orderForm.data.notes}
                                onChange={(e) => orderForm.setData('notes', e.target.value)}
                                placeholder="Keterangan tambahan pesanan..."
                                className="w-full rounded-xl border border-slate-300 px-3 py-2"
                            />
                        </div>
                    </div>

                    <div className="p-4 border-t border-slate-200 bg-slate-50 flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => setOrderModalOpen(false)}
                            className="rounded-xl px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-200"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={
                                orderForm.processing ||
                                !orderForm.data.supplier_id ||
                                orderForm.data.items.length === 0
                            }
                            className="rounded-xl bg-red-600 px-5 py-2.5 text-xs font-extrabold text-white hover:bg-red-700 disabled:opacity-50"
                        >
                            {orderForm.processing ? 'Menyimpan SP...' : 'Simpan Surat Pesanan'}
                        </button>
                    </div>
                </form>
            </Modal>

            {/* MODAL TAHAP 2: TERIMA BARANG DARI SURAT PESANAN */}
            <Modal show={receiveModalOpen} onClose={() => setReceiveModalOpen(false)} maxWidth="2xl">
                <form onSubmit={submitReceiving} className="flex flex-col max-h-[92vh]">
                    <div className="p-5 border-b border-slate-200 flex items-center justify-between bg-emerald-50/50">
                        <div>
                            <h2 className="text-base font-extrabold text-slate-900">
                                Tahap 2: Penerimaan Obat Masuk dari Distributor
                            </h2>
                            <p className="text-xs text-slate-600">
                                Otomatis menambah stok batch FEFO dan mencatat Hutang Tempo / Pengeluaran Kas
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setReceiveModalOpen(false)}
                            className="rounded-lg p-1 text-slate-400 hover:bg-slate-100"
                        >
                            <X className="h-5 w-5" />
                        </button>
                    </div>

                    <div className="p-5 overflow-y-auto space-y-4 text-xs">
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label className="block font-bold text-slate-700 mb-1">
                                    Berdasarkan Surat Pesanan *
                                </label>
                                <select
                                    value={receiveForm.data.purchase_order_id}
                                    onChange={(e) => handleChangeSelectedOrderInReceive(e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold bg-white"
                                    required
                                >
                                    {openOrders.map((o) => (
                                        <option key={o.id} value={o.id}>
                                            {o.sp_number} [{o.sp_type.toUpperCase()}] - {o.supplier?.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="block font-bold text-slate-700 mb-1">
                                    No. Faktur Distributor (PBF) *
                                </label>
                                <input
                                    type="text"
                                    value={receiveForm.data.invoice_number}
                                    onChange={(e) => receiveForm.setData('invoice_number', e.target.value)}
                                    placeholder="Contoh: FAK-KF-2026-089"
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono font-bold"
                                    required
                                />
                            </div>
                            <div>
                                <label className="block font-bold text-slate-700 mb-1">
                                    Tanggal Barang Diterima *
                                </label>
                                <input
                                    type="date"
                                    value={receiveForm.data.receiving_date}
                                    onChange={(e) => receiveForm.setData('receiving_date', e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 font-semibold"
                                    required
                                />
                            </div>
                        </div>

                        {/* Payment Type & Due Date */}
                        <div className="p-3.5 rounded-2xl border border-slate-200 bg-slate-50 grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label className="block font-bold text-slate-700 mb-1">
                                    Skema Pembayaran Faktur
                                </label>
                                <select
                                    value={receiveForm.data.payment_type}
                                    onChange={(e) => receiveForm.setData('payment_type', e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold bg-white"
                                >
                                    <option value="credit">Hutang Tempo (Kredit PBF)</option>
                                    <option value="cash">Lunas Langsung (Otomatis Buku Kas)</option>
                                </select>
                            </div>

                            {receiveForm.data.payment_type === 'credit' ? (
                                <div className="sm:col-span-2">
                                    <label className="block font-bold text-rose-700 mb-1">
                                        Tanggal Jatuh Tempo Hutang *
                                    </label>
                                    <input
                                        type="date"
                                        value={receiveForm.data.due_date}
                                        onChange={(e) => receiveForm.setData('due_date', e.target.value)}
                                        className="w-full rounded-xl border border-rose-300 px-3 py-2 font-bold bg-white"
                                        required
                                    />
                                </div>
                            ) : (
                                <div className="sm:col-span-2">
                                    <label className="block font-bold text-emerald-700 mb-1">
                                        Metode Bayar (Otomatis Masuk Pengeluaran Keuangan)
                                    </label>
                                    <select
                                        value={receiveForm.data.payment_method}
                                        onChange={(e) => receiveForm.setData('payment_method', e.target.value)}
                                        className="w-full rounded-xl border border-emerald-300 px-3 py-2 font-bold bg-white"
                                    >
                                        <option value="transfer">Transfer Bank</option>
                                        <option value="cash">Kas Tunai</option>
                                        <option value="qris">QRIS</option>
                                    </select>
                                </div>
                            )}
                        </div>

                        {/* Items to Receive */}
                        <div className="space-y-2.5">
                            <div className="font-extrabold text-slate-800 uppercase tracking-wider text-[11px]">
                                Fisik Obat Masuk (Batch, ED, Qty & Harga Faktur)
                            </div>
                            {receiveForm.data.items.map((it, idx) => (
                                <div
                                    key={idx}
                                    className="p-3 rounded-2xl border border-slate-200 bg-white space-y-2 shadow-2xs"
                                >
                                    <div className="flex items-center justify-between">
                                        <span className="font-black text-slate-900 text-sm">
                                            {it.medicine_name}
                                        </span>
                                        {receiveForm.data.items.length > 1 && (
                                            <button
                                                type="button"
                                                onClick={() => removeReceiveItem(idx)}
                                                className="text-rose-600 hover:underline font-bold"
                                            >
                                                Hapus Baris
                                            </button>
                                        )}
                                    </div>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
                                        <div>
                                            <label className="block text-[10px] font-bold text-slate-500">
                                                Qty Masuk
                                            </label>
                                            <input
                                                type="number"
                                                min="1"
                                                value={it.quantity_received}
                                                onChange={(e) =>
                                                    updateReceiveItem(idx, 'quantity_received', e.target.value)
                                                }
                                                className="w-full rounded-xl border border-slate-300 px-2.5 py-1.5 font-black"
                                                required
                                            />
                                        </div>
                                        <div>
                                            <label className="block text-[10px] font-bold text-slate-500">
                                                Satuan
                                            </label>
                                            <input
                                                type="text"
                                                list={`rcv-units-${idx}`}
                                                value={it.unit_name}
                                                onChange={(e) =>
                                                    updateReceiveItem(idx, 'unit_name', e.target.value)
                                                }
                                                className="w-full rounded-xl border border-slate-300 px-2.5 py-1.5 font-bold"
                                                required
                                            />
                                            <datalist id={`rcv-units-${idx}`}>
                                                {(
                                                    medicines.find((m) => String(m.id) === String(it.medicine_id))
                                                        ?.available_units || []
                                                ).map((u) => (
                                                    <option key={u.unit_name} value={u.unit_name} />
                                                ))}
                                                <option value="Box" />
                                                <option value="Strip" />
                                                <option value="Tab" />
                                            </datalist>
                                        </div>
                                        <div>
                                            <label className="block text-[10px] font-bold text-slate-500">
                                                No. Batch *
                                            </label>
                                            <input
                                                type="text"
                                                value={it.batch_number}
                                                onChange={(e) =>
                                                    updateReceiveItem(idx, 'batch_number', e.target.value)
                                                }
                                                className="w-full rounded-xl border border-slate-300 px-2.5 py-1.5 font-mono font-bold"
                                                required
                                            />
                                        </div>
                                        <div>
                                            <label className="block text-[10px] font-bold text-slate-500">
                                                Exp Date *
                                            </label>
                                            <input
                                                type="date"
                                                value={it.expiry_date}
                                                onChange={(e) =>
                                                    updateReceiveItem(idx, 'expiry_date', e.target.value)
                                                }
                                                className="w-full rounded-xl border border-slate-300 px-2 py-1.5"
                                                required
                                            />
                                        </div>
                                        <div>
                                            <label className="block text-[10px] font-bold text-slate-500">
                                                Harga Beli (Rp)
                                            </label>
                                            <input
                                                type="number"
                                                min="0"
                                                value={it.buy_price}
                                                onChange={(e) =>
                                                    updateReceiveItem(idx, 'buy_price', e.target.value)
                                                }
                                                className="w-full rounded-xl border border-slate-300 px-2.5 py-1.5 font-bold"
                                                required
                                            />
                                        </div>
                                        <div>
                                            <label className="block text-[10px] font-bold text-slate-500">
                                                Diskon (%)
                                            </label>
                                            <input
                                                type="number"
                                                min="0"
                                                max="100"
                                                value={it.discount_percent}
                                                onChange={(e) =>
                                                    updateReceiveItem(idx, 'discount_percent', e.target.value)
                                                }
                                                className="w-full rounded-xl border border-slate-300 px-2.5 py-1.5"
                                            />
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>

                        {/* Discount, Tax & Total */}
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3.5 rounded-2xl bg-slate-50 border border-slate-200 items-end">
                            <div>
                                <label className="block font-bold text-slate-700 mb-1">
                                    Potongan Faktur (Rp)
                                </label>
                                <input
                                    type="number"
                                    min="0"
                                    value={receiveForm.data.discount_amount}
                                    onChange={(e) => receiveForm.setData('discount_amount', e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 bg-white"
                                />
                            </div>
                            <div>
                                <label className="block font-bold text-slate-700 mb-1">
                                    PPN / Pajak (Rp)
                                </label>
                                <input
                                    type="number"
                                    min="0"
                                    value={receiveForm.data.tax_amount}
                                    onChange={(e) => receiveForm.setData('tax_amount', e.target.value)}
                                    className="w-full rounded-xl border border-slate-300 px-3 py-2 bg-white"
                                />
                            </div>
                            <div className="text-right">
                                <div className="text-[11px] font-bold text-slate-500">TOTAL TAGIHAN FAKTUR</div>
                                <div className="text-lg font-black text-emerald-700">
                                    {formatCurrency(receiveGrandTotal)}
                                </div>
                            </div>
                        </div>
                    </div>

                    <div className="p-4 border-t border-slate-200 bg-slate-50 flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => setReceiveModalOpen(false)}
                            className="rounded-xl px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-200"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={receiveForm.processing}
                            className="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-5 py-2.5 text-xs font-extrabold text-white hover:bg-emerald-700 disabled:opacity-50"
                        >
                            <CheckCircle2 className="h-4 w-4" />
                            <span>
                                {receiveForm.processing
                                    ? 'Menyimpan Penerimaan...'
                                    : 'Simpan Obat Masuk & Update Stok'}
                            </span>
                        </button>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
