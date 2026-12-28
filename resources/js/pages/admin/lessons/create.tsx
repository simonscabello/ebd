import { Head } from '@inertiajs/react';
import { LessonForm } from '@/components/admin/lesson-form';
import { Page, PageHeader } from '@/components/page';
import { dashboard } from '@/routes/admin';
import { index as lessonsIndex } from '@/routes/admin/lessons';
import { index as studiesIndex } from '@/routes/owner/library';
import type { Classroom, Option, Series } from '@/types';

type Props = {
    classrooms: Classroom[];
    series: Series[];
    defaults: {
        classroom_id: number | null;
        series_id: number | null;
    };
    visibilities: Option[];
    isOpenStudy: boolean;
};

export default function CreateLesson({
    classrooms,
    series,
    defaults,
    visibilities,
    isOpenStudy,
}: Props) {
    return (
        <>
            <Head title="Nova lição" />
            <Page>
                <PageHeader
                    breadcrumbs={
                        isOpenStudy
                            ? [
                                  {
                                      title: 'Estudos',
                                      href: studiesIndex.url(),
                                  },
                                  { title: 'Nova lição' },
                              ]
                            : [
                                  {
                                      title: 'Visão geral',
                                      href: dashboard.url(),
                                  },
                                  { title: 'Lições', href: lessonsIndex.url() },
                                  { title: 'Nova' },
                              ]
                    }
                    title="Nova lição"
                    description="A lição começa como rascunho. Depois você adiciona leituras, blocos de aprofundamento e materiais e publica."
                />
                <LessonForm
                    classrooms={classrooms}
                    series={series}
                    visibilities={visibilities}
                    isOpenStudy={isOpenStudy}
                    initial={{
                        classroom_id: defaults.classroom_id,
                        series_id: defaults.series_id,
                        number: '',
                        title: '',
                        slug: '',
                        bible_reference: '',
                        key_verse: '',
                        goal: '',
                        summary: '',
                        content:
                            '## I. \n\n### 1. \n\n## II. \n\n## III. \n\n## Conclusão\n\n',
                        visibility: 'public',
                        vacation_from: '',
                        author_ids: [],
                    }}
                />
            </Page>
        </>
    );
}
