/**
 * Tipos espelhando os API Resources do Laravel (app/Http/Resources).
 */

export type Classroom = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    is_active: boolean;
    /** Dia do encontro (ISO: 1 = segunda ... 7 = domingo). */
    meeting_weekday?: number;
    meeting_weekday_label?: string;
    /** "domingo", "quarta-feira". */
    meeting_day?: string;
    /** "Domingo" ou "Encontro" nos outros dias. */
    meeting_name?: string;
    meeting_name_plural?: string;
    program_name?: string | null;
    /** "EBD", "Discipulado": entra nos textos ("Amanhã tem EBD!"). */
    program_short_name?: string | null;
    /** Férias marcadas e ainda não terminadas (Y-m-d). */
    vacation?: Vacation | null;
};

export type Vacation = { starts_on: string; ends_on: string };

export type Series = {
    id: number;
    title: string;
    slug: string;
    description: string | null;
    starts_on: string | null;
    ends_on: string | null;
    classroom_id: number;
    classroom?: Classroom;
    lessons_count?: number;
    /** Cópia de estudo oficial com versão nova publicada. */
    update_available?: { from: number; to: number } | null;
};

export type MaterialTypeValue =
    | 'pdf'
    | 'file'
    | 'link'
    | 'video'
    | 'audio'
    | 'reference';

export type Audience = 'teacher' | 'student';

export type LessonMaterial = {
    id: number;
    type: MaterialTypeValue;
    type_label: string;
    audience: Audience;
    title: string;
    description: string | null;
    url: string | null;
    embed_url: string | null;
    is_primary: boolean;
    position: number;
    file: {
        name: string | null;
        extension: string;
        mime_type: string | null;
        size: string | null;
        open_url: string;
        download_url: string;
    } | null;
};

export type BibleVerse = { chapter: number; verse: number; text: string };

/**
 * Texto de uma referência, quando ela foi reconhecida e o texto bíblico está
 * importado. Nulo = mostrar só a referência, como sempre.
 */
/** O versículo-chave dentro do trecho (ver App\Support\Bible\ContextLine). */
export type ContextLine = {
    verse: string;
    from: string;
    to: string;
    /** Versículos do trecho antes dele. */
    before: number;
    total: number;
};

export type BiblePassage = {
    /** Forma canônica, ex.: "Lucas 5.12-16". */
    label: string;
    version: string;
    credit: string;
    verses: BibleVerse[];
};

export type LessonReading = {
    id: number;
    /** Sequência: semana da lição em que a leitura aparece. */
    week: number;
    weekday: number | null;
    weekday_label: string | null;
    weekday_short: string | null;
    is_today: boolean;
    reference: string;
    passage: BiblePassage | null;
    notes: string | null;
    position: number;
};

export type LessonBlockKind =
    | 'roteiro'
    | 'extra_time'
    | 'accuracy_note'
    | 'teacher_note'
    | 'context'
    | 'theology'
    | 'curiosity'
    | 'application'
    | 'concept';

export type LessonBlock = {
    id: number;
    kind: LessonBlockKind;
    kind_label: string;
    audience: Audience;
    title: string | null;
    display_title: string;
    body_html: string | null;
    body?: string;
    drip_weekday: number | null;
    drip_weekday_label: string | null;
    position: number;
};

export type MeetingStatus = 'planned' | 'held' | 'cancelled';

export type ClassMeeting = {
    id: number;
    held_on: string;
    date_label: string;
    date_short: string;
    days_until: number;
    status: MeetingStatus;
    status_label: string;
    title: string | null;
    lesson_id: number | null;
    lesson?: {
        id: number;
        title: string;
        display_title: string;
        number: number | null;
        slug: string;
        status: LessonStatus;
    } | null;
    has_attendance: boolean;
    visitors_count: number;
    notes?: string | null;
};

export type LessonStatus = 'draft' | 'published';

