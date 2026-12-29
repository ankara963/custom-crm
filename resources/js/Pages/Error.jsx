import { Head } from '@inertiajs/react';
import { Logo } from '@/Components/Common';

export default function ErrorPage({ status }) {
    const message =
        {
            403: 'You don’t have access to this page.',
            404: 'This record or page is unavailable.',
            419: 'Your session expired. Sign in again.',
            429: 'Too many attempts. Try again in a minute.',
        }[status] || 'We couldn’t load this page. Please try again.';
    return (
        <main className="mx-auto max-w-xl px-6 py-20">
            <Head title="Page unavailable" />
            <Logo />
            <div className="mt-16 text-sm text-muted">Error {status}</div>
            <h1 className="page-title mt-2">{message}</h1>
            <a href="/" className="btn btn-primary mt-6">
                Return to Home
            </a>
        </main>
    );
}
