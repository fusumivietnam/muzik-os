import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AssertionsPanel, {
    type Assertion,
    type SourceOption,
} from '@/components/catalog/assertions-panel';
import ClaimCreator, {
    type CreditRoleOption,
} from '@/components/catalog/claim-creator';
import RelationshipEditor from '@/components/catalog/relationship-editor';
import RevisionPanel, {
    type Revision,
} from '@/components/catalog/revision-panel';
import TaskSheet from '@/components/catalog/task-sheet';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Metadata = Record<string, string | number | null>;
type Props = {
    type: string;
    id: number;
    working: {
        metadata: Metadata;
        aliases?: { id: number; name: string }[];
        billing?: { artist_id: number; position: number }[];
        tracks?: {
            id: number;
            recording_id: number;
            medium_no: number;
            position: number;
            display_title: string | null;
        }[];
    };
    artistNames: Record<number, string>;
    recordingNames: Record<number, string>;
    sequence: number;
    history: {
        sequence: number;
        actor_id: number;
        action: string;
        reason: string;
        occurred_at: string;
        changed_sections: string[];
    }[];
    assertions: Assertion[];
    creditRoles: CreditRoleOption[];
    sources: SourceOption[];
    published: Record<string, unknown> | null;
    canEdit: boolean;
    canReview: boolean;
    canPublish: boolean;
    revisions: Revision[];
};

