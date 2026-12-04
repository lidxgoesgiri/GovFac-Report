import { Link, router } from '@inertiajs/react';
import { useRef } from 'react';
import { formatDateTime, formatDuration, formatOffset, TAG_LABEL } from '../../components/format';
import Layout from '../../components/layout';
import StatusBadge from '../../components/status-badge';

export default function CallShow({ call }) {
    const player = useRef(null);

    const playFrom = (milliseconds) => {
        if (!player.current) {
            return;
        }

        player.current.currentTime = milliseconds / 1000;
        player.current.play();
    };

    const toggleItem = (item) => router.patch(`/action-items/${item.id}`, { done: !item.done }, { preserveScroll: true });

    const destroy = () => {
        const confirmed = window.confirm(
            'Hapus permanen panggilan ini? Rekaman di Google Drive, salinan di Gemini, transkrip, ringkasan, dan tugasnya ikut terhapus dan tidak bisa dikembalikan.',
        );

        if (confirmed) {
            router.delete(`/calls/${call.id}`);
        }
    };

    return (
        <Layout title={call.label}>
            <Link href="/calls" className="text-sm text-stone-600 hover:text-stone-900">
                ← Semua panggilan
            </Link>

            <header className="mt-3">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-xl font-semibold">{call.label}</h1>
                    <StatusBadge status={call.status} />
                </div>
                <p className="mt-1 text-sm text-stone-500">
                    {formatDateTime(call.called_at)} · {formatDuration(call.duration_seconds)}
                    {call.phone_number && call.phone_number !== call.label && ` · ${call.phone_number}`}
                </p>
                {call.tags.length > 0 && (
                    <div className="mt-2 flex flex-wrap gap-1">
                        {call.tags.map((tag) => (
                            <span key={tag} className="rounded bg-stone-100 px-1.5 py-0.5 text-xs text-stone-600">
                                {TAG_LABEL[tag] ?? tag}
                            </span>
                        ))}
                    </div>
                )}
            </header>

            {call.status === 'failed' && (
                <section className="mt-4 rounded-md bg-rose-50 p-3 text-sm text-rose-800">
                    <p>{call.error ?? 'Pemrosesan gagal.'}</p>
                    <button
                        type="button"
                        onClick={() => router.post(`/calls/${call.id}/retry`)}
                        className="mt-2 rounded-md bg-rose-700 px-3 py-1.5 font-medium text-white hover:bg-rose-800"
                    >
                        Proses ulang
                    </button>
                </section>
            )}
            {(call.status === 'pending' || call.status === 'processing') && (
                <p className="mt-4 rounded-md bg-amber-50 p-3 text-sm text-amber-800">Rekaman ini sedang menunggu atau sedang diproses. Muat ulang halaman sebentar lagi.</p>
            )}

            {call.summary && (
                <section className="mt-6">
                    <h2 className="text-sm font-semibold uppercase tracking-wide text-stone-500">Ringkasan</h2>
                    <p className="mt-2 whitespace-pre-line">{call.summary}</p>
                </section>
            )}

            {call.action_items.length > 0 && (
                <section className="mt-6">
                    <h2 className="text-sm font-semibold uppercase tracking-wide text-stone-500">Tugas</h2>
                    <ul className="mt-2 space-y-1">
                        {call.action_items.map((item) => (
                            <li key={item.id}>
                                <label className="flex items-start gap-2">
                                    <input type="checkbox" checked={item.done} onChange={() => toggleItem(item)} className="mt-1" />
                                    <span className={item.done ? 'text-stone-400 line-through' : ''}>{item.description}</span>
                                </label>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <section className="mt-6">
                <h2 className="text-sm font-semibold uppercase tracking-wide text-stone-500">Rekaman</h2>
                {call.audio_url ? (
                    <audio ref={player} src={call.audio_url} controls preload="metadata" className="mt-2 w-full" />
                ) : (
                    <p className="mt-2 text-sm text-stone-500">{call.audio_deleted ? 'Audio sudah dihapus sesuai masa simpan.' : 'Audio belum tersedia.'}</p>
                )}
            </section>

            {call.segments.length > 0 && (
                <section className="mt-6">
                    <div className="flex items-center justify-between">
                        <h2 className="text-sm font-semibold uppercase tracking-wide text-stone-500">Transkrip</h2>
                        <button
                            type="button"
                            onClick={() => router.patch(`/calls/${call.id}/speakers`, {}, { preserveScroll: true })}
                            className="text-sm text-teal-700 hover:text-teal-900"
                        >
                            Tukar label Saya dan Lawan
                        </button>
                    </div>
                    {call.one_sided && <p className="mt-2 text-sm text-amber-700">Hanya satu suara yang terekam. Periksa pengaturan Cube ACR Helper.</p>}
                    <ol className="mt-3 space-y-2">
                        {call.segments.map((segment) => (
                            <li key={segment.id} className={`flex ${segment.mine ? 'justify-end' : 'justify-start'}`}>
                                <button
                                    type="button"
                                    onClick={() => playFrom(segment.start_ms)}
                                    disabled={!call.audio_url}
                                    title={call.audio_url ? 'Putar dari sini' : undefined}
                                    className={`max-w-[80%] rounded-2xl px-3 py-2 text-left text-sm ${
                                        segment.mine ? 'bg-teal-700 text-white' : 'border border-stone-200 bg-white'
                                    }`}
                                >
                                    <span className="block text-xs opacity-75">
                                        {segment.mine ? 'Saya' : 'Lawan'} · {formatOffset(segment.start_ms)}
                                    </span>
                                    {segment.text}
                                </button>
                            </li>
                        ))}
                    </ol>
                </section>
            )}

            <section className="mt-10 border-t border-stone-200 pt-4">
                <button
                    type="button"
                    onClick={destroy}
                    disabled={call.status === 'processing'}
                    className="text-sm font-medium text-rose-700 hover:text-rose-900 disabled:opacity-50"
                >
                    Hapus permanen
                </button>
            </section>
        </Layout>
    );
}
