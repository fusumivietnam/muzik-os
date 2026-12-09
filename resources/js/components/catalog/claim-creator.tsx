import { useForm } from '@inertiajs/react';
import { useId, useState } from 'react';
import RecordSelector from '@/components/catalog/record-selector';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type CreditRoleOption = { id: number; label: string };

type Field = {
    name: string;
    label: string;
    numeric?: boolean;
    optional?: boolean;
};

type Choice = {
    name: string;
    label: string;
    command: string;
    fixed: Record<string, string>;
    fields: Field[];
};

type Props = {
    base: string;
    type: string;
    sequence: number;
    creditRoles: CreditRoleOption[];
};

function metadataChoice(name: string, label: string, numeric = false): Choice {
    return {
        name,
        label,
        command: 'metadata-claim',
        fixed: { field: name },
        fields: [{ name: 'value', label, numeric }],
    };
}

function choices(type: string): Choice[] {
    if (type === 'artists') {
        return [
            metadataChoice('display_name', 'Artist name'),
            metadataChoice('kind', 'Artist kind'),
            {
                name: 'alias',
                label: 'Alias assertion',
                command: 'relationship-claim',
                fixed: { kind: 'alias' },
                fields: [
                    {
                        name: 'artist_alias_id',
                        label: 'Alias ID',
                        numeric: true,
                    },
                    { name: 'asserted_alias', label: 'Asserted spelling' },
                ],
            },
        ];
    }

    const billingKind =
        type === 'releases' ? 'release_billing' : 'recording_billing';
    const result: Choice[] = [
        metadataChoice('title', 'Title'),
        {
            name: 'listening_links',
            label: 'Listening link assertion',
            command: 'metadata-claim',
            fixed: { field: 'listening_links' },
            fields: [],
        },
        {
            name: 'billing',
            label: 'Billing assertion',
            command: 'relationship-claim',
            fixed: { kind: billingKind },
            fields: [
                { name: 'billed_artist_id', label: 'Artist ID', numeric: true },
                { name: 'asserted_position', label: 'Position', numeric: true },
            ],
        },
        {
            name: 'credit',
            label: 'Credit assertion',
            command: 'credit',
            fixed: {},
            fields: [
                { name: 'artist_id', label: 'Artist ID', numeric: true },
                { name: 'credit_role_id', label: 'Credit role' },
            ],
        },
    ];
    if (type === 'recordings') {
        result.push(metadataChoice('duration_ms', 'Duration (ms)', true));
    } else {
        result.push(metadataChoice('release_type', 'Release type'), {
            name: 'release_date',
            label: 'Release date assertion',
            command: 'metadata-claim',
            fixed: { field: 'release_date' },
            fields: [
                { name: 'year', label: 'Year', numeric: true },
                {
                    name: 'month',
                    label: 'Month',
                    numeric: true,
                    optional: true,
                },
                { name: 'day', label: 'Day', numeric: true, optional: true },
            ],
        });
        result.push({
            name: 'track',
            label: 'Track placement assertion',
            command: 'relationship-claim',
            fixed: { kind: 'track_placement' },
            fields: [
                { name: 'track_id', label: 'Placement ID', numeric: true },
                {
                    name: 'asserted_recording_id',
                    label: 'Recording ID',
                    numeric: true,
                },
                {
                    name: 'asserted_medium_no',
                    label: 'Medium',
                    numeric: true,
                },
                { name: 'asserted_position', label: 'Position', numeric: true },
                {
                    name: 'asserted_display_title',
                    label: 'Display title',
                    optional: true,
                },
            ],
        });
    }
    return result;
}

function ClaimForm({
    base,
    sequence,
    creditRoles,
    choice,
}: Omit<Props, 'type'> & { choice: Choice }) {
    const prefix = useId();
    const form = useForm<Record<string, string | number>>({
        expected: sequence,
        reason: '',
        ...choice.fixed,
        ...Object.fromEntries(choice.fields.map((field) => [field.name, ''])),
    });

    return (
        <form
            className="grid gap-3"
            onSubmit={(event) => {
                event.preventDefault();
                if (choice.name === 'release_date') {
                    form.transform(({ year, month, day, ...data }) => ({
                        ...data,
                        value: {
                            year,
                            month: month || null,
                            day: day || null,
                        },
                    }));
                }
                form.post(base + choice.command);
            }}
        >
            {choice.fields.map((field) => (
                <div className="grid gap-2" key={field.name}>
                    <Label htmlFor={prefix + field.name}>{field.label}</Label>
                    {field.name === 'credit_role_id' ? (
                        <select
                            id={prefix + field.name}
                            required
                            className="rounded-md border bg-background p-2 text-sm"
                            value={form.data[field.name]}
                            onChange={(event) =>
                                form.setData(field.name, event.target.value)
                            }
                        >
                            <option value="">Select existing role</option>
                            {creditRoles.map((role) => (
                                <option key={role.id} value={role.id}>
                                    {role.label}
                                </option>
                            ))}
                        </select>
                    ) : field.name === 'artist_id' ||
                      field.name === 'billed_artist_id' ||
                      field.name === 'asserted_recording_id' ? (
                        <RecordSelector
                            id={prefix + field.name}
                            type={
                                field.name === 'asserted_recording_id'
                                    ? 'recordings'
                                    : 'artists'
                            }
                            value={String(form.data[field.name])}
                            onChange={(value) =>
                                form.setData(field.name, value)
                            }
                        />
                    ) : (
                        <Input
                            id={prefix + field.name}
                            type={field.numeric ? 'number' : 'text'}
                            min={field.numeric ? 1 : undefined}
                            step={field.numeric ? 1 : undefined}
                            required={!field.optional}
                            value={form.data[field.name]}
                            onChange={(event) =>
                                form.setData(field.name, event.target.value)
                            }
                        />
                    )}
                </div>
            ))}
            <Label htmlFor={prefix + 'reason'}>Reason</Label>
            <Input
                id={prefix + 'reason'}
                required
                maxLength={4000}
                value={form.data.reason}
                onChange={(event) => form.setData('reason', event.target.value)}
            />
            {Object.entries(form.errors).map(([key, message]) => (
                <InputError key={key} message={message} />
            ))}
            <Button className="w-fit" disabled={form.processing}>
                Create assertion
            </Button>
        </form>
    );
}

