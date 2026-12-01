import { Head, usePage } from '@inertiajs/react';

export default function Login() {
    const { flash } = usePage().props;

    return (
        <>
            <Head title="Masuk" />
            <main className="flex min-h-screen items-center justify-center px-4">
                <div className="w-full max-w-sm rounded-xl border border-stone-200 bg-white p-6 shadow-sm">
                    <h1 className="text-lg font-semibold">Call Transcript</h1>
                    <p className="mt-1 text-sm text-stone-600">Rekaman, transkrip, dan ringkasan panggilan Anda. Hanya akun pemilik yang bisa masuk.</p>
                    {flash.error && (
                        <p role="alert" className="mt-4 rounded-md bg-rose-50 px-3 py-2 text-sm text-rose-800">
                            {flash.error}
                        </p>
                    )}
                    {/* A full page load: Google's consent screen cannot open inside an Inertia visit. */}
                    <a href="/auth/google/redirect" className="mt-6 block rounded-md bg-teal-700 px-4 py-2 text-center text-sm font-medium text-white hover:bg-teal-800">
                        Masuk dengan Google
                    </a>
                </div>
            </main>
        </>
    );
}
