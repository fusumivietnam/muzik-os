import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = {
    type: string;
    q: string;
    canEdit: boolean;
    records: {
        data: {
            id: number;
            name: string;
            sequence: number;
            has_current_verification: boolean;
            has_eligible_publication: boolean;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function CatalogIndex({ type, q, records, canEdit }: Props) {
    const [query, setQuery] = useState(q);
    const form = useForm({ name: '', reason: '' });
    const base = '/admin/catalog/' + type;

    return (
        <div className="flex flex-col gap-6 p-4 md:p-6">
            <Head title="Catalog" />
            <h1 className="text-2xl font-semibold">Catalog</h1>
            <nav aria-label="Catalog types" className="flex flex-wrap gap-2">
                {['artists', 'releases', 'recordings'].map((item) => (
                    <Button
                        key={item}
                        asChild
                        variant={type === item ? 'default' : 'outline'}
                    >
                        <Link href={'/admin/catalog/' + item}>{item}</Link>
                    </Button>
                ))}
            </nav>
            <form
                className="flex flex-wrap items-end gap-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    router.get(base, { q: query });
                }}
            >
                <div className="grid flex-1 gap-2">
                    <Label htmlFor="catalog-search">
                        Search working names or IDs
                    </Label>
                    <Input
                        id="catalog-search"
                        value={query}
                        maxLength={100}
                        onChange={(event) => setQuery(event.target.value)}
                    />
                </div>
                <Button type="submit">Search</Button>
            </form>
            {canEdit && (
                <form
                    className="grid gap-3 rounded-lg border p-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.transform((data) => ({
                            metadata: {
                                [type === 'artists' ? 'display_name' : 'title']:
                                    data.name,
                            },
                            reason: data.reason,
                        }));
                        form.post(base);
                    }}
                >
                    <h2 className="font-medium">Create working record</h2>
                    <Label htmlFor="new-name">Name or title</Label>
                    <Input
                        id="new-name"
                        required
                        maxLength={255}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                    />
                    <Label htmlFor="new-reason">Reason</Label>
                    <Input
                        id="new-reason"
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
                    <Button className="w-fit" disabled={form.processing}>
                        Create
                    </Button>
                </form>
            )}
            <section
                aria-label="Working records"
                className="divide-y rounded-lg border"
            >
                {records.data.length === 0 && (
                    <p className="p-4 text-muted-foreground">
                        No matching records.
                    </p>
                )}
                {records.data.map((record) => (
                    <Link
                        key={record.id}
                        className="grid gap-2 p-4 hover:bg-muted focus-visible:outline-ring"
                        href={base + '/' + record.id}
                    >
                        <span className="text-sm text-muted-foreground">
                            #{record.id} · Version {record.sequence}
                        </span>
                        <span className="min-w-0 font-medium break-words">
                            {record.name}
                        </span>
                        <span className="text-sm text-muted-foreground">
                            {record.has_current_verification
                                ? 'Has current verified claim'
                                : 'No current verified claim'}
                        </span>
                        <span className="text-sm">
                            {record.has_eligible_publication
                                ? 'Eligible publication'
                                : 'No eligible publication'}
                        </span>
                    </Link>
                ))}
            </section>
            <nav aria-label="Pagination" className="flex gap-2">
                {records.prev_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={records.prev_page_url}>Previous</Link>
                    </Button>
                )}
                {records.next_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={records.next_page_url}>Next</Link>
                    </Button>
                )}
            </nav>
        </div>
    );
}

CatalogIndex.layout = {
    breadcrumbs: [{ title: 'Catalog', href: '/admin/catalog' }],
};
