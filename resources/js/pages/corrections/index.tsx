import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { categoryLabel } from './shared';

type Props = {
    items: {
        id: number;
        category: string;
        target: { type: string; id: number };
        status: string;
        submitted_at: string;
    }[];
    status: string;
    next: string | null;
};

export default function CorrectionIndex({ items, status, next }: Props) {
    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 md:p-8">
            <Head title="Corrections" />
            <h1 className="text-2xl font-semibold">Corrections</h1>
            <p className="text-sm text-muted-foreground">
                Private proposal review. Acceptance is not verification or
                publication.
            </p>
            <nav
                aria-label="Correction status"
                className="flex flex-wrap gap-2"
            >
                {['pending', 'accepted', 'rejected', 'all'].map((filter) => (
                    <Button
                        key={filter}
                        asChild
                        variant={filter === status ? 'default' : 'outline'}
                    >
                        <Link
                            href={'/admin/corrections?status=' + filter}
                            aria-current={
                                filter === status ? 'page' : undefined
                            }
                        >
                            {filter}
                        </Link>
                    </Button>
                ))}
            </nav>
            <section
                aria-label="Correction proposals"
                className="divide-y border-y"
            >
                {items.length === 0 && (
                    <p className="p-4 text-muted-foreground">
                        No matching corrections.
                    </p>
                )}
                {items.map((item) => (
                    <Link
                        key={item.id}
                        href={'/admin/corrections/' + item.id}
                        className="grid gap-1 px-2 py-4 hover:bg-muted focus-visible:outline-ring"
                    >
                        <span className="font-medium break-words">
                            #{item.id} · {categoryLabel(item.category)}
                        </span>
                        <span className="text-sm text-muted-foreground">
                            {item.target.type} #{item.target.id} · {item.status}
                        </span>
                        <time
                            className="text-xs text-muted-foreground"
                            dateTime={item.submitted_at}
                        >
                            {item.submitted_at}
                        </time>
                    </Link>
                ))}
            </section>
            {next && (
                <Button variant="outline" className="w-fit" asChild>
                    <Link
                        href={`/admin/corrections?status=${status}&before=${next}`}
                    >
                        Next
                    </Link>
                </Button>
            )}
        </div>
    );
}

CorrectionIndex.layout = {
    breadcrumbs: [{ title: 'Corrections', href: '/admin/corrections' }],
};
