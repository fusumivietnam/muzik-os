import { Head } from '@inertiajs/react';
import PublicLayout from './layout';

type Notice = {
    title: string;
    version: string;
    effectiveDate: string;
    paragraphs: string[];
};

export default function LegalPage({ notice }: { notice: Notice }) {
    return (
        <PublicLayout>
            <Head title={notice.title} />
            <article className="max-w-3xl space-y-6 break-words">
                <h1 className="text-3xl font-semibold">{notice.title}</h1>
                <p className="text-sm text-muted-foreground">
                    Effective date: {notice.effectiveDate} · Version:{' '}
                    {notice.version}
                </p>
                {notice.paragraphs.map((paragraph, index) => (
                    <p key={index} className="leading-relaxed">
                        {paragraph}
                    </p>
                ))}
            </article>
        </PublicLayout>
    );
}
