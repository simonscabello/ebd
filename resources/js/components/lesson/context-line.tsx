import { cn } from '@/lib/utils';
import type { ContextLine as Line } from '@/types';

/**
 * O versículo-chave dentro do trecho: um traço por versículo e o ponto no que
 * todo mundo cita. Decorativa: quem usa diz o mesmo em texto.
 */
export function ContextLine({
    line,
    className,
}: {
    line: Line;
    className?: string;
}) {
    return (
        <div aria-hidden className={cn('text-xs tabular-nums', className)}>
            {/* Os espaços crescem como os traços: o número acompanha o ponto sem sair da linha. */}
            <p className="flex font-semibold">
                <span style={{ flexGrow: line.before }} />
                <span>{line.verse}</span>
                <span style={{ flexGrow: line.total - line.before - 1 }} />
            </p>
            <div className="my-1 flex h-3 items-center gap-0.5">
                {Array.from({ length: line.total }, (_, index) => (
                    <span
                        key={index}
                        className={
                            index === line.before
                                ? 'size-3 shrink-0 rounded-full bg-terra'
                                : 'h-0.5 min-w-px flex-1 rounded-full bg-foreground/25'
                        }
                    />
                ))}
            </div>
            <p className="flex justify-between text-muted-foreground">
                <span>{line.from}</span>
                <span>{line.to}</span>
            </p>
        </div>
    );
}
