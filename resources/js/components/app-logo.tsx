import { brand } from '@/lib/brand';
import { cn } from '@/lib/utils';

/** O ícone do app (o mesmo da tela de início do celular). */
export function AppLogoMark({ className }: { className?: string }) {
    return (
        <img
            src="/icons/didache-icon.svg"
            alt=""
            aria-hidden
            className={cn('size-9 shrink-0 rounded-[22%]', className)}
        />
    );
}

export default function AppLogo({
    churchName,
}: {
    churchName?: string | null;
}) {
    return (
        <span className="flex min-w-0 items-center gap-2.5">
            <AppLogoMark />
            <span className="flex min-w-0 flex-col leading-tight">
                <span className="font-serif text-[17px] font-medium tracking-tight">
                    {brand.name}
                </span>
                {churchName && (
                    <span className="max-w-[14rem] truncate text-xs text-muted-foreground">
                        {churchName}
                    </span>
                )}
            </span>
        </span>
    );
}
