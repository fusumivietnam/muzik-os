import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppearanceTabs from '@/components/appearance-tabs';
import { SelectedRecordingPanel } from './listening-panel';

export default function PublicLayout({ children }: { children: ReactNode }) {
    const { legalLinks } = usePage<{
        legalLinks: { href: string; label: string }[];
    }>().props;

    return (
        <div className="flex min-h-screen flex-col bg-background text-foreground">
            <a
                href="#content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-background focus:p-3 focus:ring-2 focus:ring-ring"
            >
                Skip to content
            </a>
            <header className="border-b">
                <div className="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-4 px-4 py-4">
                    <Link href="/" className="text-lg font-semibold">
                        Muzik OS
                    </Link>
                    <nav
                        aria-label="Main navigation"
                        className="flex flex-wrap gap-4 text-sm"
                    >
                        <Link href="/search">Search</Link>
                        <Link href="/artists">Artists</Link>
                        <Link href="/releases">Releases</Link>
                        <Link href="/recordings">Recordings</Link>
                    </nav>
                    <AppearanceTabs />
                </div>
            </header>
            <main
                id="content"
                tabIndex={-1}
                className="mx-auto w-full max-w-5xl flex-1 px-4 py-8"
            >
                {children}
                <div className="mt-6">
                    <SelectedRecordingPanel />
                </div>
            </main>
            <footer className="border-t px-4 py-6 text-center text-sm text-muted-foreground">
                Muzik OS
                {legalLinks.length > 0 && (
                    <nav
                        aria-label="Legal information"
                        className="mt-2 flex flex-wrap justify-center gap-4"
                    >
                        {legalLinks.map(({ href, label }) => (
                            <Link
                                key={href}
                                href={href}
                                className="underline underline-offset-4 focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                {label}
                            </Link>
                        ))}
                    </nav>
                )}
            </footer>
        </div>
    );
}
