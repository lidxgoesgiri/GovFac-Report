import { Link, router } from '@inertiajs/react';
import { formatDateTime } from '../../components/format';
import Layout from '../../components/layout';

export default function ActionItemsIndex({ items }) {
    const complete = (item) => router.patch(`/action-items/${item.id}`, { done: true }, { preserveScroll: true });

    return (
        <Layout title="Tugas">
            <h1 className="text-xl font-semibold">Tugas yang belum selesai</h1>

            {items.length === 0 ? (
                <p className="mt-10 text-center text-sm text-stone-500">Semua tugas sudah selesai.</p>
            ) : (
                <ul className="mt-4 divide-y divide-stone-200 rounded-xl border border-stone-200 bg-white">
                    {items.map((item) => (
                        <li key={item.id} className="flex items-start gap-3 px-4 py-3">
                            <input type="checkbox" onChange={() => complete(item)} aria-label={`Tandai selesai: ${item.description}`} className="mt-1" />
                            <div>
                                <p>{item.description}</p>
                                <Link href={`/calls/${item.call.id}`} className="text-xs text-stone-500 hover:text-stone-800">
                                    {item.call.label} · {formatDateTime(item.call.called_at)}
                                </Link>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Layout>
    );
}
