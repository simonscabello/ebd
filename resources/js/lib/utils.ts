import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}

/** "1 aluno", "3 alunos". */
export function plural(count: number, one: string, many: string): string {
    return `${count} ${count === 1 ? one : many}`;
}

/**
 * Aspas curvas e "Série · Volume 1" nos títulos e resumos, só na exibição: o
 * que está gravado não muda. (O texto em Markdown já vem assim do servidor.)
 */
export function typeset(text: string): string {
    return text
        .replace(/(^|[\s([])"/g, '$1“')
        .replace(/"/g, '”')
        .replace(' - ', '\u00a0· ');
}

/** Token CSRF do cookie do Laravel, para chamadas fetch() fora do Inertia. */
export function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}
