import { Head, Link } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PublicLayout from '../discovery/layout';
import {
    categoryLabel,
    correctionCommand,
    fieldClass,
    valueLabel,
} from './shared';
import type { CorrectionValue } from './shared';

type Props = {
    form: {
        type: string;
        id: number;
        fields: Record<string, CorrectionValue>;
        categories: string[];
        context: string;
    };
};

export default function CorrectionForm({ form }: Props) {
    const [category, setCategory] = useState(form.categories[0] ?? '');
    const [value, setValue] = useState('');
    const [month, setMonth] = useState('');
    const [day, setDay] = useState('');
    const [explanation, setExplanation] = useState('');
    const [evidence, setEvidence] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const lock = useRef(false);
    const errorRef = useRef<HTMLParagraphElement>(null);
    const base = `/${form.type}/${form.id}`;
    const contextual = category.endsWith('_context');

    return (
        <PublicLayout>
            <Head title="Suggest a correction" />
            <div className="mx-auto grid max-w-xl min-w-0 gap-5">
                <Link href={base} className="text-sm underline">
                    Back to record
                </Link>
                <h1 className="text-2xl font-semibold">Suggest a correction</h1>
                <p className="break-words">
                    {valueLabel(form.fields.display_name ?? form.fields.title)}
                </p>
                <p className="text-sm text-muted-foreground">
                    Corrections are reviewed privately. Submitting does not
                    change published information. Do not include personal
                    information or copyrighted excerpts.
                </p>
                <form
                    className="grid gap-4"
                    onSubmit={async (event) => {
                        event.preventDefault();
                        if (lock.current) {
                            return;
                        }
                        lock.current = true;
                        setBusy(true);
                        setError('');
                        let proposed: CorrectionValue = value;
                        if (contextual) {
                            proposed = null;
                        } else if (category === 'duration_ms') {
                            proposed = Number(value);
                        } else if (category === 'release_date') {
                            proposed = {
                                year: Number(value),
                                ...(month ? { month: Number(month) } : {}),
                                ...(day ? { day: Number(day) } : {}),
                            };
                        }
                        const result = await correctionCommand(
                            base + '/corrections',
                            {
                                context: form.context,
                                category,
                                proposed_value: proposed,
                                explanation,
                                evidence_reference: evidence.trim() || null,
                            },
                        );
                        if (result === null) {
                            window.location.assign(base);
                            return;
                        }
                        setError(result);
                        setBusy(false);
                        lock.current = false;
                        requestAnimationFrame(() => errorRef.current?.focus());
                    }}
                >
                    <Label htmlFor="correction-category">
                        Field to correct
                    </Label>
                    <select
                        id="correction-category"
                        className={fieldClass}
                        value={category}
                        disabled={busy}
                        onChange={(event) => {
                            setCategory(event.target.value);
                            setValue('');
                            setMonth('');
                            setDay('');
                        }}
                    >
                        {form.categories.map((item) => (
                            <option key={item} value={item}>
                                {categoryLabel(item)}
                            </option>
                        ))}
                    </select>
                    {!contextual && (
                        <>
                            <div className="grid gap-1 rounded-md border p-3 break-words">
                                <p className="text-sm text-muted-foreground">
                                    Current published value
                                </p>
                                <p>{valueLabel(form.fields[category])}</p>
                            </div>
                            <Label htmlFor="correction-value">
                                {category === 'release_date'
                                    ? 'Proposed year'
                                    : 'Proposed value'}
                            </Label>
                            <Input
                                id="correction-value"
                                type={
                                    category === 'release_date' ||
                                    category === 'duration_ms'
                                        ? 'number'
                                        : 'text'
                                }
                                min={1}
                                max={
                                    category === 'release_date'
                                        ? 9999
                                        : 2147483647
                                }
                                step={1}
                                maxLength={
                                    category === 'kind' ||
                                    category === 'release_type'
                                        ? 32
                                        : 255
                                }
                                required
                                disabled={busy}
                                value={value}
                                onChange={(event) =>
                                    setValue(event.target.value)
                                }
                            />
                            {category === 'release_date' && (
                                <>
                                    <Label htmlFor="correction-month">
                                        Month (optional)
                                    </Label>
                                    <Input
                                        id="correction-month"
                                        type="number"
                                        min={1}
                                        max={12}
                                        step={1}
                                        disabled={busy}
                                        value={month}
                                        onChange={(event) =>
                                            setMonth(event.target.value)
                                        }
                                    />
                                    <Label htmlFor="correction-day">
                                        Day (optional)
                                    </Label>
                                    <Input
                                        id="correction-day"
                                        type="number"
                                        min={1}
                                        max={31}
                                        step={1}
                                        disabled={busy}
                                        value={day}
                                        onChange={(event) =>
                                            setDay(event.target.value)
                                        }
                                    />
                                </>
                            )}
                        </>
                    )}
                    <Label htmlFor="correction-explanation">Explanation</Label>
                    <textarea
                        id="correction-explanation"
                        className={fieldClass}
                        rows={4}
                        required
                        maxLength={2000}
                        disabled={busy}
                        value={explanation}
                        onChange={(event) => setExplanation(event.target.value)}
                    />
                    <Label htmlFor="correction-evidence">
                        Evidence reference (optional)
                    </Label>
                    <textarea
                        id="correction-evidence"
                        className={fieldClass}
                        rows={3}
                        maxLength={1000}
                        disabled={busy}
                        value={evidence}
                        onChange={(event) => setEvidence(event.target.value)}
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
                        <Button type="submit" disabled={busy}>
                            {busy ? 'Submitting…' : 'Submit correction'}
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={base}>Cancel</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </PublicLayout>
    );
}