function CatalogDetail({
    type,
    id,
    working,
    artistNames,
    recordingNames,
    sequence,
    history,
    assertions,
    creditRoles,
    sources,
    published,
    canEdit,
    canReview,
    canPublish,
    revisions,
}: Props) {
    const [editing, setEditing] = useState(false);
    const form = useForm({
        metadata: working.metadata,
        expected: sequence,
        reason: '',
    });
    const stale = form.data.expected !== sequence;
    const base = '/admin/catalog/' + type;
    const title = working.metadata.display_name ?? working.metadata.title ?? id;

    return (
        <div className="mx-auto flex w-full max-w-4xl min-w-0 flex-col gap-6 p-4 md:p-8">
            <Head title={String(title)} />
            <Link href={base} className="text-sm underline">
                Catalog / {type.charAt(0).toUpperCase() + type.slice(1)}
            </Link>
            <header className="grid gap-2">
                <p className="text-sm text-muted-foreground">
                    {type === 'artists'
                        ? 'Artist'
                        : type === 'releases'
                          ? 'Release'
                          : 'Recording'}{' '}
                    #{id} · Version {sequence}
                </p>
                <h1 className="text-2xl font-semibold break-words">{title}</h1>
                <p className="text-sm">
                    {published
                        ? 'Eligible published version'
                        : 'Not currently eligible for publication'}
                </p>
            </header>
            <section className="grid gap-4 border-t pt-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="font-semibold">Information</h2>
                    {canEdit && (
                        <TaskSheet
                            open={editing}
                            onOpenChange={(open) => {
                                if (open && !form.isDirty) {
                                    form.setData({
                                        metadata: working.metadata,
                                        expected: sequence,
                                        reason: '',
                                    });
                                    form.clearErrors();
                                }
                                setEditing(open);
                            }}
                            title="Edit information"
                            action="Edit"
                            description="Update the working record. A reason is required for the change history."
                        >
                            <form
                                className="grid gap-4"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    if (!canEdit || stale || form.processing) {
                                        return;
                                    }
                                    form.patch(base + '/' + id, {
                                        onSuccess: (page) => {
                                            const saved = page.props
                                                .working as Props['working'];
                                            const next = {
                                                metadata: saved.metadata,
                                                expected: Number(
                                                    page.props.sequence,
                                                ),
                                                reason: '',
                                            };
                                            form.setData(next);
                                            form.setDefaults(next);
                                            form.clearErrors();
                                            setEditing(false);
                                        },
                                    });
                                }}
                            >
                                {stale && (
                                    <div
                                        role="alert"
                                        className="grid gap-2 rounded-md border p-3"
                                    >
                                        <p>
                                            Your form is based on an older
                                            version.
                                        </p>
                                        <p className="text-sm">
                                            Compare the current values below
                                            before discarding your draft.
                                        </p>
                                        <pre className="max-w-full overflow-x-auto text-xs break-all whitespace-pre-wrap">
                                            {JSON.stringify(
                                                working.metadata,
                                                null,
                                                2,
                                            )}
                                        </pre>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="w-fit"
                                            onClick={() => {
                                                form.setData({
                                                    metadata: working.metadata,
                                                    expected: sequence,
                                                    reason: '',
                                                });
                                                form.clearErrors();
                                            }}
                                        >
                                            Discard draft and load current
                                            values
                                        </Button>
                                    </div>
                                )}
                                {Object.entries(form.data.metadata).map(
                                    ([field, value]) => (
                                        <div key={field} className="grid gap-2">
                                            <Label htmlFor={field}>
                                                {field.charAt(0).toUpperCase() +
                                                    field
                                                        .slice(1)
                                                        .replaceAll('_', ' ')}
                                            </Label>
                                            <Input
                                                id={field}
                                                disabled={!canEdit || stale}
                                                value={value ?? ''}
                                                onChange={(event) =>
                                                    form.setData('metadata', {
                                                        ...form.data.metadata,
                                                        [field]:
                                                            event.target
                                                                .value || null,
                                                    })
                                                }
                                            />
                                        </div>
                                    ),
                                )}
                                {canEdit && (
                                    <>
                                        <Label htmlFor="reason">Reason</Label>
                                        <Input
                                            id="reason"
                                            required
                                            maxLength={4000}
                                            value={form.data.reason}
                                            onChange={(event) =>
                                                form.setData(
                                                    'reason',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        {Object.entries(form.errors).map(
                                            ([key, message]) => (
                                                <InputError
                                                    key={key}
                                                    message={message}
                                                />
                                            ),
                                        )}
                                        <Button
                                            className="w-fit"
                                            disabled={form.processing || stale}
                                        >
                                            Save working metadata
                                        </Button>
                                    </>
                                )}
                            </form>
                        </TaskSheet>
                    )}
                </div>
                <dl className="grid gap-3 text-sm sm:grid-cols-2">
                    {Object.entries(working.metadata).map(([field, value]) => (
                        <div key={field} className="min-w-0 space-y-1">
                            <dt className="text-muted-foreground">
                                {field.charAt(0).toUpperCase() +
                                    field.slice(1).replaceAll('_', ' ')}
                            </dt>
                            <dd className="break-words">
                                {value ?? 'Not specified'}
                            </dd>
                        </div>
                    ))}
                </dl>
            </section>
            <RelationshipEditor
                key={type + ':' + id + ':' + sequence}
                base={base + '/' + id + '/relationships/'}
                working={working}
                artistNames={artistNames}
                recordingNames={recordingNames}
                sequence={sequence}
                canEdit={canEdit}
            />
            <section className="grid gap-3 border-t pt-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="font-semibold">
                            Sources &amp; verification
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {
                                assertions.filter(
                                    (row) => row.verification.current,
                                ).length
                            }{' '}
                            current verified claims · {assertions.length} claims
                        </p>
                    </div>
                    <TaskSheet
                        title="Sources and verification"
                        action="View sources"
                        description="Review claims, supporting evidence and verification decisions."
                    >
                        {canEdit && (
                            <ClaimCreator
                                key={
                                    'claims:' + type + ':' + id + ':' + sequence
                                }
                                base={base + '/' + id + '/provenance/'}
                                type={type}
                                sequence={sequence}
                                creditRoles={creditRoles}
                            />
                        )}
                        <AssertionsPanel
                            key={
                                'assertions:' + type + ':' + id + ':' + sequence
                            }
                            base={base + '/' + id + '/provenance/'}
                            assertions={assertions}
                            sources={sources}
                            sequence={sequence}
                            canEdit={canEdit}
                            canReview={canReview}
                            verificationUrl={base + '/' + id + '/verification'}
                        />
                    </TaskSheet>
                </div>
            </section>
            <section className="grid gap-3 border-t pt-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="font-semibold">Publication</h2>
                        <p className="text-sm text-muted-foreground">
                            {revisions.length
                                ? 'Latest revision: ' + revisions[0].status
                                : 'No revisions yet'}
                        </p>
                    </div>
                    <TaskSheet
                        title="Review and publication"
                        action="Review"
                        description="Manage revisions and publication eligibility."
                    >
                        <RevisionPanel
                            base={base + '/' + id + '/revisions'}
                            assertions={assertions}
                            revisions={revisions}
                            canEdit={canEdit}
                            canReview={canReview}
                            canPublish={canPublish}
                        />
                        <details className="space-y-2 text-sm">
                            <summary className="cursor-pointer font-medium">
                                Eligible published snapshot
                            </summary>
                            {published ? (
                                <pre className="max-w-full overflow-x-auto text-xs break-all whitespace-pre-wrap">
                                    {JSON.stringify(published, null, 2)}
                                </pre>
                            ) : (
                                <p>Not available.</p>
                            )}
                        </details>
                    </TaskSheet>
                </div>
            </section>
            <section className="flex flex-wrap items-center justify-between gap-3 border-t pt-5">
                <div>
                    <h2 className="font-semibold">Activity</h2>
                    <p className="text-sm text-muted-foreground">
                        {history.length} recent changes
                    </p>
                </div>
                <TaskSheet
                    title="Activity history"
                    action="View history"
                    description="Latest 25 working catalog changes."
                >
                    <p className="text-sm text-muted-foreground">
                        Latest 25 working catalog changes.
                    </p>
                    {history.length === 0 && <p>No recorded changes.</p>}
                    <ol className="grid gap-3">
                        {history.map((event) => (
                            <li
                                className="grid gap-1 text-sm"
                                key={event.sequence}
                            >
                                <p className="font-medium">
                                    Version {event.sequence} · {event.action}
                                </p>
                                <p className="text-muted-foreground">
                                    Actor #{event.actor_id} ·{' '}
                                    <time dateTime={event.occurred_at}>
                                        {event.occurred_at}
                                    </time>
                                </p>
                                <p>
                                    {event.changed_sections.length > 0
                                        ? 'Changed: ' +
                                          event.changed_sections.join(', ')
                                        : 'No working fields changed.'}
                                </p>
                                <p className="break-words">{event.reason}</p>
                            </li>
                        ))}
                    </ol>
                </TaskSheet>
            </section>
        </div>
    );
}

export default function CatalogShow(props: Props) {
    return <CatalogDetail key={props.type + ':' + props.id} {...props} />;
}

CatalogShow.layout = {
    breadcrumbs: [{ title: 'Catalog', href: '/admin/catalog' }],
};
