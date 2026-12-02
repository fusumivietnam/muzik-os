import { Head, Link, useForm } from '@inertiajs/react';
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
    const form = useForm({
        metadata: working.metadata,
        expected: sequence,
        reason: '',
    });
    const stale = form.data.expected !== sequence;
    const base = '/admin/catalog/' + type;
    const title = working.metadata.display_name ?? working.metadata.title ?? id;

    return (
        <div className="flex flex-col gap-6 p-4 md:p-6">
            <Head title={String(title)} />
            <Link href={base} className="text-sm underline">
                Back to {type}
            </Link>
            <header className="grid gap-2">
                <p className="text-sm text-muted-foreground">
                    Working record #{id} · Version {sequence}
                </p>
                <h1 className="text-2xl font-semibold break-words">{title}</h1>
                <p className="text-sm">
                    {published
                        ? 'Eligible published snapshot exists'
                        : 'No eligible published snapshot'}
                </p>
            </header>
            <form
                className="grid gap-4 rounded-lg border p-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!canEdit || stale || form.processing) {
                        return;
                    }
                    form.patch(base + '/' + id, {
                        onSuccess: (page) => {
                            form.setData(
                                'expected',
                                Number(page.props.sequence),
                            );
                            form.reset('reason');
                        },
                    });
                }}
            >
                <h2 className="font-medium">Overview</h2>
                {stale && (
                    <div
                        role="alert"
                        className="grid gap-2 rounded-md border p-3"
                    >
                        <p>Your form is based on an older version.</p>
                        <p className="text-sm">
                            Compare the current values below before discarding
                            your draft.
                        </p>
                        <pre className="max-w-full overflow-x-auto text-xs break-all whitespace-pre-wrap">
                            {JSON.stringify(working.metadata, null, 2)}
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
                            Discard draft and load current values
                        </Button>
                    </div>
                )}
                {Object.entries(form.data.metadata).map(([field, value]) => (
                    <div key={field} className="grid gap-2">
                        <Label htmlFor={field}>
                            {field.replaceAll('_', ' ')}
                        </Label>
                        <Input
                            id={field}
                            disabled={!canEdit || stale}
                            value={value ?? ''}
                            onChange={(event) =>
                                form.setData('metadata', {
                                    ...form.data.metadata,
                                    [field]: event.target.value || null,
                                })
                            }
                        />
                    </div>
                ))}
                {canEdit && (
                    <>
                        <Label htmlFor="reason">Reason</Label>
                        <Input
                            id="reason"
                            required
                            maxLength={4000}
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                        />
                        {Object.entries(form.errors).map(([key, message]) => (
                            <InputError key={key} message={message} />
                        ))}
                        <Button
                            className="w-fit"
                            disabled={form.processing || stale}
                        >
                            Save working metadata
                        </Button>
                    </>
                )}
            </form>
            <RelationshipEditor
                key={type + ':' + id + ':' + sequence}
                base={base + '/' + id + '/relationships/'}
                working={working}
                sequence={sequence}
                canEdit={canEdit}
            />
            {canEdit && (
                <ClaimCreator
                    key={'claims:' + type + ':' + id + ':' + sequence}
                    base={base + '/' + id + '/provenance/'}
                    type={type}
                    sequence={sequence}
                    creditRoles={creditRoles}
                />
            )}
            <AssertionsPanel
                key={'assertions:' + type + ':' + id + ':' + sequence}
                base={base + '/' + id + '/provenance/'}
                assertions={assertions}
                sources={sources}
                sequence={sequence}
                canEdit={canEdit}
                canReview={canReview}
                verificationUrl={base + '/' + id + '/verification'}
            />
            <RevisionPanel
                base={base + '/' + id + '/revisions'}
                assertions={assertions}
                revisions={revisions}
                canEdit={canEdit}
                canReview={canReview}
                canPublish={canPublish}
            />
            <section className="grid gap-2 rounded-lg border p-4">
                <h2 className="font-medium">History</h2>
                <p className="text-sm text-muted-foreground">
                    Latest 25 working catalog changes.
                </p>
                {history.length === 0 && <p>No recorded changes.</p>}
                <ol className="grid gap-3">
                    {history.map((event) => (
                        <li className="grid gap-1 text-sm" key={event.sequence}>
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
            </section>
            <section className="grid gap-2 rounded-lg border p-4">
                <h2 className="font-medium">Eligible published snapshot</h2>
                {published ? (
                    <pre className="max-w-full overflow-x-auto text-xs break-all whitespace-pre-wrap">
                        {JSON.stringify(published, null, 2)}
                    </pre>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Not available.
                    </p>
                )}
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
