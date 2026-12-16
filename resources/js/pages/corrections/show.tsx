import { Head, Link } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    categoryLabel,
    correctionCommand,
    fieldClass,
    valueLabel,
} from './shared';
import type { CorrectionValue } from './shared';

type Props = {
    correction: {
        id: number;
        target: { type: string; id: number };
        category: string;
        proposed_value: CorrectionValue;
        explanation: string;
        evidence_reference: string | null;
        submitted_at: string;
        submitted: Record<string, CorrectionValue>;
        current: Record<string, CorrectionValue> | null;
        stale: boolean;
        sequence: number;
        event: {
            decision: string;
            actor_id: number;
            reason: string;
            occurred_at: string;
        } | null;
        context: string | null;
    };
};

export default function CorrectionShow({ correction }: Props) {
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const lock = useRef(false);
    const errorRef = useRef<HTMLParagraphElement>(null);
    const category = correction.category;
    const base = '/admin/corrections/' + correction.id;
    const fields = [
        ...new Set([
            ...Object.keys(correction.submitted),
            ...Object.keys(correction.current ?? {}),
        ]),
    ];
    async function decide(decision: 'accepted' | 'rejected') {
        if (
            lock.current ||
            !reason.trim() ||
            (decision === 'accepted' && correction.stale)
        ) {
            return;
        }
        lock.current = true;
        setBusy(true);
        setError('');
        const result = await correctionCommand(base + '/decision', {
            expected_sequence: correction.sequence,
            context: correction.context,
            decision,
            reason,
        });
        if (result === null) {
            window.location.assign(base);
            return;
        }
        setError(result);
        setBusy(false);
        lock.current = false;
        requestAnimationFrame(() => errorRef.current?.focus());
    }

    return (
        <div className="mx-auto grid w-full max-w-4xl min-w-0 gap-6 p-4 md:p-8">
            <Head title={'Correction #' + correction.id} />
            <Link href="/admin/corrections" className="text-sm underline">
                Corrections
            </Link>
            <h1 className="text-2xl font-semibold">
                Correction #{correction.id}
            </h1>
            <p className="text-sm text-muted-foreground">
                {correction.target.type} #{correction.target.id} ·{' '}
                {categoryLabel(category)} ·{' '}
                {correction.event?.decision ?? 'pending'}
            </p>
            {correction.stale && (
                <p role="status" className="rounded-md border p-3">
                    Submitted revision is no longer current or eligible.
                    Acceptance is unavailable.
                </p>
            )}
            <section
                aria-label="Value comparison"
                className="grid gap-3 sm:grid-cols-2"
            >
                <div className="min-w-0 rounded-md border p-4 break-words">
                    <h2 className="mb-2 font-semibold">Submitted context</h2>
                    {fields.map((field) => (
                        <p key={field}>
                            {categoryLabel(field)}:{' '}
                            {valueLabel(correction.submitted[field])}
                        </p>
                    ))}
                </div>
                <div className="min-w-0 rounded-md border p-4 break-words">
                    <h2 className="mb-2 font-semibold">
                        Current published context
                    </h2>
                    {correction.current === null ? (
                        <p>Unavailable</p>
                    ) : (
                        fields.map((field) => (
                            <p key={field}>
                                {categoryLabel(field)}:{' '}
                                {valueLabel(correction.current?.[field])}
                            </p>
                        ))
                    )}
                </div>
                <div className="min-w-0 rounded-md border p-4 break-words sm:col-span-2">
                    <h2 className="font-semibold">Proposed value</h2>
                    <p>
                        {category.endsWith('_context')
                            ? 'See explanation'
                            : valueLabel(correction.proposed_value)}
                    </p>
                </div>
            </section>
            <section className="grid gap-2 break-words">
                <h2 className="font-semibold">Explanation</h2>
                <p className="whitespace-pre-wrap">{correction.explanation}</p>
                <h2 className="font-semibold">
                    Evidence reference (unverified)
                </h2>
                <p className="whitespace-pre-wrap">
                    {correction.evidence_reference ?? 'Not provided'}
                </p>
            </section>
            {correction.event ? (
                <section className="grid gap-2 rounded-md border p-4 break-words">
                    <h2 className="font-semibold">Recorded decision</h2>
                    <p>
                        {correction.event.decision} · Actor #
                        {correction.event.actor_id}
                    </p>
                    <time dateTime={correction.event.occurred_at}>
                        {correction.event.occurred_at}
                    </time>
                    <p className="whitespace-pre-wrap">
                        {correction.event.reason}
                    </p>
                </section>
            ) : (
                <form
                    className="grid gap-3"
                    onSubmit={(event) => event.preventDefault()}
                >
                    <p className="text-sm text-muted-foreground">
                        Acceptance does not verify or publish an assertion.
                    </p>
                    <Label htmlFor="decision-reason">Decision reason</Label>
                    <textarea
                        id="decision-reason"
                        className={fieldClass}
                        rows={4}
                        required
                        maxLength={2000}
                        value={reason}
                        disabled={busy}
                        onChange={(event) => setReason(event.target.value)}
                    />
                    {error && (
                        <p
                            ref={errorRef}
                            tabIndex={-1}
                            role="alert"
                            className="text-sm text-destructive"
                        >
                            {error}
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy || !reason.trim()}
                            onClick={() => void decide('rejected')}
                        >
                            Reject
                        </Button>
                        <Button
                            type="button"
                            disabled={
                                busy || !reason.trim() || correction.stale
                            }
                            onClick={() => void decide('accepted')}
                        >
                            Accept proposal
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}

CorrectionShow.layout = {
    breadcrumbs: [{ title: 'Corrections', href: '/admin/corrections' }],
};
