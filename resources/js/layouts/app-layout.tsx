import type { ReactNode } from 'react';
import { BottomNav, TopBar } from '@/components/app-navigation';
import { MiniAudioPlayer } from '@/components/lesson/mini-audio-player';

export default function AppLayout({
    children,
    footer,
}: {
    children: ReactNode;
    footer?: ReactNode;
}) {
    return (
        // O espaço do menu inferior e do mini player fica no fim de tudo.
        <div className="flex min-h-svh flex-col pb-[calc(var(--app-bottom-nav)+var(--app-mini-player,0px))] md:pb-[var(--app-mini-player,0px)]">
            <a
                href="#conteudo"
                className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-card focus:px-4 focus:py-2 focus:shadow"
            >
                Pular para o conteúdo
            </a>
            <TopBar />
            <main id="conteudo" className="flex-1 pb-8 md:pb-16">
                {children}
            </main>
            {footer}
            <MiniAudioPlayer />
            <BottomNav />
        </div>
    );
}
