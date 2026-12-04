import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime, formatDuration, STATUS_LABEL, TAG_LABEL } from '../../components/format';
import Layout from '../../components/layout';
import StatusBadge from '../../components/status-badge';

const FIELD = 'rounded-md border border-stone-300 bg-white px-3 py-2 text-sm';

export default function CallsIndex({ calls, filters, tags, statuses }) {
    const [keyword, setKeyword] = useState(filters.q ?? '');

    const apply = (changes) => {
        const params = Object.fromEntries(Object.entries({ ...filters, ...changes }).filter(([, value]) => value));

        router.get('/calls', params, { preserveState: true, replace: true });
    };

    return (
        <Layout title="Panggilan">
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    apply({ q: keyword.trim() });
                }}
                className="flex flex-wrap gap-2"
            >
                <input
                    type="search"
                    value={keyword}
                    onChange={(event) => setKeyword(event.target.value)}
                    placeholder="Cari kata di semua transkrip"
                    aria-label="Cari kata di semua transkrip"
                    className={`min-w-0 flex-1 ${FIELD}`}
                />
                <select value={filters.tag ?? ''} onChange={(event) => apply({ tag: event.target.value })} aria-label="Kategori" className={FIELD}>
                    <option value="">Semua kategori</option>
                    {tags.map((tag) => (
                        <option key={tag} value={tag}>
                            {TAG_LABEL[tag] ?? tag}
                        </option>
                    ))}
                </select>
                <select value={filters.status ?? ''} onChange={(event) => apply({ status: event.target.value })} aria-label="Status" className={FIELD}>
                    <option value="">Semua status</option>
                    {statuses.map((status) => (
                        <option key={status} value={status}>
                            {STATUS_LABEL[status] ?? status}
                        </option>
                    ))}
                </select>
                <button type="submit" className="rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800">
                    Cari
                </button>
            </form>

            {calls.data.length === 0 ? (
                <p className="mt-10 text-center text-sm text-stone-500">Belum ada panggilan yang cocok.</p>
            ) : (
                <ul className="mt-4 divide-y divide-stone-200 rounded-xl border border-stone-200 bg-white">
                    {calls.data.map((call) => (
                        <li key={call.id}>
                            <Link href={`/calls/${call.id}`} className="block px-4 py-3 hover:bg-stone-50">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-medium">{call.label}</span>
                                    <StatusBadge status={call.status} />
                                    <span className="ml-auto text-xs text-stone-500">
                                        {formatDateTime(call.called_at)} · {formatDuration(call.duration_seconds)}
                                    </span>
                                </div>
                                {call.tags.length > 0 && (
                                    <div className="mt-1 flex flex-wrap gap-1">
                                        {call.tags.map((tag) => (
                                            <span key={tag} className="rounded bg-stone-100 px-1.5 py-0.5 text-xs text-stone-600">
                                                {TAG_LABEL[tag] ?? tag}
                                            </span>
                                        ))}
                                    </div>
                                )}
                                {call.match ? (
                                    <p className="mt-1 text-sm text-stone-700">“{call.match}”</p>
                                ) : (
                                    call.excerpt && <p className="mt-1 line-clamp-2 text-sm text-stone-600">{call.excerpt}</p>
                                )}
                            </Link>
                        </li>
                    ))}
                </ul>
            )}

            {calls.last_page > 1 && (
                <nav className="mt-4 flex items-center justify-between text-sm" aria-label="Halaman">
                    {calls.prev_page_url ? <Link href={calls.prev_page_url}>← Sebelumnya</Link> : <span />}
                    <span className="text-stone-500">
                        Halaman {calls.current_page} dari {calls.last_page}
                    </span>
                    {calls.next_page_url ? <Link href={calls.next_page_url}>Berikutnya →</Link> : <span />}
                </nav>
            )}
        </Layout>
    );
}
