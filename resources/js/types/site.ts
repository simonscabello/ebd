import type { ContextLine } from '@/types';

/** O versículo de exemplo do Início, dentro do trecho dele. */
export type StudyExample = {
    slug: string;
    title: string;
    key_verse: string;
    line: ContextLine;
};

/** Uma série de estudos do autor, com as lições na ordem dela. */
export type StudyVolume = {
    slug: string;
    title: string;
    description: string | null;
    /** Cena sem o fundo (a da primeira lição que tiver). */
    cover_cutout_url: string | null;
    lessons: {
        slug: string;
        number: number | null;
        title: string;
        bible_reference: string | null;
        summary: string | null;
        cover_url: string | null;
    }[];
};

export type ReflectionCard = {
    slug: string;
    title: string;
    bible_reference: string | null;
    excerpt: string;
    cover_url: string | null;
    published_on: string | null;
};
