import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Modal from '@/Components/Modal';
import Pagination from '@/Components/Pagination';
import { Head, router, useForm } from '@inertiajs/react';
import {
    Building2,
    CheckCircle2,
    Clock,
    Edit,
    Mail,
    MapPin,
    Phone,
    Plus,
    Search,
    Trash2,
    Truck,
    User,
    X,
} from 'lucide-react';
import { useState } from 'react';

export default function SuppliersIndex({ suppliers, filters, stats }) {
    const [search, setSearch] = useState(filters.search || '');
    const [status, setStatus] = useState(filters.status || 'all');
    const [modalOpen, setModalOpen] = useState(false);
    const [editingSupplier, setEditingSupplier] = useState(null);
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [supplierToDelete, setSupplierToDelete] = useState(null);

    const { data, setData, post, put, processing, errors, reset, clearErrors } =
        useForm({
            code: '',
            name: '',
            contact_person: '',
            phone: '',
            email: '',
            address: '',
            npwp: '',
            sia_pbf_number: '',
            default_term_days: 30,
            is_active: true,
            notes: '',
        });

    const handleSearch = (e) => {
        e.preventDefault();
        router.get(
            route('suppliers.index'),
            { search, status },
            { preserveState: true },
        );
    };

    const handleStatusFilter = (newStatus) => {
        setStatus(newStatus);
        router.get(
            route('suppliers.index'),
            { search, status: newStatus },
            { preserveState: true },
        );
    };

    const openCreateModal = () => {
        setEditingSupplier(null);
        reset();
        clearErrors();
        setData({
            code: '',
            name: '',
            contact_person: '',
            phone: '',
            email: '',
            address: '',
            npwp: '',
            sia_pbf_number: '',
            default_term_days: 30,
            is_active: true,
            notes: '',
        });
        setModalOpen(true);
    };

    const openEditModal = (sup) => {
        setEditingSupplier(sup);
        clearErrors();
        setData({
            code: sup.code || '',
            name: sup.name || '',
            contact_person: sup.contact_person || '',
            phone: sup.phone || '',
            email: sup.email || '',
            address: sup.address || '',
            npwp: sup.npwp || '',
            sia_pbf_number: sup.sia_pbf_number || '',
            default_term_days: sup.default_term_days ?? 30,
            is_active: Boolean(sup.is_active),
            notes: sup.notes || '',
        });
        setModalOpen(true);
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        if (editingSupplier) {
            put(route('suppliers.update', editingSupplier.id), {
                onSuccess: () => setModalOpen(false),
            });
        } else {
            post(route('suppliers.store'), {
                onSuccess: () => setModalOpen(false),
            });
        }
    };

    const confirmDelete = (sup) => {
        setSupplierToDelete(sup);
        setDeleteModalOpen(true);
    };

    const handleDelete = () => {
        if (!supplierToDelete) return;
        router.delete(route('suppliers.destroy', supplierToDelete.id), {
            onSuccess: () => setDeleteModalOpen(false),
        });
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-2.5 xl:gap-4 w-full min-w-0">
                    <div className="min-w-0 flex-1">
                        <h1 className="text-lg sm:text-xl lg:text-2xl font-black tracking-tight text-slate-900">
                            Data Supplier & Distributor (PBF)
                        </h1>
                        <p className="mt-0.5 text-xs sm:text-sm text-slate-500 font-medium leading-snug break-words">
                            Kelola daftar Pedagang Besar Farmasi (PBF), kontak sales, dan termin jatuh tempo
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={openCreateModal}
                        className="inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-xl bg-red-600 px-4 py-2.5 text-xs font-black text-white shadow-xs hover:bg-red-700 active:scale-[0.98] transition shrink-0 self-start xl:self-auto"
                    >
                        <Plus className="h-4 w-4 shrink-0" />
                        <span>Tambah Supplier</span>
                    </button>
                </div>
            }
        >
            <Head title="Data Supplier (PBF)" />

            {/* Summary & Filter Tabs */}
            <div className="mb-4 flex gap-2 overflow-x-auto pb-1 no-scrollbar">
                {[
                    { id: 'all', label: `Semua (${stats?.total || 0})` },
                    { id: 'active', label: `Aktif (${stats?.active || 0})` },
                    { id: 'inactive', label: 'Nonaktif' },
                ].map((t) => (
                    <button
                        key={t.id}
                        type="button"
                        onClick={() => handleStatusFilter(t.id)}
                        className={`shrink-0 rounded-xl px-4 py-2 text-xs font-extrabold border-2 transition ${
                            status === t.id
                                ? 'bg-red-600 text-white border-red-600 shadow-xs'
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                        }`}
                    >
                        {t.label}
                    </button>
                ))}
            </div>

            {/* Search Bar */}
            <div className="mb-6 rounded-2xl border border-slate-200/80 bg-white p-3.5 sm:p-4 shadow-xs">
                <form onSubmit={handleSearch} className="flex flex-col sm:flex-row gap-2.5">
                    <div className="relative flex-1">
                        <Search className="absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400 pointer-events-none" />
                        <input
                            type="text"
                            placeholder="Cari nama distributor / PBF, kode supplier, nama sales, atau telepon..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="w-full rounded-xl border border-slate-300 bg-slate-50/70 pl-10 pr-4 py-2.5 text-xs sm:text-sm font-semibold text-slate-900 placeholder:text-slate-400 focus:border-red-500 focus:bg-white focus:outline-none"
                        />
                    </div>
                    <button
                        type="submit"
                        className="w-full sm:w-auto rounded-xl bg-red-600 px-5 py-2.5 text-xs sm:text-sm font-bold text-white hover:bg-red-700 transition shadow-xs shrink-0"
                    >
                        Cari
                    </button>
                </form>
            </div>

            {/* Mobile View: High Contrast Flat Cards (< 768px) */}
            <div className="grid grid-cols-1 gap-3 md:hidden mb-6">
                {suppliers.data && suppliers.data.length > 0 ? (
                    suppliers.data.map((sup) => (
                        <div
                            key={sup.id}
                            className="p-4 rounded-2xl bg-white border border-slate-200/90 shadow-xs space-y-3"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div className="flex items-center gap-3 min-w-0">
                                    <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-red-100 text-red-700 shrink-0">
                                        <Truck className="h-5 w-5" />
                                    </div>
                                    <div className="min-w-0">
                                        <div className="text-sm font-extrabold text-slate-900 break-words">
                                            {sup.name}
                                        </div>
                                        <div className="text-[11px] font-mono text-slate-500">
                                            {sup.code}
                                            {!sup.is_active && ' • Nonaktif'}
                                        </div>
                                    </div>
                                </div>
                                <span className="shrink-0 inline-flex items-center gap-1 rounded-xl bg-amber-50 border border-amber-200 px-2.5 py-1 text-[11px] font-bold text-amber-800">
                                    <Clock className="h-3 w-3" />
                                    <span>TOP {sup.default_term_days} Hr</span>
                                </span>
                            </div>

                            <div className="rounded-xl bg-slate-50 border border-slate-100 p-3 space-y-1.5 text-xs">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="font-bold text-slate-800 flex items-center gap-1.5">
                                        <User className="h-3.5 w-3.5 text-slate-400" />
                                        <span>{sup.contact_person || 'Belum ada PIC'}</span>
                                    </span>
                                    <span className="text-[11px] font-bold text-slate-600">
                                        {sup.purchase_orders_count || 0} SP • {sup.purchase_receivings_count || 0} Faktur
                                    </span>
                                </div>
                                {sup.phone && (
                                    <div className="text-slate-600 flex items-center gap-1.5">
                                        <Phone className="h-3.5 w-3.5 text-slate-400" />
                                        <span>{sup.phone}</span>
                                    </div>
                                )}
                                {sup.address && (
                                    <div className="text-slate-500 flex items-start gap-1.5">
                                        <MapPin className="h-3.5 w-3.5 text-slate-400 shrink-0 mt-0.5" />
                                        <span className="break-words">{sup.address}</span>
                                    </div>
                                )}
                            </div>

                            <div className="flex items-center gap-2 pt-1">
                                <button
                                    type="button"
                                    onClick={() => openEditModal(sup)}
                                    className="flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50"
                                >
                                    <Edit className="h-3.5 w-3.5" />
                                    <span>Ubah Data</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => confirmDelete(sup)}
                                    className="inline-flex items-center justify-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs font-bold text-rose-600 hover:bg-rose-100"
                                >
                                    <Trash2 className="h-3.5 w-3.5" />
                                    <span>Hapus</span>
                                </button>
                            </div>
                        </div>
                    ))
                ) : (
                    <div className="py-12 text-center text-xs text-slate-400 bg-white rounded-2xl border border-slate-200">
                        <Building2 className="mx-auto h-9 w-9 text-slate-300 mb-2" />
                        <p className="font-bold text-slate-600">Belum ada data supplier / distributor</p>
                    </div>
                )}

                <div className="rounded-2xl border border-slate-200 overflow-hidden">
                    <Pagination
                        links={suppliers.links}
                        from={suppliers.from}
                        to={suppliers.to}
                        total={suppliers.total}
                        label="supplier"
                    />
                </div>
            </div>

            {/* Desktop & Tablet Unified Table (>= 768px) */}
            <div className="hidden md:block overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-xs mb-6">
                <div className="overflow-x-auto">
                    <table className="min-w-full text-left text-xs">
                        <thead className="border-b border-slate-200/80 bg-slate-50/90 text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                            <tr>
                                <th className="px-5 py-3.5">Kode & Nama Distributor (PBF)</th>
                                <th className="px-4 py-3.5">Kontak & Telepon</th>
                                <th className="px-4 py-3.5">Legalitas & Alamat</th>
                                <th className="px-4 py-3.5 text-center">TOP Jatuh Tempo</th>
                                <th className="px-4 py-3.5 text-center">Riwayat SP / Terima</th>
                                <th className="px-5 py-3.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 text-xs text-slate-700">
                            {suppliers.data && suppliers.data.length > 0 ? (
                                suppliers.data.map((sup) => (
                                    <tr key={sup.id} className="hover:bg-slate-50/80 transition">
                                        <td className="px-5 py-3.5">
                                            <div className="flex items-center gap-3">
                                                <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-red-100 text-red-700 shrink-0">
                                                    <Truck className="h-4 w-4" />
                                                </div>
                                                <div>
                                                    <div className="flex items-center gap-2">
                                                        <span className="font-extrabold text-sm text-slate-900">
                                                            {sup.name}
                                                        </span>
                                                        {!sup.is_active && (
                                                            <span className="rounded-md bg-slate-200 px-1.5 py-0.5 text-[10px] font-bold text-slate-600">
                                                                Nonaktif
                                                            </span>
                                                        )}
                                                    </div>
                                                    <span className="font-mono text-[11px] text-slate-500">
                                                        {sup.code}
                                                    </span>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3.5 space-y-0.5">
                                            <div className="font-bold text-slate-800 flex items-center gap-1.5">
                                                <User className="h-3.5 w-3.5 text-slate-400" />
                                                <span>{sup.contact_person || '-'}</span>
                                            </div>
                                            {sup.phone && (
                                                <div className="text-slate-500 flex items-center gap-1.5">
                                                    <Phone className="h-3 w-3 text-slate-400" />
                                                    <span>{sup.phone}</span>
                                                </div>
                                            )}
                                            {sup.email && (
                                                <div className="text-slate-500 flex items-center gap-1.5">
                                                    <Mail className="h-3 w-3 text-slate-400" />
                                                    <span>{sup.email}</span>
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3.5 max-w-xs">
                                            {sup.sia_pbf_number && (
                                                <div className="text-[11px] font-semibold text-slate-700">
                                                    Izin PBF: {sup.sia_pbf_number}
                                                </div>
                                            )}
                                            <div className="text-slate-500 truncate flex items-center gap-1">
                                                <MapPin className="h-3 w-3 shrink-0 text-slate-400" />
                                                <span className="truncate">{sup.address || '-'}</span>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3.5 text-center">
                                            <span className="inline-flex items-center gap-1 rounded-xl bg-amber-50 border border-amber-200 px-2.5 py-1 text-xs font-bold text-amber-800">
                                                <Clock className="h-3 w-3" />
                                                <span>{sup.default_term_days} Hari</span>
                                            </span>
                                        </td>
                                        <td className="px-4 py-3.5 text-center">
                                            <span className="inline-block rounded-lg bg-slate-100 px-2.5 py-1 font-bold text-slate-700">
                                                {sup.purchase_orders_count || 0} SP • {sup.purchase_receivings_count || 0} Faktur
                                            </span>
                                        </td>
                                        <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                            <div className="flex items-center justify-end gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => openEditModal(sup)}
                                                    className="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 hover:text-red-700 transition"
                                                >
                                                    <Edit className="h-3.5 w-3.5" />
                                                    <span>Ubah</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => confirmDelete(sup)}
                                                    className="inline-flex items-center gap-1 rounded-xl border border-rose-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50 transition"
                                                >
                                                    <Trash2 className="h-3.5 w-3.5" />
                                                    <span>Hapus</span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            ) : (
                                <tr>
                                    <td colSpan="6" className="py-12 text-center text-xs text-slate-400">
                                        <Building2 className="mx-auto h-9 w-9 text-slate-300 mb-2" />
                                        <p className="font-bold text-slate-600">Belum ada data supplier / distributor</p>
                                        <p className="text-[11px] mt-0.5">Klik tombol &ldquo;Tambah Supplier&rdquo; untuk mendaftarkan PBF</p>
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <Pagination
                    links={suppliers.links}
                    from={suppliers.from}
                    to={suppliers.to}
                    total={suppliers.total}
                    label="supplier"
                />
            </div>

            {/* Create / Edit Modal */}
            <Modal show={modalOpen} onClose={() => setModalOpen(false)} maxWidth="lg">
                <form onSubmit={handleSubmit} className="flex flex-col max-h-[88vh]">
                    <div className="p-5 border-b border-slate-100 flex items-center justify-between">
                        <h2 className="text-base font-extrabold text-slate-900">
                            {editingSupplier ? 'Ubah Data Supplier (PBF)' : 'Tambah Data Supplier Baru'}
                        </h2>
                        <button
                            type="button"
                            onClick={() => setModalOpen(false)}
                            className="rounded-lg p-1 text-slate-400 hover:bg-slate-100"
                        >
                            <X className="h-5 w-5" />
                        </button>
                    </div>

                    <div className="p-5 overflow-y-auto grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                        <div>
                            <label className="block font-bold text-slate-700 mb-1">
                                Kode Supplier (Kosongkan = Otomatis)
                            </label>
                            <input
                                type="text"
                                value={data.code}
                                onChange={(e) => setData('code', e.target.value)}
                                placeholder="Contoh: SUP-001"
                                className="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono font-bold focus:border-red-600 focus:outline-none"
                            />
                            {errors.code && <p className="mt-1 text-rose-600 font-bold">{errors.code}</p>}
                        </div>

                        <div>
                            <label className="block font-bold text-slate-700 mb-1">
                                Default Jatuh Tempo / TOP (Hari)
                            </label>
                            <input
                                type="number"
                                min="0"
                                max="365"
                                value={data.default_term_days}
                                onChange={(e) => setData('default_term_days', e.target.value)}
                                className="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold focus:border-red-600 focus:outline-none"
                            />
                        </div>

                        <div className="sm:col-span-2">
                            <label className="block font-bold text-slate-700 mb-1">
                                Nama Perusahaan Distributor / PBF *
                            </label>
                            <input
                                type="text"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                placeholder="Contoh: PT Kimia Farma Trading & Distribution"
                                className="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold focus:border-red-600 focus:outline-none"
                                required
                            />
                            {errors.name && <p className="mt-1 text-rose-600 font-bold">{errors.name}</p>}
                        </div>

                        <div>
                            <label className="block font-bold text-slate-700 mb-1">
                                Nama Sales / Kontak Person
                            </label>
                            <input
                                type="text"
                                value={data.contact_person}
                                onChange={(e) => setData('contact_person', e.target.value)}
                                placeholder="Nama PIC / Salesman"
                                className="w-full rounded-xl border border-slate-300 px-3 py-2 focus:border-red-600 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label className="block font-bold text-slate-700 mb-1">
                                Nomor Telepon / WhatsApp
                            </label>
                            <input
                                type="text"
                                value={data.phone}
                                onChange={(e) => setData('phone', e.target.value)}
                                placeholder="0812xxxx / 021xxxx"
                                className="w-full rounded-xl border border-slate-300 px-3 py-2 focus:border-red-600 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label className="block font-bold text-slate-700 mb-1">
                                Nomor Izin PBF (SIA/CDOB)
                            </label>
                            <input
                                type="text"
                                value={data.sia_pbf_number}
                                onChange={(e) => setData('sia_pbf_number', e.target.value)}
                                placeholder="No. Izin Resmi PBF"
                                className="w-full rounded-xl border border-slate-300 px-3 py-2 focus:border-red-600 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label className="block font-bold text-slate-700 mb-1">
                                NPWP / Email
                            </label>
                            <input
                                type="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                placeholder="order@distributor.co.id"
                                className="w-full rounded-xl border border-slate-300 px-3 py-2 focus:border-red-600 focus:outline-none"
                            />
                        </div>

                        <div className="sm:col-span-2">
                            <label className="block font-bold text-slate-700 mb-1">
                                Alamat Lengkap Distributor
                            </label>
                            <textarea
                                rows="2"
                                value={data.address}
                                onChange={(e) => setData('address', e.target.value)}
                                placeholder="Alamat kantor / gudang PBF..."
                                className="w-full rounded-xl border border-slate-300 px-3 py-2 focus:border-red-600 focus:outline-none"
                            />
                        </div>

                        <div className="sm:col-span-2 flex items-center gap-2">
                            <input
                                id="sup_is_active"
                                type="checkbox"
                                checked={data.is_active}
                                onChange={(e) => setData('is_active', e.target.checked)}
                                className="rounded border-slate-300 text-red-600 focus:ring-red-500"
                            />
                            <label htmlFor="sup_is_active" className="font-bold text-slate-700">
                                Supplier Aktif (Dapat dipilih saat membuat Surat Pesanan)
                            </label>
                        </div>
                    </div>

                    <div className="p-4 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => setModalOpen(false)}
                            className="rounded-xl px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-200"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={processing}
                            className="inline-flex items-center gap-1.5 rounded-xl bg-red-600 px-5 py-2.5 text-xs font-extrabold text-white hover:bg-red-700 disabled:opacity-50"
                        >
                            <CheckCircle2 className="h-4 w-4" />
                            <span>{processing ? 'Menyimpan...' : 'Simpan Supplier'}</span>
                        </button>
                    </div>
                </form>
            </Modal>

            {/* Delete Confirmation Modal */}
            <Modal show={deleteModalOpen} onClose={() => setDeleteModalOpen(false)} maxWidth="sm">
                <div className="p-6">
                    <h3 className="text-base font-extrabold text-slate-900">Hapus Data Supplier?</h3>
                    <p className="mt-1 text-xs text-slate-600">
                        Apakah Anda yakin ingin menghapus supplier <strong>{supplierToDelete?.name}</strong>?
                    </p>
                    <div className="mt-5 flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => setDeleteModalOpen(false)}
                            className="rounded-xl px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            onClick={handleDelete}
                            className="rounded-xl bg-rose-600 px-4 py-2 text-xs font-bold text-white hover:bg-rose-700"
                        >
                            Ya, Hapus
                        </button>
                    </div>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
