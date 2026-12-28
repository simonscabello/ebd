import { Head, Link } from '@inertiajs/react';
import { BookOpen, Plus } from 'lucide-react';
import { EmptyState, Page, PageHeader } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    create as createLesson,
    edit as editLesson,
} from '@/routes/admin/lessons';
import {
    create as createSeries,
    edit as editSeries,
} from '@/routes/admin/series';

type LibraryLesson = { id: number; title: string; status: string };

type LibrarySeries = {
    id: number;
    title: string;
    description: string | null;
    lessons: LibraryLesson[];
};

/** Estudos do dono: a porta de entrada da gestão. */
export default function OwnerLibrary({
    classroom_id,
    series,
    loose,
}: {
    classroom_id: number;
    series: LibrarySeries[];
    loose: LibraryLesson[];
}) {
    return (
        <>
            <Head title="Estudos" />
            <Page width="wide">
                <PageHeader
                    title="Estudos"
                    description="Seus estudos, abertos para qualquer pessoa. As lições em rascunho só você vê."
                    actions={
                        <>
                            <Button asChild variant="outline">
                                <Link
                                    href={createLesson({
                                        query: { classe: classroom_id },
                                    })}
                                >
                                    <Plus /> Nova lição
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link
                                    href={createSeries({
                                        query: { classe: classroom_id },
                                    })}
                                >
                                    <Plus /> Nova série
                                </Link>
                            </Button>
                        </>
                    }
                />

                {series.length === 0 && loose.length === 0 ? (
                    <EmptyState
                        icon={<BookOpen />}
                        title="Nenhum estudo ainda"
                    />
                ) : (
                    <div className="space-y-4">
                        {series.map((item) => {
                            const published = item.lessons.filter(
                                (lesson) => lesson.status === 'published',
                            ).length;

                            return (
                                <section
                                    key={item.id}
                                    className="rounded-2xl border bg-card p-4 sm:p-5"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <h2 className="font-serif text-lg font-semibold">
                                                {item.title}
                                            </h2>
                                            <p className="text-sm text-muted-foreground">
                                                {published} de{' '}
                                                {item.lessons.length}{' '}
                                                {item.lessons.length === 1
                                                    ? 'lição publicada'
                                                    : 'lições publicadas'}
                                            </p>
                                        </div>
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                        >
                                            <Link href={editSeries(item.id)}>
                                                Editar série
                                            </Link>
                                        </Button>
                                    </div>
                                    <ul className="mt-3 divide-y text-sm">
                                        {item.lessons.map((lesson) => (
                                            <LessonRow
                                                key={lesson.id}
                                                lesson={lesson}
                                            />
                                        ))}
                                    </ul>
                                </section>
                            );
                        })}

                        {loose.length > 0 && (
                            <section className="rounded-2xl border bg-card p-4 sm:p-5">
                                <h2 className="font-serif text-lg font-semibold">
                                    Lições sem série
                                </h2>
                                <ul className="mt-3 divide-y text-sm">
                                    {loose.map((lesson) => (
                                        <LessonRow
                                            key={lesson.id}
                                            lesson={lesson}
                                        />
                                    ))}
                                </ul>
                            </section>
                        )}
                    </div>
                )}
            </Page>
        </>
    );
}

function LessonRow({ lesson }: { lesson: LibraryLesson }) {
    return (
        <li className="flex items-center justify-between gap-3 py-2">
            <Link
                href={editLesson(lesson.id)}
                className="min-w-0 truncate hover:underline"
            >
                {lesson.title}
            </Link>
            <Badge
                variant={
                    lesson.status === 'published' ? 'default' : 'secondary'
                }
            >
                {lesson.status === 'published' ? 'Publicada' : 'Rascunho'}
            </Badge>
        </li>
    );
}
