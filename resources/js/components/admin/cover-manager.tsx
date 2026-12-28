import { router } from '@inertiajs/react';
import { AlertCircle, ImagePlus, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { LessonCover } from '@/components/lesson/lesson-cover';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

/**
 * Capa (lição ou reflexão): escolher a imagem já envia. O servidor recorta no
 * centro e guarda um JPEG leve, então qualquer foto ou ilustração serve.
 */
export function CoverManager({
    storeUrl,
    destroyUrl,
    coverUrl,
    hint,
    className = 'w-40',
}: {
    storeUrl: string;
    destroyUrl: string;
    coverUrl: string | null;
    hint: string;
    /** Largura e, se não for quadrada, a proporção. */
    className?: string;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const options = {
        preserveScroll: true,
        onStart: () => {
            setBusy(true);
            setError(null);
        },
        onError: (errors: Record<string, string>) =>
            setError(errors.cover ?? 'Não foi possível salvar a capa.'),
        onFinish: () => {
            setBusy(false);
            if (input.current) input.current.value = '';
        },
    };

    const upload = (file: File | undefined) => {
        if (file) {
            router.post(
                storeUrl,
                { cover: file },
                { ...options, forceFormData: true },
            );
        }
    };

    return (
        <div className="flex flex-col gap-4 sm:flex-row sm:items-start">
            {coverUrl ? (
                <LessonCover src={coverUrl} className={className} />
            ) : (
                <div
                    className={cn(
                        'flex aspect-square shrink-0 items-center justify-center rounded-2xl border border-dashed text-sm text-muted-foreground',
                        className,
                    )}
                >
                    Sem capa
                </div>
            )}
            <div className="space-y-3 text-sm">
                <p className="text-muted-foreground">{hint}</p>
                <div className="flex flex-wrap gap-2">
                    <input
                        ref={input}
                        type="file"
                        accept=".jpg,.jpeg,.png,.webp"
                        className="sr-only"
                        aria-label="Escolher imagem da capa"
                        onChange={(event) => upload(event.target.files?.[0])}
                    />
                    <Button
                        variant="outline"
                        disabled={busy}
                        onClick={() => input.current?.click()}
                    >
                        {busy ? <Spinner /> : <ImagePlus />}
                        {coverUrl ? 'Trocar capa' : 'Enviar capa'}
                    </Button>
                    {coverUrl && (
                        <Button
                            variant="ghost"
                            disabled={busy}
                            onClick={() => router.delete(destroyUrl, options)}
                        >
                            <Trash2 /> Remover
                        </Button>
                    )}
                </div>
                {error && (
                    <p className="flex items-start gap-2 text-destructive">
                        <AlertCircle className="mt-0.5 size-4 shrink-0" />
                        {error}
                    </p>
                )}
            </div>
        </div>
    );
}
