import { router } from '@inertiajs/react';

export default function Pagination({
    links,
    from,
    to,
    total,
    label = 'data',
    activeColor = 'bg-red-600 text-white font-bold',
}) {
    if (!links || links.length <= 3) {
        return null;
    }

    return (
        <div className="flex flex-col sm:flex-row items-center justify-between gap-2.5 border-t border-slate-100 bg-white px-4 sm:px-5 py-3.5 text-xs rounded-b-2xl">
            <div className="text-slate-500 font-medium text-center sm:text-left">
                Menampilkan <strong className="text-slate-800">{from || 0}</strong> -{' '}
                <strong className="text-slate-800">{to || 0}</strong> dari{' '}
                <strong className="text-slate-800">{total || 0}</strong> {label}
            </div>
            <div className="flex flex-wrap items-center justify-center gap-1">
                {links.map((link, idx) => (
                    <button
                        key={idx}
                        type="button"
                        disabled={!link.url}
                        onClick={() => link.url && router.visit(link.url)}
                        dangerouslySetInnerHTML={{ __html: link.label }}
                        className={`rounded-xl px-3 py-1.5 min-h-[34px] transition ${
                            link.active
                                ? activeColor
                                : link.url
                                ? 'text-slate-600 hover:bg-slate-100 font-semibold'
                                : 'text-slate-300 cursor-not-allowed'
                        }`}
                    />
                ))}
            </div>
        </div>
    );
}
