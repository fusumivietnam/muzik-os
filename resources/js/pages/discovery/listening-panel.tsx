import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';

const storageKey = 'muzik.selected-recording';

type ListeningData = {
    id: number;
    title: string;
    artists: { id: number; name: string }[];
    releases: { id: number; name: string }[];
    links: { provider: string; url: string }[];
};

type Result = { key: string; data: ListeningData | null; failed: boolean };

function storedSelection(): number | null {
    try {
        const value = Number(sessionStorage.getItem(storageKey));
        return Number.isSafeInteger(value) && value > 0 ? value : null;
    } catch {
        return null;
    }
}

export function saveSelection(id: number | null) {
    try {
        if (id === null) {
            sessionStorage.removeItem(storageKey);
        } else {
            sessionStorage.setItem(storageKey, String(id));
        }
    } catch {
        // Selection still works in the current view.
    }
    window.dispatchEvent(new CustomEvent('muzik:selection', { detail: id }));
}

export function SelectRecording({ id }: { id: number }) {
    return (
        <Button
            type="button"
            variant="outline"
            onClick={() => saveSelection(id)}
        >
            Select recording
        </Button>
    );
}

function ListeningLinks({
    id,
    kind,
    clear,
}: {
    id: number;
    kind: 'recordings' | 'releases';
    clear?: () => void;
}) {
    const page = usePage();
    const [retry, setRetry] = useState(0);
    const [result, setResult] = useState<Result | null>(null);
    const key = `${page.url}:${kind}:${id}:${retry}`;
    const current = result?.key === key ? result : null;

    useEffect(() => {
        const controller = new AbortController();
        let active = true;
        void fetch(`/${kind}/${id}/listening`, {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
            signal: controller.signal,
        })
            .then(async (response) => {
                if (response.status === 404) {
                    if (active) {
                        if (kind === 'recordings') {
                            saveSelection(null);
                        } else {
                            setResult({ key, data: null, failed: false });
                        }
                    }
                    return;
                }
                if (!response.ok) {
                    throw new Error('Listening request failed');
                }
                const data = (await response.json()) as ListeningData;
                if (data.id !== id) {
                    throw new Error('Unexpected listening identity');
                }
                if (active) {
                    setResult({ key, data, failed: false });
                }
            })
            .catch(() => {
                if (active) {
                    setResult({ key, data: null, failed: true });
                }
            });
        return () => {
            active = false;
            controller.abort();
        };
    }, [id, key, kind]);

    useEffect(() => {
        const restore = () => setRetry((value) => value + 1);
        const remove = router.on('navigate', restore);
        window.addEventListener('pageshow', restore);
        return () => {
            remove();
            window.removeEventListener('pageshow', restore);
        };
    }, []);

    const data = current?.data;
    return (
        <section
            className="grid gap-3 rounded-lg border p-4 break-words"
            aria-label={
                kind === 'recordings'
                    ? 'Selected recording'
                    : 'Release listening links'
            }
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-semibold">
                    {kind === 'recordings'
                        ? 'Selected recording'
                        : 'Official listening links'}
                </h2>
                {clear && (
                    <Button type="button" variant="ghost" onClick={clear}>
                        Clear selection
                    </Button>
                )}
            </div>
            <div role="status">
                {!current && <p>Checking listening availability…</p>}
                {current?.failed && (
                    <p>Listening availability could not be checked.</p>
                )}
                {current && !current.failed && !data && (
                    <p>This selection is no longer available.</p>
                )}
                {data && (
                    <div className="space-y-2">
                        <Link className="underline" href={`/${kind}/${id}`}>
                            {data.title}
                        </Link>
                        {data.artists.map((artist) => (
                            <p key={artist.id}>
                                <Link
                                    className="underline"
                                    href={`/artists/${artist.id}`}
                                >
                                    {artist.name}
                                </Link>
                            </p>
                        ))}
                        {data.releases.map((release) => (
                            <p key={release.id}>
                                <Link
                                    className="underline"
                                    href={`/releases/${release.id}`}
                                >
                                    {release.name}
                                </Link>
                            </p>
                        ))}
                        {data.links.length === 0 && (
                            <p className="text-muted-foreground">
                                No verified listening links available.
                            </p>
                        )}
                        {data.links.map((link) => (
                            <p key={link.url}>
                                <a
                                    className="underline"
                                    href={link.url}
                                    rel="noreferrer"
                                >
                                    Open {link.provider} destination
                                </a>
                            </p>
                        ))}
                    </div>
                )}
            </div>
            {current?.failed && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => setRetry((value) => value + 1)}
                >
                    Retry
                </Button>
            )}
        </section>
    );
}

export function SelectedRecordingPanel() {
    const [id, setId] = useState(storedSelection);
    const [selectionVersion, setSelectionVersion] = useState(0);
    useEffect(() => {
        const update = (event: Event) => {
            setId((event as CustomEvent<number | null>).detail);
            setSelectionVersion((value) => value + 1);
        };
        window.addEventListener('muzik:selection', update);
        return () => window.removeEventListener('muzik:selection', update);
    }, []);

    return id === null ? null : (
        <ListeningLinks
            key={`${id}:${selectionVersion}`}
            kind="recordings"
            id={id}
            clear={() => saveSelection(null)}
        />
    );
}

export function ReleaseListeningLinks({ id }: { id: number }) {
    return <ListeningLinks key={id} kind="releases" id={id} />;
}
