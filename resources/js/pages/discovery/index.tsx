import { Head, Link, usePage } from '@inertiajs/react';
import PublicLayout from './layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Item = { type: string; id: number; name: string };
type Props = {
    kind: string;
    query: string;
    items: Item[];
    next: string | null;
};

export default function DiscoveryIndex({ kind, query, items, next }: Props) {
    const { errors } = usePage().props;
    const home = kind === 'home';
    const path = home || kind === 'search' ? '/search' : `/${kind}`;
    const title = home
        ? 'Discover music'
        : kind.charAt(0).toUpperCase() + kind.slice(1);
    return (
        <PublicLayout>
            <Head title={title} />
            <h1 className="mb-6 text-3xl font-semibold">{title}</h1>
            <form action={path} method="get" className="mb-8 space-y-2">
                <label
                    htmlFor="discovery-query"
                    className="text-sm font-medium"
                >
                    Search music
                </label>
                <div className="flex flex-wrap gap-2">
                    <Input
                        id="discovery-query"
                        name="q"
                        defaultValue={query}
                        maxLength={120}
                        className="min-w-0 flex-1"
                    />
                    <Button type="submit">Search</Button>
                </div>
                {errors.q && <p role="alert">{errors.q}</p>}
                {errors.cursor && <p role="alert">{errors.cursor}</p>}
            </form>
            {home ? (
                <p className="text-muted-foreground">
                    Explore artists, releases and recordings in the catalog.
                </p>
            ) : (
                <>
                    {items.length === 0 && (
                        <p className="text-muted-foreground">
                            {next
                                ? 'No eligible results in this batch. Continue searching.'
                                : 'No results found.'}
                        </p>
                    )}
                    <ul className="divide-y">
                        {items.map((item) => (
                            <li
                                key={`${item.type}-${item.id}`}
                                className="py-4"
                            >
                                <Link
                                    href={`/${item.type}/${item.id}`}
                                    className="font-medium break-words underline-offset-4 hover:underline"
                                >
                                    {item.name}
                                </Link>
                                <p className="text-sm text-muted-foreground">
                                    {item.type}
                                </p>
                            </li>
                        ))}
                    </ul>
                    {next && (
                        <Link
                            className="mt-6 inline-block underline"
                            href={`${path}?${new URLSearchParams({ q: query, cursor: next })}`}
                        >
                            Continue
                        </Link>
                    )}
                </>
            )}
        </PublicLayout>
    );
}