/** Lição no seletor dos domingos. */
export type LessonOption = {
    id: number;
    label: string;
    status: LessonStatus;
    series_id: number | null;
    series_title?: string | null;
};

/** Presentes, esperados (alunos que contavam) e visitantes de um domingo. */
export type SundaySummary = {
    present: number;
    expected: number;
    visitors: number;
    rate: number | null;
};

export type Lesson = {
    id: number;
    title: string;
    number: number | null;
    display_title: string;
    slug: string;
    url: string;
    /** Miniatura da capa (400 px), quando a lição tem. */
    cover_url: string | null;
    cover_large_url: string | null;
    /** Capa sem o fundo papel (WebP transparente), quando a ilustração tem. */
    cover_cutout_url: string | null;
    summary: string | null;
    scheduled_for: string | null;
    date_label: string | null;
    date_short: string | null;
    days_until: number | null;
    date_parts: { day: string; month: string } | null;
    bible_reference: string | null;
    key_verse: string | null;
    /** Texto do versículo-chave, quando a referência é reconhecida. */
    key_verse_passage: BiblePassage | null;
    goal: string | null;
    status: LessonStatus;
    status_label: string;
    visibility: 'public' | 'members';
    is_public: boolean;
    classroom?: Classroom;
    series?: Series | null;
    authors?: string[];
    materials?: LessonMaterial[];
    readings?: LessonReading[];
    blocks?: LessonBlock[];
    teacher_blocks?: LessonBlock[];
    meetings?: ClassMeeting[];
    materials_count?: number;
    /** Só na página da lição. */
    bible_passage?: BiblePassage | null;
    context_line?: ContextLine | null;
    content_html?: string | null;
    topics?: string[];
    headline?: string | null;
};

/** "Ouvir estudo": arquivo do áudio narrado do estudo. */
export type LessonAudioFile = {
    url: string;
    duration: number | null;
    /** Mensagem pronta para o WhatsApp, com o link que abre a lição no player. */
    share_text: string;
};

/** Áudio do estudo na gestão (LessonAudioResource::manage). */
export type LessonAudioManage = {
    file: LessonAudioFile | null;
    status: 'none' | 'generating' | 'ready' | 'failed';
    stale: boolean;
    error: string | null;
    generated_at: string | null;
    has_content: boolean;
    /** Liberado pelo dono para a igreja da lição. */
    enabled: boolean;
    /** Áudios que a igreja ainda pode gerar neste mês. */
    remaining: number;
    monthly_limit: number;
    /** Só para administrador: gerar de novo com o áudio em dia, e quanto deve custar. */
    regenerate: { minutes: number; usd: number; brl: number } | null;
};

export type Option<T = string> = { value: T; label: string };

export type Paginated<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
};

/** Um dia da semana de estudo (StudyWeekQuery). */
export type StudyWeekDay = {
    date: string;
    weekday: number;
    label: string;
    short: string;
    is_today: boolean;
    /** O dia do encontro (último da semana de leitura). */
    is_meeting_day: boolean;
    is_future: boolean;
    done: boolean;
    readings: LessonReading[];
    blocks_count: number;
    /** Curiosidades e conceitos do dia (não bloqueados: a lição mostra tudo). */
    blocks: LessonBlock[];
};

/** A semana de estudo da lição atual (Início e "Leituras da semana"). */
export type StudyWeek = {
    today: string;
    weekday: number;
    streak: { current: number; best: number; today_done: boolean };
    meeting: {
        held_on: string;
        date_label: string;
        /** Dia da semana do encontro, minúsculo ("domingo"). */
        day: string;
        days_until: number;
        index: number;
        total: number;
    } | null;
    preparing: boolean;
    lesson: {
        id: number;
        slug: string;
        url: string;
        display_title: string;
        number: number | null;
        title: string;
        bible_reference: string | null;
    } | null;
    days?: StudyWeekDay[];
    todayBlocks?: LessonBlock[];
    progress?: { days_done: number; days_total: number };
};
