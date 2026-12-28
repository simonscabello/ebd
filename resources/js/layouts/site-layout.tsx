import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { brand } from '@/lib/brand';
import { install, login, studies, support } from '@/routes';
import { index as reflections } from '@/routes/reflections';

/**
 * Casca do site público (estudos, reflexões e "Apoie"): a mesma do app, com
 * o rodapé. Ler não pede conta; "Entrar" fica só no rodapé.
 */
export default function SiteLayout({ children }: { children: ReactNode }) {
    const { auth } = usePage().props;

    const links = [
        { title: 'Estudos', href: studies() },
        { title: 'Reflexões', href: reflections() },
        { title: 'Instalar o app', href: install() },
        { title: `Apoie a ${brand.name}`, href: support() },
        ...(auth.user ? [] : [{ title: 'Entrar', href: login() }]),
    ];

    return (
        <AppLayout
            footer={
                <footer className="border-t border-border/70">
                    <div className="mx-auto flex max-w-5xl flex-col gap-6 px-4 py-10 sm:flex-row sm:items-start sm:justify-between sm:px-6">
                        <div className="space-y-1">
                            <p className="font-serif text-lg font-medium">
                                {brand.name}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Estudos e reflexões de {brand.author}.
                            </p>
                        </div>
                        <nav
                            aria-label="Rodapé"
                            className="flex flex-wrap gap-x-6 gap-y-3 text-sm"
                        >
                            {links.map((link) => (
                                <Link
                                    key={link.title}
                                    href={link.href}
                                    className="text-muted-foreground hover:text-foreground"
                                >
                                    {link.title}
                                </Link>
                            ))}
                        </nav>
                    </div>
                </footer>
            }
        >
            {children}
        </AppLayout>
    );
}
