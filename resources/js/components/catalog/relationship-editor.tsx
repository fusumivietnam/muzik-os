import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import TaskSheet from '@/components/catalog/task-sheet';
import RecordSelector from '@/components/catalog/record-selector';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Working = {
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
type Props = {
    base: string;
    working: Working;
    artistNames: Record<number, string>;
    recordingNames: Record<number, string>;
    sequence: number;
    canEdit: boolean;
};
type Field = {
    name: string;
    label: string;
    numeric?: boolean;
    optional?: boolean;
};

function AddRelationship({
    base,
    sequence,
    command,
    fields,
}: {
    base: string;
    sequence: number;
    command: string;
    fields: Field[];
}) {
    const form = useForm<Record<string, string | number>>({
        expected: sequence,
        reason: '',
        ...Object.fromEntries(fields.map((field) => [field.name, ''])),
    });

    return (
        <form
            className="grid gap-3 border-b pb-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(base + command);
            }}
        >
            <h3 className="font-medium">Add or edit {command}</h3>
            {fields.map((field) => (
                <div className="grid gap-2" key={field.name}>
                    <Label htmlFor={command + '-' + field.name}>
                        {field.label}
                    </Label>
                    {field.name === 'artist_id' ||
                    field.name === 'recording_id' ? (
                        <RecordSelector
                            id={command + '-' + field.name}
                            type={
                                field.name === 'artist_id'
                                    ? 'artists'
                                    : 'recordings'
                            }
                            value={String(form.data[field.name])}
                            onChange={(value) =>
                                form.setData(field.name, value)
                            }
                        />
                    ) : (
                        <Input
                            id={command + '-' + field.name}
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
            <Label htmlFor={command + '-reason'}>Reason</Label>
            <Input
                id={command + '-reason'}
                required
                maxLength={4000}
                value={form.data.reason}
                onChange={(event) => form.setData('reason', event.target.value)}
            />
            {Object.entries(form.errors).map(([key, message]) => (
                <InputError key={key} message={message} />
            ))}
            <Button className="w-fit" disabled={form.processing}>
                Save {command}
            </Button>
        </form>
    );
}

function OrderEditor({
    base,
    sequence,
    command,
    rows,
    names,
}: {
    base: string;
    sequence: number;
    command: string;
    names: Record<number, string>;
    rows: { id: number; position: number; medium_no?: number }[];
}) {
    const form = useForm({ expected: sequence, rows, reason: '' });
    const [confirmed, setConfirmed] = useState(false);
    const neighbor = (row: (typeof rows)[number], direction: -1 | 1) => {
        const group = form.data.rows
            .filter(
                (item) =>
                    row.medium_no === undefined ||
                    item.medium_no === row.medium_no,
            )
            .sort((a, b) => a.position - b.position);
        const index = group.findIndex((item) => item.id === row.id);

        return group[index + direction];
    };
    const move = (row: (typeof rows)[number], direction: -1 | 1) => {
        const adjacent = neighbor(row, direction);

        if (!adjacent) {
            return;
        }

        form.setData(
            'rows',
            form.data.rows.map((item) =>
                item.id === row.id
                    ? { ...item, position: adjacent.position }
                    : item.id === adjacent.id
                      ? { ...item, position: row.position }
                      : item,
            ),
        );
        setConfirmed(false);
    };

    return (
        <form
            className="grid gap-3 border-b pb-4"
            onSubmit={(event) => {
                event.preventDefault();
                if (confirmed) {
                    form.post(base + command);
                }
            }}
        >
            <h3 className="font-medium">
                Reorder {command === 'track-order' ? 'tracks' : 'billing'}
            </h3>
            {[...form.data.rows]
                .sort(
                    (a, b) =>
                        (a.medium_no ?? 0) - (b.medium_no ?? 0) ||
                        a.position - b.position ||
                        a.id - b.id,
                )
                .map((row) => (
                    <div className="grid gap-2 sm:grid-cols-3" key={row.id}>
                        <div className="min-w-0 self-center text-sm">
                            <p className="font-medium break-words">
                                {names[row.id] ?? 'Record'}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                #{row.id}
                            </p>
                        </div>
                        {row.medium_no !== undefined && (
                            <div className="grid gap-1">
                                <Label htmlFor={command + '-medium-' + row.id}>
                                    Medium
                                </Label>
                                <Input
                                    id={command + '-medium-' + row.id}
                                    type="number"
                                    min={1}
                                    required
                                    value={row.medium_no}
                                    onChange={(event) => {
                                        setConfirmed(false);
                                        form.setData(
                                            'rows',
                                            form.data.rows.map((item) =>
                                                item.id === row.id
                                                    ? {
                                                          ...item,
                                                          medium_no: Number(
                                                              event.target
                                                                  .value,
                                                          ),
                                                      }
                                                    : item,
                                            ),
                                        );
                                    }}
                                />
                            </div>
                        )}
                        <div className="grid gap-1">
                            <Label htmlFor={command + '-position-' + row.id}>
                                Position
                            </Label>
                            <Input
                                id={command + '-position-' + row.id}
                                type="number"
                                min={1}
                                required
                                value={row.position}
                                onChange={(event) => {
                                    setConfirmed(false);
                                    form.setData(
                                        'rows',
                                        form.data.rows.map((item) =>
                                            item.id === row.id
                                                ? {
                                                      ...item,
                                                      position: Number(
                                                          event.target.value,
                                                      ),
                                                  }
                                                : item,
                                        ),
                                    );
                                }}
                            />
                            <div className="flex flex-wrap gap-1">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    aria-label={'Move #' + row.id + ' up'}
                                    disabled={!neighbor(row, -1)}
                                    onClick={() => move(row, -1)}
                                >
                                    Move up
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    aria-label={'Move #' + row.id + ' down'}
                                    disabled={!neighbor(row, 1)}
                                    onClick={() => move(row, 1)}
                                >
                                    Move down
                                </Button>
                            </div>
                        </div>
                    </div>
                ))}
            <Label htmlFor={command + '-reason'}>Reason</Label>
            <Input
                id={command + '-reason'}
                required
                maxLength={4000}
                value={form.data.reason}
                onChange={(event) => form.setData('reason', event.target.value)}
            />
            <label className="flex items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    checked={confirmed}
                    onChange={(event) => setConfirmed(event.target.checked)}
                />
                Confirm complete working order
            </label>
            {Object.entries(form.errors).map(([key, message]) => (
                <InputError key={key} message={message} />
            ))}
            <Button className="w-fit" disabled={!confirmed || form.processing}>
                Save order
            </Button>
        </form>
    );
}

export default function RelationshipEditor({
    base,
    working,
    artistNames,
    recordingNames,
    sequence,
    canEdit,
}: Props) {
    const trackGroups = (working.tracks ?? []).reduce<
        { mediumNo: number; tracks: NonNullable<Working['tracks']> }[]
    >((groups, track) => {
        const group = groups.find((item) => item.mediumNo === track.medium_no);

        if (group) {
            group.tracks.push(track);
        } else {
            groups.push({ mediumNo: track.medium_no, tracks: [track] });
        }

        return groups;
    }, []);

    return (
        <section className="grid gap-4 border-t pt-5">
            <h2 className="font-semibold">Related music</h2>
            <p className="text-sm text-muted-foreground">
                Working relationships. Verification is managed separately.
            </p>
            {working.aliases && (
                <>
                    <h3 className="font-medium">Aliases</h3>
                    {working.aliases.length === 0 && <p>No aliases.</p>}
                    {working.aliases.map((alias) => (
                        <p className="text-sm break-words" key={alias.id}>
                            {alias.name}{' '}
                            <span className="text-muted-foreground">
                                · #{alias.id}
                            </span>
                        </p>
                    ))}
                    {canEdit && (
                        <TaskSheet
                            title="Edit aliases"
                            action="Edit aliases"
                            description="Add an alternative artist name."
                        >
                            <AddRelationship
                                base={base}
                                sequence={sequence}
                                command="alias"
                                fields={[
                                    { name: 'name', label: 'Alias spelling' },
                                ]}
                            />
                        </TaskSheet>
                    )}
                </>
            )}
            {working.billing && (
                <>
                    <h3 className="font-medium">Artists</h3>
                    {working.billing.length === 0 && <p>No billed artists.</p>}
                    {working.billing.map((row) => (
                        <Link
                            className="min-w-0 text-sm break-words underline"
                            key={row.artist_id}
                            href={'/admin/catalog/artists/' + row.artist_id}
                        >
                            {row.position}.{' '}
                            {artistNames[row.artist_id] ?? 'Artist'}{' '}
                            <span className="text-muted-foreground">
                                · #{row.artist_id}
                            </span>
                        </Link>
                    ))}
                    {canEdit && (
                        <TaskSheet
                            title="Edit artists"
                            action="Edit artists"
                            description="Select artists by name and manage billing order."
                        >
                            <AddRelationship
                                base={base}
                                sequence={sequence}
                                command="billing"
                                fields={[
                                    {
                                        name: 'artist_id',
                                        label: 'Existing artist',
                                        numeric: true,
                                    },
                                    {
                                        name: 'position',
                                        label: 'Position',
                                        numeric: true,
                                    },
                                ]}
                            />
                            {working.billing.length > 0 && (
                                <OrderEditor
                                    base={base}
                                    sequence={sequence}
                                    command="billing-order"
                                    names={artistNames}
                                    rows={working.billing.map((row) => ({
                                        id: row.artist_id,
                                        position: row.position,
                                    }))}
                                />
                            )}
                        </TaskSheet>
                    )}
                </>
            )}
            {working.tracks && (
                <>
                    <h3 className="font-medium">Tracklist</h3>
                    {working.tracks.length === 0 && <p>No tracks.</p>}
                    {trackGroups.map((group) => (
                        <div className="grid gap-2" key={group.mediumNo}>
                            <h4 className="text-sm font-medium">
                                Medium {group.mediumNo}
                            </h4>
                            {group.tracks.map((track) => (
                                <div
                                    className="grid gap-1 border-b pb-3 text-sm"
                                    key={track.id}
                                >
                                    <p className="break-words">
                                        Track {track.position} · Placement #
                                        {track.id}
                                        {track.display_title
                                            ? ' · ' + track.display_title
                                            : ''}
                                    </p>
                                    <Link
                                        className="min-w-0 break-words underline"
                                        href={
                                            '/admin/catalog/recordings/' +
                                            track.recording_id
                                        }
                                    >
                                        {recordingNames[track.recording_id] ??
                                            'Recording'}{' '}
                                        <span className="text-muted-foreground">
                                            · #{track.recording_id}
                                        </span>
                                    </Link>
                                </div>
                            ))}
                        </div>
                    ))}
                    {canEdit && (
                        <TaskSheet
                            title="Edit tracks"
                            action="Edit tracks"
                            description="Select recordings and manage track placements and order."
                        >
                            <AddRelationship
                                base={base}
                                sequence={sequence}
                                command="track"
                                fields={[
                                    {
                                        name: 'track_id',
                                        label: 'Existing placement ID (blank to add)',
                                        numeric: true,
                                        optional: true,
                                    },
                                    {
                                        name: 'recording_id',
                                        label: 'Existing recording',
                                        numeric: true,
                                    },
                                    {
                                        name: 'medium_no',
                                        label: 'Medium',
                                        numeric: true,
                                    },
                                    {
                                        name: 'position',
                                        label: 'Position',
                                        numeric: true,
                                    },
                                    {
                                        name: 'display_title',
                                        label: 'Display title',
                                        optional: true,
                                    },
                                ]}
                            />
                            {working.tracks.length > 0 && (
                                <OrderEditor
                                    base={base}
                                    sequence={sequence}
                                    command="track-order"
                                    names={Object.fromEntries(
                                        working.tracks.map((row) => [
                                            row.id,
                                            row.display_title ??
                                                recordingNames[
                                                    row.recording_id
                                                ] ??
                                                'Recording',
                                        ]),
                                    )}
                                    rows={working.tracks.map((row) => ({
                                        id: row.id,
                                        medium_no: row.medium_no,
                                        position: row.position,
                                    }))}
                                />
                            )}
                        </TaskSheet>
                    )}
                </>
            )}
        </section>
    );
}
