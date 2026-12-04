import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type RecordOption = { id: number; name: string };

export default function RecordSelector({
    id,
    type,
    value,
    onChange,
}: {
    id: string;
    type: 'artists' | 'recordings';
    value: string;
    onChange: (value: string) => void;
}) {
    const [query, setQuery] = useState('');
    const [records, setRecords] = useState<RecordOption[]>([]);
    const [selected, setSelected] = useState<RecordOption | null>(null);
    const [status, setStatus] = useState('');
    const [loading, setLoading] = useState(false);

    async function search() {
        setLoading(true);
        setRecords([]);
        setStatus('Searching…');
        try {
            const response = await fetch(
                '/admin/catalog/lookup/' +
                    type +
                    '?' +
                    new URLSearchParams({ q: query.trim() }),
                { headers: { Accept: 'application/json' } },
            );
            if (!response.ok) {
                throw new Error('Lookup failed');
            }
            const data: { records: RecordOption[] } = await response.json();
            setRecords(data.records);
            setStatus(
                data.records.length === 25
                    ? 'Showing first 25 matches. Refine your search if needed.'
                    : data.records.length + ' matches.',
            );
        } catch {
            setStatus('Search failed. Try again.');
        } finally {
            setLoading(false);
        }
    }

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap gap-2">
                <Input
                    id={id}
                    className="min-w-0 flex-1"
                    placeholder="Search name or ID"
                    maxLength={100}
                    value={query}
                    disabled={loading}
                    onChange={(event) => setQuery(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            if (!loading && query.trim()) {
                                void search();
                            }
                        }
                    }}
                />
                <Button
                    type="button"
                    variant="outline"
                    disabled={loading || !query.trim()}
                    onClick={() => void search()}
                >
                    Search
                </Button>
            </div>
            <p role="status" className="text-sm text-muted-foreground">
                {status}
            </p>
            {records.map((record) => (
                <Button
                    key={record.id}
                    type="button"
                    variant="outline"
                    className="h-auto min-w-0 justify-start text-left break-words whitespace-normal"
                    aria-pressed={value === String(record.id)}
                    onClick={() => {
                        setSelected(record);
                        onChange(String(record.id));
                        setRecords([]);
                        setStatus('');
                    }}
                >
                    {record.name} · #{record.id}
                </Button>
            ))}
            {selected && value === String(selected.id) ? (
                <div className="flex flex-wrap items-center gap-2 rounded-md border p-2 text-sm">
                    <span className="min-w-0 flex-1 break-words">
                        {selected.name} · #{selected.id}
                    </span>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={() => {
                            setSelected(null);
                            onChange('');
                        }}
                    >
                        Change selection
                    </Button>
                </div>
            ) : (
                <div className="grid gap-1">
                    <label
                        className="text-xs text-muted-foreground"
                        htmlFor={id + '-record-id'}
                    >
                        Or enter an exact record ID
                    </label>
                    <Input
                        id={id + '-record-id'}
                        aria-label="Selected record ID"
                        type="number"
                        min={1}
                        step={1}
                        required
                        value={value}
                        onChange={(event) => {
                            setSelected(null);
                            onChange(event.target.value);
                        }}
                    />
                </div>
            )}
        </div>
    );
}
