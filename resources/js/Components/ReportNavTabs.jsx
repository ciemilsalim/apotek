import { Link, usePage } from '@inertiajs/react';

export default function ReportNavTabs({ active }) {
    const { auth } = usePage().props;
    const isAdmin = auth?.user?.role === 'admin';

    const tabs = [
        {
            id: 'sales',
            label: 'Laporan Penjualan',
            href: route('reports.index'),
            visible: true,
        },
        {
            id: 'incoming',
            label: 'Pemasukan Obat (SP)',
            href: route('reports.incoming-medicines'),
            visible: true,
        },
        {
            id: 'outgoing',
            label: 'Pengeluaran (Tab/Strip/Box)',
            href: route('reports.outgoing-medicines'),
            visible: true,
        },
        {
            id: 'profit-loss',
            label: 'Laba Rugi & HPP',
            href: route('reports.profit-loss'),
            visible: true,
        },
        {
            id: 'debts',
            label: 'Hutang Jatuh Tempo',
            href: route('debts.index'),
            visible: isAdmin,
        },
        {
            id: 'finance',
            label: 'Buku Kas & Arus Kas',
            href: route('finance.index'),
            visible: true,
        },
    ].filter((t) => t.visible);

    return (
        <div className="mb-4 flex overflow-x-auto border-b border-slate-200 bg-white px-3 sm:px-4 pt-2 rounded-t-2xl shadow-xs no-scrollbar gap-1">
            {tabs.map((tab) => {
                const isActive = active === tab.id;
                return (
                    <Link
                        key={tab.id}
                        href={tab.href}
                        className={`shrink-0 whitespace-nowrap border-b-2 px-3 sm:px-4 py-2.5 text-xs font-bold transition ${
                            isActive
                                ? 'border-red-600 text-red-700'
                                : 'border-transparent text-slate-500 hover:text-slate-800 hover:border-slate-300'
                        }`}
                    >
                        {tab.label}
                    </Link>
                );
            })}
        </div>
    );
}
