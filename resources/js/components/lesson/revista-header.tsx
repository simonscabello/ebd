import { KeyRound, Target } from 'lucide-react';
import { KeyVerseText } from '@/components/lesson/key-verse';
import { typeset } from '@/lib/utils';
import type { Lesson } from '@/types';

/**
 * Versículo-chave e alvo da lição, como na revista. Quem usa põe as divisórias.
 * Sem o texto do versículo, a linha do contexto já diz qual é ele.
 */
export function RevistaHeader({
    lesson,
}: {
    lesson: Pick<
        Lesson,
        'key_verse' | 'key_verse_passage' | 'context_line' | 'goal'
    >;
}) {
    return (
        <>
            {lesson.key_verse &&
                (lesson.key_verse_passage || !lesson.context_line) && (
                    <div>
                        <p className="flex items-center gap-2 text-sm font-medium text-primary">
                            <KeyRound className="size-4" /> Versículo-chave
                        </p>
                        <p className="mt-2 font-serif text-2xl leading-snug text-pretty italic lg:text-xl lg:leading-relaxed">
                            <KeyVerseText
                                reference={lesson.key_verse}
                                passage={lesson.key_verse_passage}
                                citeClassName="text-muted-foreground"
                            />
                        </p>
                    </div>
                )}
            {lesson.goal && (
                <div>
                    <p className="flex items-center gap-2 text-sm font-medium text-primary">
                        <Target className="size-4" /> Alvo da lição
                    </p>
                    <p className="mt-2 leading-relaxed text-pretty">
                        {typeset(lesson.goal)}
                    </p>
                </div>
            )}
        </>
    );
}
