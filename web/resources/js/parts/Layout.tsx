import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Notice } from './ui';

export function Logo() {
    return (
        <span className="flex items-center gap-2.5 text-lg font-semibold tracking-tight">
            <img src="/logo.svg" alt="" width={26} height={26} />
            dbsnag
        </span>
    );
}

export default function Layout({ title, children }: { title: string; children: ReactNode }) {
    const { user, notice } = usePage<{ user: string; notice: string | null }>().props;

    return (
        <div className="flex min-h-dvh flex-col">
            <Head title={title} />
            <a href="#main" className="sr-only rounded-lg bg-card px-4 py-2 focus:not-sr-only focus:absolute focus:top-3 focus:left-3 focus:z-10">
                Skip to the content
            </a>
            <header className="border-b border-line bg-card">
                <div className="mx-auto flex min-h-16 max-w-6xl flex-wrap items-center justify-between gap-x-4 px-5">
                    <Link href="/" className="-mx-1 rounded px-1">
                        <Logo />
                    </Link>
                    <div className="flex min-w-0 items-center gap-4 text-sm">
                        <span className="truncate text-soft">{user}</span>
                        <Link href="/logout" method="post" as="button" className="min-h-10 font-medium whitespace-nowrap hover:text-teal">
                            Sign out
                        </Link>
                    </div>
                </div>
            </header>
            <main id="main" className="mx-auto w-full max-w-6xl flex-1 px-5 py-8 sm:py-10">
                {notice && (
                    <div role="status" className="rise mb-6">
                        <Notice tone="good">{notice}</Notice>
                    </div>
                )}
                {children}
            </main>
        </div>
    );
}
