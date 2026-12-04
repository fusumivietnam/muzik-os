import { useForm } from '@inertiajs/react';
import { useId, useState } from 'react';
import type { Assertion } from '@/components/catalog/assertions-panel';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type Revision = {
    id: number;
    revision_no: number;
    payload: Record<string, unknown>;
    content_sha256: string;
    verification_ids: number[];
    sequence: number;
    status: string;
    events: {
        sequence: number;
        action: string;
        actor_id: number;
        reason: string;
        occurred_at: string;
    }[];
};

type Props = {
    base: string;
    assertions: Assertion[];
    revisions: Revision[];
    canEdit: boolean;
    canReview: boolean;
    canPublish: boolean;
};

function DraftForm({ base, assertions }: Pick<Props, 'base' | 'assertions'>) {
    const form = useForm<{ verification_ids: number[] }>({
        verification_ids: [],
    });
    const candidates = assertions.filter(
        (row) =>
            row.verification.current && row.verification.latest_id !== null,
    );

    return (
        <form
            className="grid gap-3 rounded-md border p-3"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(base, { onSuccess: () => form.reset() });
            }}
        >
            <h3 className="font-medium">Create publication draft</h3>
            <p className="text-sm text-muted-foreground">
                Select exact current verifications. The server checks required
                fields, relationships, conflicting selections and rights.
            </p>
            {candidates.length === 0 && <p>No eligible verifications.</p>}
            {candidates.map((row) => {
                const id = row.verification.latest_id;
                if (id === null) {
                    return null;
                }
                const selected = form.data.verification_ids.includes(id);

                return (
                    <label className="flex items-start gap-2 text-sm" key={id}>
                        <input
                            type="checkbox"
                            className="mt-1"
                            checked={selected}
                            onChange={(event) =>
                                form.setData(
                                    'verification_ids',
                                    event.target.checked
                                        ? [...form.data.verification_ids, id]
                                        : form.data.verification_ids.filter(
                                              (value) => value !== id,
                                          ),
                                )
                            }
                        />
                        <span className="min-w-0 break-words">
                            #{id} · {row.label} · {JSON.stringify(row.value)}
                        </span>
                    </label>
                );
            })}
            {Object.entries(form.errors).map(([key, message]) => (
                <InputError key={key} message={message} />
            ))}
            <Button
                className="w-fit"
                disabled={
                    form.processing ||
                    form.data.verification_ids.length === 0 ||
                    form.data.verification_ids.length > 200
                }
            >
                Create draft
            </Button>
        </form>
    );
}

function TransitionForm({
    base,
    revision,
    action,
    active,
}: {
    base: string;
    revision: Revision;
    action: string;
    active: number | null;
}) {
    const prefix = useId();
    const [confirmOpen, setConfirmOpen] = useState(false);
    const form = useForm({
        action,
        expected: revision.sequence,
        expected_active_revision: active,
        reason: '',
    });
    const requiresConfirmation =
        action === 'published' || action === 'withdrawn';
    const submit = () =>
        form.post(base + '/' + revision.id + '/transition', {
            onSuccess: () => setConfirmOpen(false),
        });
    const labels: Record<string, string> = {
        submitted: 'Submit for review',
        accepted: 'Accept revision',
        rejected: 'Reject revision',
        published: 'Publish revision',
        withdrawn: 'Withdraw revision',
    };

    return (
        <form
            className="grid gap-2 border-t pt-3"
            onSubmit={(event) => {
                event.preventDefault();
                if (requiresConfirmation) {
                    setConfirmOpen(true);
                    return;
                }
                submit();
            }}
        >
            <Label htmlFor={prefix}>{labels[action]} reason</Label>
            <Input
                id={prefix}
                required
                maxLength={4000}
                value={form.data.reason}
                onChange={(event) => form.setData('reason', event.target.value)}
            />
            {action === 'published' && active !== null && (
                <p className="text-sm">
                    Replaces active revision #{active} if eligible.
                </p>
            )}
            {Object.entries(form.errors).map(([key, message]) => (
                <InputError key={key} message={message} />
            ))}
            <Button className="w-fit" disabled={form.processing}>
                {labels[action]}
            </Button>
            {requiresConfirmation && (
                <Dialog open={confirmOpen} onOpenChange={setConfirmOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                Confirm{' '}
                                {action === 'published'
                                    ? 'publication'
                                    : 'withdrawal'}
                            </DialogTitle>
                            <DialogDescription>
                                {action === 'published'
                                    ? 'This publishes the accepted immutable revision and replaces the active publication when applicable.'
                                    : 'This withdraws the active publication and removes its eligible projection.'}{' '}
                                Your reason will be recorded in the revision
                                history.
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancel
                                </Button>
                            </DialogClose>
                            <Button
                                type="button"
                                variant={
                                    action === 'withdrawn'
                                        ? 'destructive'
                                        : 'default'
                                }
                                disabled={
                                    form.processing || !form.data.reason.trim()
                                }
                                onClick={submit}
                            >
                                Confirm{' '}
                                {action === 'published'
                                    ? 'publish'
                                    : 'withdraw'}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </form>
    );
}

export default function RevisionPanel({
    base,
    assertions,
    revisions,
    canEdit,
    canReview,
    canPublish,
}: Props) {
    const active = revisions.find((row) => row.status === 'published');
    const activeId = active?.id ?? null;

    return (
        <section className="grid gap-4 rounded-lg border p-4">
            <h2 className="font-medium">Review &amp; publication</h2>
            <p className="text-sm text-muted-foreground">
                Revision lifecycle is separate from live eligibility. A
                published revision may be blocked by rights or dependencies.
            </p>
            {canEdit && <DraftForm base={base} assertions={assertions} />}
            {revisions.length === 0 && <p>No revisions.</p>}
            {revisions.map((revision) => {
                const actions =
                    revision.status === 'draft' && canEdit
                        ? ['submitted']
                        : revision.status === 'submitted' && canReview
                          ? ['accepted', 'rejected']
                          : revision.status === 'accepted' && canPublish
                            ? ['published']
                            : revision.status === 'published' && canPublish
                              ? ['withdrawn']
                              : [];

                return (
                    <article
                        className="grid gap-3 rounded-md border p-3"
                        key={revision.id}
                    >
                        <h3 className="font-medium">
                            Revision {revision.revision_no} · {revision.status}
                        </h3>
                        <details className="grid gap-2 text-sm">
                            <summary className="cursor-pointer font-medium">
                                Technical details
                            </summary>
                            <p className="text-sm break-all">
                                SHA-256: {revision.content_sha256}
                            </p>
                            <p className="text-sm break-words">
                                Manifest: {revision.verification_ids.join(', ')}
                            </p>
                            <pre className="max-w-full overflow-x-auto text-xs break-all whitespace-pre-wrap">
                                {JSON.stringify(revision.payload, null, 2)}
                            </pre>
                        </details>
                        <ol className="grid gap-2 text-sm">
                            {revision.events.map((event) => (
                                <li key={event.sequence}>
                                    <p>
                                        {event.action} · Actor #{event.actor_id}{' '}
                                        · {event.occurred_at}
                                    </p>
                                    <p className="break-words">
                                        {event.reason}
                                    </p>
                                </li>
                            ))}
                        </ol>
                        {actions.map((action) => (
                            <TransitionForm
                                key={
                                    action +
                                    ':' +
                                    revision.sequence +
                                    ':' +
                                    activeId
                                }
                                base={base}
                                revision={revision}
                                action={action}
                                active={activeId}
                            />
                        ))}
                    </article>
                );
            })}
        </section>
    );
}
