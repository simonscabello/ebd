import { Head, Link, router } from '@inertiajs/react';
import { Check, PenLine, Plus, Trash2 } from 'lucide-react';
import { useConfirm } from '@/components/confirm-dialog';
import { OwnerTabs } from '@/components/owner/owner-tabs';
import { EmptyState, Page, PageHeader } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { approve, destroy } from '@/routes/owner/reflection-comments';
import { create, edit } from '@/routes/owner/reflections';

type Item = {
    id: number;
    slug: string;
    title: string;
    published: boolean;
    likes: number;
    comments: number;
};

type Pending = { id: number; name: string; body: string; reflection: string };

/** Reflexões do dono: escrever, publicar e aprovar os comentários. */
export default function OwnerReflections({
    reflections,
    pending,
}: {
    reflections: Item[];
    pending: Pending[];
}) {
    return (
        <>
            <Head title="Reflexões" />
            <Page width="wide">
                <PageHeader
                    title="Reflexões"
                    description="Seus textos, abertos para qualquer pessoa. Os comentários só aparecem depois que você aprova."
                    actions={
                        <Button asChild>
                            <Link href={create()}>
                                <Plus /> Nova reflexão
                            </Link>
                        </Button>
                    }
                />
                <OwnerTabs />

                {pending.length > 0 && (
                    <section className="mb-8">
                        <h2 className="font-serif text-lg font-semibold">
                            Comentários para aprovar ({pending.length})
                        </h2>
                        <ul className="mt-3 grid gap-3">
                            {pending.map((comment) => (
                                <PendingComment
                                    key={comment.id}
                                    comment={comment}
                                />
                            ))}
                        </ul>
                    </section>
                )}

                {reflections.length === 0 ? (
                    <EmptyState
                        icon={<PenLine />}
                        title="Nenhuma reflexão ainda"
                    />
                ) : (
                    <ul className="divide-y rounded-2xl border bg-card px-4 sm:px-5">
                        {reflections.map((item) => (
                            <li
                                key={item.id}
                                className="flex items-center justify-between gap-3 py-3"
                            >
                                <div className="min-w-0">
                                    <Link
                                        href={edit(item.id)}
                                        className="font-medium hover:underline"
                                    >
                                        {item.title}
                                    </Link>
                                    {item.published && (
                                        <p className="text-sm text-muted-foreground">
                                            {item.likes}{' '}
                                            {item.likes === 1
                                                ? 'curtida'
                                                : 'curtidas'}{' '}
                                            · {item.comments}{' '}
                                            {item.comments === 1
                                                ? 'comentário'
                                                : 'comentários'}
                                        </p>
                                    )}
                                </div>
                                <Badge
                                    variant={
                                        item.published ? 'default' : 'secondary'
                                    }
                                >
                                    {item.published ? 'Publicada' : 'Rascunho'}
                                </Badge>
                            </li>
                        ))}
                    </ul>
                )}
            </Page>
        </>
    );
}

function PendingComment({ comment }: { comment: Pending }) {
    const confirm = useConfirm();

    const remove = async () => {
        if (
            await confirm({
                title: `Apagar o comentário de ${comment.name}?`,
                description: 'Não dá para desfazer.',
                confirmLabel: 'Apagar',
                destructive: true,
            })
        ) {
            router.delete(destroy.url(comment.id), { preserveScroll: true });
        }
    };

    return (
        <li className="rounded-2xl border bg-card p-4">
            <p className="text-sm text-muted-foreground">
                <span className="font-medium text-foreground">
                    {comment.name}
                </span>{' '}
                em {comment.reflection}
            </p>
            <p className="mt-1 break-words whitespace-pre-line">
                {comment.body}
            </p>
            <div className="mt-3 flex gap-2">
                <Button
                    type="button"
                    size="sm"
                    onClick={() =>
                        router.post(
                            approve.url(comment.id),
                            {},
                            { preserveScroll: true },
                        )
                    }
                >
                    <Check /> Aprovar
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={remove}
                >
                    <Trash2 /> Apagar
                </Button>
            </div>
        </li>
    );
}
