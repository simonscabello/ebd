<?php

namespace App\Http\Resources;

use App\Models\Lesson;
use App\Support\Bible\Bible;
use App\Support\Bible\ContextLine;
use App\Support\ChurchCalendar;
use App\Support\Markdown;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representação de uma lição para leitura (página da lição, home, biblioteca).
 * Relações só entram quando carregadas. Blocos e materiais do professor são
 * filtrados na consulta (LessonController::present) e só aparecem aqui se
 * foram carregados para quem pode vê-los.
 *
 * @mixin Lesson
 */
class LessonResource extends JsonResource
{
    private bool $withContent = false;

    private bool $withTeacherContent = false;

    /** Inclui o conteúdo completo em HTML (página da lição). */
    public function withContent(): static
    {
        $this->withContent = true;

        return $this;
    }

    public function withTeacherContent(bool $allowed): static
    {
        $this->withTeacherContent = $allowed;

        return $this;
    }

    /**
     * Chaves inteiras vêm dos blocos mergeWhen, achatados pelo JsonResource.
     *
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {
        $date = $this->scheduled_for;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'number' => $this->number,
            'display_title' => $this->displayTitle(),
            'slug' => $this->slug,
            'url' => route('lessons.show', $this->slug),
            'cover_url' => $this->coverUrl(thumbnail: true),
            // Capa inteira, para o destaque do Início (a miniatura borra em tela grande).
            'cover_large_url' => $this->coverUrl(),
            'cover_cutout_url' => $this->coverCutoutUrl(),
            'summary' => $this->summary,
            'scheduled_for' => $date?->toDateString(),
            'date_label' => $date ? ChurchCalendar::formatLong($date) : null,
            'date_short' => $date ? ChurchCalendar::formatShort($date) : null,
            'days_until' => $date ? ChurchCalendar::daysUntil($date) : null,
            'date_parts' => $date ? [
                'day' => $date->format('j'),
                'month' => ChurchCalendar::monthShort($date),
            ] : null,
            'bible_reference' => $this->bible_reference,
            'key_verse' => $this->key_verse,
            'key_verse_passage' => Bible::passageFor($this->resource, $this->key_verse),
            'goal' => $this->goal,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'visibility' => $this->visibility->value,
            'is_public' => $this->isPublic(),
            'classroom' => ClassroomResource::make($this->whenLoaded('classroom')),
            'series' => SeriesResource::make($this->whenLoaded('series')),
            'authors' => $this->whenLoaded('authors', fn () => $this->authors->pluck('name')->all()),
            'materials' => LessonMaterialResource::collection($this->whenLoaded('materials')),
            'readings' => $this->whenLoaded('readings', fn () => LessonReadingResource::forWeek($this->resource->readingsNow(), $this->resource->readingWeekdayToday())),
            'blocks' => $this->whenLoaded('blocks', fn () => LessonBlockResource::collection(
                $this->blocks->reject->isForTeachers()->values()
            )),
            'meetings' => ClassMeetingResource::collection($this->whenLoaded('meetings')),
            'materials_count' => $this->whenCounted('materials'),
            $this->mergeWhen($this->withContent, fn () => [
                'bible_passage' => Bible::passageFor($this->resource, $this->bible_reference),
                'context_line' => ContextLine::make($this->bible_reference, $this->key_verse),
                'content_html' => Markdown::toHtml($this->content),
                'topics' => Markdown::headings($this->content),
            ]),
            $this->mergeWhen($this->withTeacherContent && $this->relationLoaded('blocks'), fn () => [
                'teacher_blocks' => LessonBlockResource::collection($this->blocks->filter->isForTeachers()->values()),
            ]),
            'headline' => $this->when(isset($this->resource->headline), fn () => $this->resource->headline),
        ];
    }
}
