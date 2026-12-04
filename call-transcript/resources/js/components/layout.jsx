import { Head, Link, router, usePage } from '@inertiajs/react';

const NAV = [
    { href: '/calls', label: 'Panggilan' },
    { href: '/action-items', label: 'Tugas' },
];

export default function Layout({ title, children }) {
    const { url, props } = usePage();
    const { auth, flash } = props;

    return (
        <>
            <Head title={title} />
            <header className="border-b border-stone-200 bg-white">
                <div className="mx-auto flex max-w-4xl items-center gap-6 px-4 py-3">
                    <span className="font-semibold">Call Transcript</span>
                    <nav className="flex gap-4 text-sm">
                        {NAV.map((item) => (
                            <Link
                                key={item.href}
                                href={item.href}
                                className={url.startsWith(item.href) ? 'font-medium text-teal-700' : 'text-stone-600 hover:text-stone-900'}
                            >
                                {item.label}
                            </Link>
                        ))}
                    </nav>
                    <div className="ml-auto flex items-center gap-3 text-sm text-stone-500">
                        <span className="hidden sm:inline">{auth.user?.email}</span>
                        <button type="button" onClick={() => router.post('/logout')} className="text-stone-600 hover:text-stone-900">
                            Keluar
                        </button>
                    </div>
                </div>
            </header>
            <main className="mx-auto max-w-4xl px-4 py-6">
                {flash.success && (
                    <p role="status" className="mb-4 rounded-md bg-teal-50 px-3 py-2 text-sm text-teal-800">
                        {flash.success}
                    </p>
                )}
                {flash.error && (
                    <p role="alert" className="mb-4 rounded-md bg-rose-50 px-3 py-2 text-sm text-rose-800">
                        {flash.error}
                    </p>
                )}
                {children}
            </main>
        </>
    );
}
