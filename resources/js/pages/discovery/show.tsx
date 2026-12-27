import { Head, Link } from '@inertiajs/react';
import PublicLayout from './layout';
import { ReleaseListeningLinks, SelectRecording } from './listening-panel';

type RecordData = {
    type: string;
    id: number;
    fields: {
        display_name?: string;
        title?: string;
        kind?: string;
        release_type?: string;
        release_date?: { year: number; month?: number; day?: number };
        duration_ms?: number;
    };
    aliases: { name: string }[];
    billing: { artist_id: number; name: string; position: number }[];
    tracks: {
        recording_id: number;
        name: string;
        medium_no: number;
        position: number;
        display_title: string | null;
    }[];
    credits: { artist_id: number; name: string; role: string }[];
    related: { type: string; id: number; name: string }[];
    citations: {
        assertion: Record<string, string | number>;
        title: string;
        publisher?: string | null;
        date?: string | null;
    }[];
};

export default function DiscoveryShow({
    record,
    correctionEnabled,
    correctionSubmitted,
}: {
    record: RecordData;
    correctionEnabled: boolean;
    correctionSubmitted: boolean;
}) {
    const title = record.fields.display_name ?? record.fields.title ?? '';
    const date = record.fields.release_date;
    return (
        <PublicLayout>
            <Head title={title} />
            <p className="text-sm text-muted-foreground">{record.type}</p>
            <h1 className="mb-6 text-3xl font-semibold break-words">{title}</h1>
            {correctionSubmitted && (
                <p role="status" className="mb-4 text-sm">
                    Correction received. Published information is unchanged.
                </p>
            )}
            {correctionEnabled && (
                <p className="mb-4">
                    <Link
                        className="text-sm underline"
                        href={`/${record.type}/${record.id}/corrections/new`}
                    >
                        Suggest a correction
                    </Link>
                </p>
            )}
            {record.type === 'recordings' && (
                <div className="mb-6">
                    <SelectRecording id={record.id} />
                </div>
            )}
            {record.type === 'releases' && (
                <div className="mb-6">
                    <ReleaseListeningLinks id={record.id} />
                </div>
            )}
            <section className="mb-8 space-y-2" aria-labelledby="metadata">
                <h2 id="metadata" className="text-xl font-semibold">
                    Metadata
                </h2>
                {record.fields.kind && <p>Kind: {record.fields.kind}</p>}
                {record.fields.release_type && (
                    <p>Release type: {record.fields.release_type}</p>
                )}
                {date && (
                    <p>
                        Release date:{' '}
                        {[date.year, date.month, date.day]
                            .filter((value) => value != null)
                            .join('-')}
                    </p>
                )}
                {record.fields.duration_ms != null && (
                    <p>Duration: {record.fields.duration_ms} ms</p>
                )}
                {record.aliases.map((alias) => (
                    <p key={alias.name} className="break-words">
                        Alias: {alias.name}
                    </p>
                ))}
            </section>
            <section className="mb-8 space-y-2" aria-labelledby="billing">
                <h2 id="billing" className="text-xl font-semibold">
                    Billing
                </h2>
                {record.billing.length === 0 && (
                    <p className="text-muted-foreground">
                        No published billing available.
                    </p>
                )}
                {record.billing.map((entry) => (
                    <p key={entry.position}>
                        <Link
                            className="underline"
                            href={`/artists/${entry.artist_id}`}
                        >
                            {entry.name}
                        </Link>{' '}
                        · Position {entry.position}
                    </p>
                ))}
            </section>
            <section className="mb-8 space-y-2" aria-labelledby="tracks">
                <h2 id="tracks" className="text-xl font-semibold">
                    Tracks
                </h2>
                {record.tracks.length === 0 && (
                    <p className="text-muted-foreground">
                        No published tracklist available.
                    </p>
                )}
                {record.tracks.map((track) => (
                    <div
                        key={`${track.medium_no}-${track.position}`}
                        className="flex flex-wrap items-center gap-2"
                    >
                        <p>
                            {track.medium_no}.{track.position} ·{' '}
                            <Link
                                className="underline"
                                href={`/recordings/${track.recording_id}`}
                            >
                                {track.display_title ?? track.name}
                            </Link>
                        </p>
                        <SelectRecording id={track.recording_id} />
                    </div>
                ))}
            </section>
            <section className="mb-8 space-y-2" aria-labelledby="credits">
                <h2 id="credits" className="text-xl font-semibold">
                    Credits
                </h2>
                {record.credits.length === 0 && (
                    <p className="text-muted-foreground">
                        No published credits available.
                    </p>
                )}
                {record.credits.map((credit, index) => (
                    <p key={index}>
                        <Link
                            className="underline"
                            href={`/artists/${credit.artist_id}`}
                        >
                            {credit.name}
                        </Link>{' '}
                        · {credit.role}
                    </p>
                ))}
            </section>
            <section className="mb-8 space-y-2" aria-labelledby="related">
                <h2 id="related" className="text-xl font-semibold">
                    Related music
                </h2>
                {record.related.map((item) => (
                    <p key={`${item.type}-${item.id}`}>
                        <Link
                            className="break-words underline"
                            href={`/${item.type}/${item.id}`}
                        >
                            {item.name}
                        </Link>
                    </p>
                ))}
            </section>
            <section className="space-y-2" aria-labelledby="sources">
                <h2 id="sources" className="text-xl font-semibold">
                    Sources
                </h2>
                {record.citations.length === 0 && (
                    <p className="text-muted-foreground">
                        No public citations available.
                    </p>
                )}
                {record.citations.map((citation, index) => (
                    <div key={index} className="border-b py-2 break-words">
                        <p>{citation.title}</p>
                        <p className="text-sm text-muted-foreground">
                            {[citation.publisher, citation.date]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                        <p className="text-sm">
                            {Object.entries(citation.assertion)
                                .map(([key, value]) => `${key}: ${value}`)
                                .join(' · ')}
                        </p>
                    </div>
                ))}
            </section>
        </PublicLayout>
    );
}
