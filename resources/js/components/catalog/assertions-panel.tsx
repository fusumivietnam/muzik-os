import { useForm } from '@inertiajs/react';
import { useId } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type SourceOption = { id: number; title: string };
export type Assertion = {
    id: number;
    type: string;
    label: string;
    value: unknown;
    evidence_status: string;
    latest_decision: string | null;
    evidence: {
        id: number;
        locator: string;
        stance: string;
        source: SourceOption;
    }[];
};

type Props = {
    base: string;
    assertions: Assertion[];
    sources: SourceOption[];
    sequence: number;
    canEdit: boolean;
};

function EvidenceForm({
    base,
    assertion,
    sources,
    sequence,
}: Omit<Props, 'assertions' | 'canEdit'> & { assertion: Assertion }) {
    const prefix = useId();
    const form = useForm({
        claim_type: assertion.type,
        claim_id: assertion.id,
        expected: sequence,
        source_id: '',
        locator: '',
        stance: 'supports',
        reason: '',
    });

    return (
        <form
            className="grid gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(base + 'evidence');
            }}
        >
            <Label htmlFor={prefix + '-source'}>Existing source</Label>
            <select
                id={prefix + '-source'}
                className="rounded-md border bg-background p-2 text-sm"
                required
                value={form.data.source_id}
                onChange={(event) =>
                    form.setData('source_id', event.target.value)
                }
            >
                <option value="">Select source</option>
                {sources.map((source) => (
                    <option key={source.id} value={source.id}>
                        #{source.id} · {source.title}
                    </option>
                ))}
            </select>
            <Label htmlFor={prefix + '-locator'}>Locator</Label>
            <Input
                id={prefix + '-locator'}
                required
                maxLength={512}
                value={form.data.locator}
                onChange={(event) =>
                    form.setData('locator', event.target.value)
                }
            />
            <Label htmlFor={prefix + '-stance'}>Stance</Label>
            <select
                id={prefix + '-stance'}
                className="rounded-md border bg-background p-2 text-sm"
                value={form.data.stance}
                onChange={(event) =>
                    form.setData('stance', event.target.value)
                }
            >
                <option value="supports">Supports</option>
                <option value="disputes">Disputes</option>
                <option value="mentions">Mentions</option>
            </select>
            <Label htmlFor={prefix + '-reason'}>Reason</Label>
            <Input
                id={prefix + '-reason'}
                required
                maxLength={4000}
                value={form.data.reason}
                onChange={(event) => form.setData('reason', event.target.value)}
            />
            {Object.entries(form.errors).map(([key, message]) => (
                <InputError key={key} message={message} />
            ))}
            <Button className="w-fit" disabled={form.processing}>
                Add evidence
            </Button>
        </form>
    );
}

export default function AssertionsPanel({
    base,
    assertions,
    sources,
    sequence,
    canEdit,
}: Props) {
    return (
        <section className="grid gap-4 rounded-lg border p-4">
            <h2 className="font-medium">Assertions &amp; evidence</h2>
            <p className="text-sm text-muted-foreground">
                Evidence support is not verification or publication eligibility.
                Latest decisions may be stale.
            </p>
            {assertions.length === 0 && <p>No assertions.</p>}
            {assertions.map((assertion) => (
                <article
                    className="grid gap-3 rounded-md border p-3"
                    key={assertion.type + ':' + assertion.id}
                >
                    <h3 className="font-medium">
                        {assertion.type} #{assertion.id} · {assertion.label}
                    </h3>
                    <pre className="max-w-full overflow-x-auto text-xs break-all whitespace-pre-wrap">
                        {JSON.stringify(assertion.value, null, 2)}
                    </pre>
                    <p className="text-sm">
                        Evidence: {assertion.evidence_status} · Latest decision:{' '}
                        {assertion.latest_decision ?? 'None'}
                    </p>
                    {assertion.evidence.length === 0 && <p>No evidence.</p>}
                    <ul className="grid gap-2 text-sm">
                        {assertion.evidence.map((row) => (
                            <li className="break-words" key={row.id}>
                                {row.stance} · {row.source.title} · {row.locator}
                            </li>
                        ))}
                    </ul>
                    {canEdit && sources.length > 0 && (
                        <EvidenceForm
                            base={base}
                            assertion={assertion}
                            sources={sources}
                            sequence={sequence}
                        />
                    )}
                </article>
            ))}
            {canEdit && sources.length === 0 && (
                <p className="text-sm">No existing sources available.</p>
            )}
        </section>
    );
}
