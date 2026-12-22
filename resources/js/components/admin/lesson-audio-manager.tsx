import { router, usePoll } from '@inertiajs/react';
import { AlertCircle, AudioLines } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CopyWhatsAppButtons } from '@/components/copy-whatsapp-button';
import { LessonAudioPlayer } from '@/components/lesson/lesson-audio';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { audio as generateAudio } from '@/routes/admin/lessons';
import type { LessonAudioManage } from '@/types';

/**
 * Gestão do áudio do estudo: gerar, regenerar quando o estudo mudou e
 * acompanhar a geração, que roda no servidor. Mostra o player para conferir.
 */
export function LessonAudioManager({
    lessonId,
    audio,
}: {
    lessonId: number;
    audio: LessonAudioManage;
}) {
    const generating = audio.status === 'generating';
    const [requesting, setRequesting] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [typed, setTyped] = useState('');

    // Enquanto o servidor gera, a página confere o andamento a cada 5 s.
    const { start, stop } = usePoll(
        5000,
        { only: ['audio'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (generating) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [generating, start, stop]);

    const request = (data?: { force: true; confirmation: string }) => {
        if (requesting || generating) {
            return;
        }

        router.post(generateAudio.url(lessonId), data, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                setRequesting(true);
                setError(null);
            },
            onSuccess: () => setConfirming(false),
            onError: (errors) =>
                setError(
                    errors.audio ??
                        errors.confirmation ??
                        'Não foi possível pedir o áudio agora.',
                ),
            onFinish: () => setRequesting(false),
        });
    };

    const button = (label: string) =>
        !audio.enabled ? null : audio.remaining === 0 ? (
            <span className="text-muted-foreground">
                Limite de áudios do mês atingido ({audio.monthly_limit} por
                mês).
            </span>
        ) : (
            <Button variant="outline" onClick={() => request()}>
                <AudioLines /> {label}
            </Button>
        );

    return (
        <div className="space-y-3">
            {audio.file && (
                <>
                    <LessonAudioPlayer
                        src={audio.file.url}
                        knownDuration={audio.file.duration}
                    />
                    <div className="space-y-2 rounded-2xl bg-muted/60 p-4">
                        <p className="text-sm font-medium">
                            Mensagem para a classe
                        </p>
                        <p className="text-sm whitespace-pre-line text-muted-foreground">
                            {audio.file.share_text}
                        </p>
                        <CopyWhatsAppButtons
                            text={audio.file.share_text}
                            copyLabel="Copiar mensagem"
                        />
                    </div>
                </>
            )}

            <div className="flex flex-wrap items-center gap-x-3 gap-y-2 text-sm">
                {generating || requesting ? (
                    <>
                        <Button variant="outline" disabled>
                            <Spinner /> Gerando áudio…
                        </Button>
                        <span className="text-muted-foreground">
                            Pode levar alguns minutos. Você pode sair desta
                            página.
                        </span>
                    </>
                ) : !audio.has_content ? (
                    <p className="rounded-2xl border border-dashed p-4 text-muted-foreground">
                        Escreva o estudo em Dados da lição para gerar o áudio.
                    </p>
                ) : audio.status === 'failed' ? (
                    <>
                        <span className="flex w-full items-start gap-2 text-destructive">
                            <AlertCircle className="mt-0.5 size-4 shrink-0" />
                            {audio.error ?? 'Não foi possível gerar o áudio.'}
                        </span>
                        {button('Tentar de novo')}
                    </>
                ) : audio.stale ? (
                    <>
                        <Badge className="rounded-full bg-warning-soft text-warning-foreground">
                            Desatualizado
                        </Badge>
                        <span className="min-w-0 flex-1 text-muted-foreground">
                            O estudo mudou depois que o áudio foi gerado. A
                            classe continua ouvindo a versão anterior até você
                            regenerar.
                        </span>
                        {button('Regenerar áudio')}
                    </>
                ) : audio.file ? (
                    <>
                        <span className="text-muted-foreground">
                            Gerado em {audio.generated_at}. A classe ouve na
                            página da lição, em Estudo.
                        </span>
                        {audio.regenerate && audio.enabled && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => {
                                    setTyped('');
                                    setError(null);
                                    setConfirming(true);
                                }}
                            >
                                <AudioLines /> Gerar de novo
                            </Button>
                        )}
                    </>
                ) : (
                    <>
                        {button('Gerar áudio')}
                        <span className="text-muted-foreground">
                            A classe passa a ouvir o estudo na página da lição.
                        </span>
                    </>
                )}
                {error && !confirming && (
                    <p className="flex w-full items-start gap-2 text-destructive">
                        <AlertCircle className="mt-0.5 size-4 shrink-0" />
                        {error}
                    </p>
                )}
            </div>

            {audio.regenerate && (
                <Dialog open={confirming} onOpenChange={setConfirming}>
                    <DialogContent className="sm:max-w-md">
                        <form
                            className="space-y-4"
                            onSubmit={(event) => {
                                event.preventDefault();

                                if (typed === 'CONFIRMAR') {
                                    request({
                                        force: true,
                                        confirmation: typed,
                                    });
                                }
                            }}
                        >
                            <DialogHeader>
                                <DialogTitle>
                                    Gerar o áudio de novo?
                                </DialogTitle>
                                <DialogDescription>
                                    O áudio atual já está em dia com o estudo.
                                    Gerar de novo chama a OpenAI outra vez e
                                    substitui o áudio que a classe ouve.
                                </DialogDescription>
                            </DialogHeader>
                            <ul className="list-disc space-y-1 pl-5 text-sm">
                                <li>
                                    Custo estimado:{' '}
                                    <strong>
                                        cerca de{' '}
                                        {audio.regenerate.brl.toLocaleString(
                                            'pt-BR',
                                            {
                                                style: 'currency',
                                                currency: 'BRL',
                                            },
                                        )}
                                    </strong>{' '}
                                    (US${' '}
                                    {audio.regenerate.usd.toLocaleString(
                                        'pt-BR',
                                        { minimumFractionDigits: 2 },
                                    )}
                                    ), para uns {audio.regenerate.minutes} min
                                    de áudio.
                                </li>
                                <li>
                                    Conta 1 dos áudios do mês da igreja (restam{' '}
                                    {audio.remaining} de {audio.monthly_limit}).
                                </li>
                            </ul>
                            <div className="space-y-2">
                                <Label htmlFor="audio-confirmation">
                                    Digite CONFIRMAR para continuar
                                </Label>
                                <Input
                                    id="audio-confirmation"
                                    value={typed}
                                    onChange={(event) =>
                                        setTyped(event.target.value)
                                    }
                                    autoComplete="off"
                                />
                            </div>
                            {error && (
                                <p className="flex items-start gap-2 text-sm text-destructive">
                                    <AlertCircle className="mt-0.5 size-4 shrink-0" />
                                    {error}
                                </p>
                            )}
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setConfirming(false)}
                                >
                                    Cancelar
                                </Button>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={
                                        typed !== 'CONFIRMAR' || requesting
                                    }
                                >
                                    {requesting && <Spinner />} Gerar de novo
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            )}
        </div>
    );
}