type ListeningEntry = {
    provider: string;
    provider_target_id: string;
    url: string;
};

function emptyListeningEntry(): ListeningEntry {
    return { provider: '', provider_target_id: '', url: '' };
}

function ListeningClaimForm({
    base,
    sequence,
}: Pick<Props, 'base' | 'sequence'>) {
    const prefix = useId();
    const form = useForm({
        expected: sequence,
        reason: '',
        field: 'listening_links',
        value: [emptyListeningEntry()],
    });
    const fields = [
        { name: 'provider', label: 'Approved provider code', limit: 32 },
        { name: 'provider_target_id', label: 'Provider target ID', limit: 128 },
        { name: 'url', label: 'Canonical HTTPS URL', limit: 512 },
    ] as const;

    return (
        <form
            className="grid gap-3"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(base + 'metadata-claim');
            }}
        >
            <p className="text-sm text-muted-foreground">
                Only approved providers are accepted. Evidence must support
                every destination in this assertion.
            </p>
            {form.data.value.map((entry, index) => (
                <fieldset
                    key={index}
                    className="grid gap-2 rounded-md border p-3"
                >
                    <legend>Destination {index + 1}</legend>
                    {fields.map((field) => (
                        <div key={field.name} className="grid gap-2">
                            <Label htmlFor={prefix + index + field.name}>
                                {field.label}
                            </Label>
                            <Input
                                id={prefix + index + field.name}
                                required
                                maxLength={field.limit}
                                value={entry[field.name]}
                                onChange={(event) =>
                                    form.setData(
                                        'value',
                                        form.data.value.map((row, position) =>
                                            position === index
                                                ? {
                                                      ...row,
                                                      [field.name]:
                                                          event.target.value,
                                                  }
                                                : row,
                                        ),
                                    )
                                }
                            />
                        </div>
                    ))}
                    <Button
                        type="button"
                        variant="outline"
                        disabled={
                            form.data.value.length === 1 || form.processing
                        }
                        onClick={() =>
                            form.setData(
                                'value',
                                form.data.value.filter(
                                    (_, position) => position !== index,
                                ),
                            )
                        }
                    >
                        Remove destination
                    </Button>
                </fieldset>
            ))}
            <Button
                type="button"
                variant="outline"
                disabled={form.data.value.length >= 8 || form.processing}
                onClick={() =>
                    form.setData('value', [
                        ...form.data.value,
                        emptyListeningEntry(),
                    ])
                }
            >
                Add destination
            </Button>
            <Label htmlFor={prefix + 'reason'}>Reason</Label>
            <Input
                id={prefix + 'reason'}
                required
                maxLength={4000}
                value={form.data.reason}
                onChange={(event) => form.setData('reason', event.target.value)}
            />
            {Object.entries(form.errors).map(([key, message]) => (
                <InputError key={key} message={message} />
            ))}
            <Button className="w-fit" disabled={form.processing}>
                Create assertion
            </Button>
        </form>
    );
}

export default function ClaimCreator({
    base,
    type,
    sequence,
    creditRoles,
}: Props) {
    const options = choices(type);
    const [selected, setSelected] = useState('');
    const choice = options.find((option) => option.name === selected);

    return (
        <section className="grid gap-3 rounded-lg border p-4">
            <h2 className="font-medium">Propose assertion</h2>
            <p className="text-sm text-muted-foreground">
                Enter exact asserted values and existing record IDs. This does
                not verify or publish a claim.
            </p>
            <Label htmlFor="assertion-kind">Assertion type</Label>
            <select
                id="assertion-kind"
                className="rounded-md border bg-background p-2 text-sm"
                value={selected}
                onChange={(event) => setSelected(event.target.value)}
            >
                <option value="">Select assertion type</option>
                {options.map((option) => (
                    <option key={option.name} value={option.name}>
                        {option.label}
                    </option>
                ))}
            </select>
            {choice?.name === 'listening_links' ? (
                <ListeningClaimForm
                    key={sequence}
                    base={base}
                    sequence={sequence}
                />
            ) : (
                choice && (
                    <ClaimForm
                        key={choice.name}
                        base={base}
                        sequence={sequence}
                        creditRoles={creditRoles}
                        choice={choice}
                    />
                )
            )}
        </section>
    );
}
