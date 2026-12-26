<?php

use App\Http\Controllers\AccessLinkController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\AdventController;
use App\Http\Controllers\BibleController;
use App\Http\Controllers\CompleteProfileController;
use App\Http\Controllers\CreateChurchController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LessonAudioController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\LessonCoverController;
use App\Http\Controllers\LessonNoteController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\MaterialFileController;
use App\Http\Controllers\MyProgressController;
use App\Http\Controllers\MyWeekController;
use App\Http\Controllers\Owner;
use App\Http\Controllers\PodcastController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ReadingCheckinController;
use App\Http\Controllers\ReflectionController;
use App\Http\Controllers\ReflectionCoverController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\StudyQuestionController;
use App\Models\Classroom;
use App\Models\Series;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;
use Laravel\Fortify\Http\Controllers\RegisteredUserController;

/*
|--------------------------------------------------------------------------
| Área pública
|--------------------------------------------------------------------------
| Lições publicadas e públicas abrem sem login (link do WhatsApp -> conteúdo).
| As policies decidem o que cada pessoa pode ver; as rotas não exigem auth.
*/

Route::get('/', HomeController::class)->name('home');

// "Apoie a Didaché": ofertas voluntárias via Pix.
Route::get('apoie', [SiteController::class, 'support'])->name('support');

// Reflexões: o blog público do dono. Curtir e comentar não exigem conta.
Route::get('sitemap.xml', [SiteController::class, 'sitemap'])->name('sitemap');
Route::get('reflexoes', [ReflectionController::class, 'index'])->name('reflections.index');
Route::get('reflexoes/{reflection:slug}', [ReflectionController::class, 'show'])->name('reflections.show');
Route::get('reflexoes/{reflection:slug}/capa', [ReflectionCoverController::class, 'show'])
    ->middleware('throttle:covers')
    ->name('reflections.cover');
// Capa enviada por um agente (curl), sem sessão: o link assinado vem do save_reflection.
Route::post('reflexoes/{reflection}/capa-envio', [ReflectionCoverController::class, 'upload'])
    ->middleware(['signed', 'throttle:engagement'])
    ->name('reflections.cover.upload');
Route::post('reflexoes/{reflection:slug}/curtida', [ReflectionController::class, 'like'])
    ->middleware('throttle:engagement')
    ->name('reflections.like');
Route::post('reflexoes/{reflection:slug}/comentarios', [ReflectionController::class, 'comment'])
    ->middleware('throttle:public-comments')
    ->name('reflections.comments.store');

Route::get('licoes/{lesson:slug}', [LessonController::class, 'show'])->name('lessons.show');

// Texto das referências bíblicas clicáveis no estudo (painel com os versículos).
Route::get('biblia', BibleController::class)->middleware('throttle:library')->name('bible.show');

/*
| Estudo do aluno (exige login): semana de estudo, leituras marcadas e anotações.
*/
Route::middleware(['auth', 'throttle:engagement'])->group(function () {
    Route::get('minha-semana', MyWeekController::class)->name('my-week');
    Route::get('meu-progresso', MyProgressController::class)->name('my-progress');

    // Natal em Lucas: um capítulo por dia em dezembro (ver LukeAdvent).
    Route::get('natal', [AdventController::class, 'show'])->name('advent.show');
    Route::post('natal/{day}', [AdventController::class, 'store'])->whereNumber('day')->name('advent.checkins.store');
    Route::delete('natal/{day}', [AdventController::class, 'destroy'])->whereNumber('day')->name('advent.checkins.destroy');

    Route::post('licoes/{lesson:slug}/leituras', [ReadingCheckinController::class, 'store'])->name('lessons.checkins.store');
    Route::delete('licoes/{lesson:slug}/leituras', [ReadingCheckinController::class, 'destroy'])->name('lessons.checkins.destroy');
    Route::put('licoes/{lesson:slug}/anotacao', [LessonNoteController::class, 'update'])->name('lessons.note.update');

    // "Tirar dúvida" com a IA (limite diário na ação; aqui só contra rajadas).
    Route::post('licoes/{lesson:slug}/duvidas', [StudyQuestionController::class, 'store'])
        ->middleware('throttle:study-helper')
        ->name('lessons.questions.store');

    // Lembretes push: o aparelho se inscreve/desinscreve.
    Route::post('notificacoes/inscricao', [PushSubscriptionController::class, 'store'])->name('push.store');
    Route::delete('notificacoes/inscricao', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');
    Route::post('notificacoes/teste', [PushSubscriptionController::class, 'test'])->name('push.test');
});

/*
| Chamadas do service worker quando o navegador troca a inscrição de push
| (pushsubscriptionchange). Sem CSRF: o SW não tem o token da página. A
| inscrição antiga identifica o aparelho; sem ela, vale a sessão (cookie
| SameSite=Lax, que não vai em POST de outro site).
*/
Route::middleware('throttle:engagement')->group(function () {
    Route::get('notificacoes/chave', [PushSubscriptionController::class, 'key'])->name('push.key');
    Route::post('notificacoes/renovacao', [PushSubscriptionController::class, 'renew'])->name('push.renew');
});

Route::get('materiais/{material}/arquivo', MaterialFileController::class)
    ->middleware('throttle:downloads')
    ->name('materials.file');

Route::get('licoes/{lesson:slug}/audio', LessonAudioController::class)
    ->middleware('throttle:downloads')
    ->name('lessons.audio');

Route::get('licoes/{lesson:slug}/capa', LessonCoverController::class)
    ->middleware('throttle:covers')
    ->name('lessons.cover');

// Podcast da igreja: o endereço que se cadastra no Spotify for Creators.
Route::get('igrejas/{church:slug}/podcast.xml', PodcastController::class)
    ->middleware('throttle:library')
    ->name('churches.podcast');

// Link pessoal de acesso dos alunos: /entrar#token (ver AccessLinkController).
Route::get('entrar', [AccessLinkController::class, 'show'])->name('access-link.show');
Route::post('entrar', [AccessLinkController::class, 'store'])
    ->middleware('throttle:access-link')
    ->name('access-link.store');

// O cadastro público cria uma igreja: a mesma rota do Fortify, agora com limite.
// Registrada depois da do Fortify, substitui a dela.
if (Features::enabled(Features::registration())) {
    Route::post('register', [RegisteredUserController::class, 'store'])
        ->middleware(['guest:'.config('fortify.guard'), 'throttle:church-signup'])
        ->name('register.store');
}

// Cadastro que o aluno completa no primeiro acesso (ver EnsureProfileIsComplete).
Route::middleware('auth')->group(function () {
    Route::get('criar-igreja', [CreateChurchController::class, 'create'])->name('churches.create');
    Route::post('criar-igreja', [CreateChurchController::class, 'store'])
        ->middleware('throttle:church-signup')
        ->name('churches.store');
    Route::get('completar-cadastro', [CompleteProfileController::class, 'show'])->name('onboarding.show');
    Route::post('completar-cadastro', [CompleteProfileController::class, 'store'])->name('onboarding.store');
});

// Tutorial para instalar o app (PWA) no Android e no iPhone.
Route::inertia('instalar', 'install')->name('install');

// "Como funciona": ajuda para alunos e professores.
Route::inertia('ajuda', 'help')->name('help');

Route::get('biblioteca', LibraryController::class)
    ->middleware('throttle:library')
    ->name('library');

/*
|--------------------------------------------------------------------------
| Gestão de conteúdo (professores e administradores)
|--------------------------------------------------------------------------
*/

// Painel do dono do sistema: as igrejas, só com números, e o que cada uma tem liberado.
Route::middleware(['auth', 'can:own-platform'])
    ->prefix('dono')
    ->name('owner.')
    ->group(function () {
        Route::redirect('/', '/dono/igrejas');
        Route::get('igrejas', [Owner\ChurchController::class, 'index'])->name('churches.index');
        Route::get('biblioteca', [Owner\LibraryController::class, 'index'])->name('library.index');
        Route::put('igrejas/{church}', [Owner\ChurchController::class, 'update'])->name('churches.update');

        Route::resource('reflexoes', Owner\ReflectionController::class)
            ->parameters(['reflexoes' => 'reflection'])
            ->names('reflections')
            ->except(['show']);
        Route::post('reflexoes/{reflection}/capa', [ReflectionCoverController::class, 'store'])->name('reflections.cover.store');
        Route::delete('reflexoes/{reflection}/capa', [ReflectionCoverController::class, 'destroy'])->name('reflections.cover.destroy');
        Route::post('comentarios/{comment}/aprovar', [Owner\ReflectionController::class, 'approve'])->name('reflection-comments.approve');
        Route::delete('comentarios/{comment}', [Owner\ReflectionController::class, 'destroyComment'])->name('reflection-comments.destroy');
    });

Route::middleware(['auth', 'can:access-admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', Admin\DashboardController::class)->name('dashboard');
        Route::put('igreja-atual', [Admin\CurrentChurchController::class, 'update'])->name('current-church.update');
        Route::get('igreja', [Admin\ChurchSettingsController::class, 'edit'])->name('church.edit');
        Route::put('igreja', [Admin\ChurchSettingsController::class, 'update'])->name('church.update');
        Route::get('biblia/previa', Admin\BiblePreviewController::class)->name('bible.preview');
        Route::post('markdown/previa', Admin\MarkdownPreviewController::class)->name('markdown.preview');

        Route::resource('classes', Admin\ClassroomController::class)
            ->parameters(['classes' => 'classroom'])
            ->names('classrooms')
            ->except(['show', 'destroy']);

        // Página da classe (Resumo). Depois do resource, para "classes/criar" continuar valendo.
        Route::get('classes/{classroom}', Admin\ClassroomOverviewController::class)->name('classrooms.show');

        Route::get('classes/{classroom}/domingos', [Admin\ClassMeetingController::class, 'index'])->name('classrooms.meetings.index');
        Route::get('classes/{classroom}/chamada', [Admin\ClassMeetingController::class, 'today'])->name('classrooms.meetings.today');
        Route::get('classes/{classroom}/licoes', Admin\ClassroomLessonsController::class)->name('classrooms.lessons');
        Route::post('classes/{classroom}/licao-atual', [Admin\CurrentLessonController::class, 'update'])->name('classrooms.current-lesson.update');
        Route::post('classes/{classroom}/licao-atual/concluir', [Admin\CurrentLessonController::class, 'advance'])->name('classrooms.current-lesson.advance');
        Route::post('classes/{classroom}/serie-atual', [Admin\CurrentLessonController::class, 'series'])->name('classrooms.current-series.update');
        Route::post('series/{series}/concluir', [Admin\CurrentLessonController::class, 'conclude'])->name('series.conclude');
        Route::post('series/{series}/reabrir', [Admin\CurrentLessonController::class, 'reopen'])->name('series.reopen');
        Route::get('classes/{classroom}/domingos/{meeting}', [Admin\ClassMeetingController::class, 'show'])
            ->scopeBindings()
            ->name('classrooms.meetings.show');
        Route::put('encontros/{meeting}', [Admin\ClassMeetingController::class, 'update'])->name('meetings.update');
        Route::put('encontros/{meeting}/anotacao', [Admin\MeetingNoteController::class, 'update'])->name('meetings.notes.update');
        Route::post('encontros/{meeting}/cancelar', [Admin\MeetingStatusController::class, 'cancel'])->name('meetings.cancel');
        Route::post('encontros/{meeting}/restaurar', [Admin\MeetingStatusController::class, 'restore'])->name('meetings.restore');
        Route::post('encontros/{meeting}/realizado', [Admin\MeetingStatusController::class, 'held'])->name('meetings.held');
        Route::put('encontros/{meeting}/chamada', [Admin\AttendanceController::class, 'update'])->name('meetings.attendance.update');
        Route::post('encontros/{meeting}/encerrar', [Admin\AttendanceController::class, 'finish'])->name('meetings.finish');

        // Endereços antigos (atalhos salvos no app instalado). Só GET: Route::redirect
        // aceitaria qualquer verbo e engoliria envios de formulário.
        Route::get('classes/{classroom}/agenda', fn (Classroom $classroom) => redirect()->route('admin.classrooms.meetings.index', $classroom, 301));
        Route::get('classes/{classroom}/evolucao', fn (Classroom $classroom) => redirect()->route('admin.classrooms.show', $classroom, 301));

        // Alunos: a lista, a ficha de cada um e as anotações do professor.
        Route::get('classes/{classroom}/alunos', [Admin\StudentController::class, 'index'])->name('classrooms.students.index');
        Route::post('classes/{classroom}/alunos', [Admin\StudentAccessController::class, 'store'])->name('classrooms.students.store');
        Route::get('classes/{classroom}/alunos/{user}', [Admin\StudentController::class, 'show'])->name('classrooms.students.show');
        Route::put('classes/{classroom}/alunos/{user}', [Admin\StudentController::class, 'update'])->name('classrooms.students.update');
        Route::post('classes/{classroom}/alunos/{user}/mover', [Admin\StudentController::class, 'move'])->name('classrooms.students.move');
        Route::post('classes/{classroom}/alunos/{user}/anotacoes', [Admin\StudentNoteController::class, 'store'])->name('classrooms.students.notes.store');
        Route::put('anotacoes/{note}', [Admin\StudentNoteController::class, 'update'])->name('notes.update');
        Route::delete('anotacoes/{note}', [Admin\StudentNoteController::class, 'destroy'])->name('notes.destroy');

        // Vínculos (adicionar por e-mail, remover da classe) e link pessoal.
        Route::get('programas', [Admin\ProgramController::class, 'index'])->name('programs.index');
        Route::post('programas', [Admin\ProgramController::class, 'store'])->name('programs.store');
        Route::put('programas/{program}', [Admin\ProgramController::class, 'update'])->name('programs.update');
        Route::post('programas/{program}/coordenadores', [Admin\ProgramCoordinatorController::class, 'store'])->name('programs.coordinators.store');
        Route::delete('programas/{program}/coordenadores/{user}', [Admin\ProgramCoordinatorController::class, 'destroy'])->name('programs.coordinators.destroy');
        Route::post('classes/{classroom}/membros', [Admin\ClassroomMemberController::class, 'store'])->name('classrooms.members.store');
        Route::delete('classes/{classroom}/membros/{user}', [Admin\ClassroomMemberController::class, 'destroy'])->name('classrooms.members.destroy');
        Route::post('classes/{classroom}/membros/{user}/restaurar', [Admin\ClassroomMemberController::class, 'restore'])
            ->middleware('signed')
            ->name('classrooms.members.restore');
        Route::post('classes/{classroom}/membros/{user}/link', [Admin\StudentAccessController::class, 'issue'])->name('classrooms.members.link.store');
        Route::delete('classes/{classroom}/membros/{user}/link', [Admin\StudentAccessController::class, 'revoke'])->name('classrooms.members.link.destroy');

        Route::get('classes/{classroom}/relatorio', Admin\ClassroomReportController::class)->name('classrooms.report');
        Route::get('classes/{classroom}/duvidas', Admin\ClassroomQuestionController::class)->name('classrooms.questions');

        Route::get('classes/{classroom}/membros', fn (Classroom $classroom) => redirect()->route('admin.classrooms.students.index', $classroom, 301));
        // Endereço antigo do relatório da série: só redireciona quem vê o
        // relatório (senão o slug de uma turma de outra igreja vazaria).
        Route::get('series/{series}/relatorio', function (Series $series) {
            abort_unless(Gate::allows('viewReport', $series), 404);

            return redirect()->route('admin.classrooms.report', [$series->classroom, 'serie' => $series->id], 301);
        });

        Route::resource('series', Admin\SeriesController::class)
            ->parameters(['series' => 'series'])
            ->except(['show']);

        Route::resource('licoes', Admin\LessonController::class)
            ->parameters(['licoes' => 'lesson'])
            ->names('lessons')
            ->except(['show']);

        Route::post('series/{series}/versoes', [Admin\SeriesVersionController::class, 'store'])->name('series.versions.store');
        Route::get('series/{series}/atualizacao', [Admin\SeriesUpdateController::class, 'show'])->name('series.changes');
        Route::post('series/{series}/atualizacao/vista', [Admin\SeriesUpdateController::class, 'acknowledge'])->name('series.changes.acknowledge');
        Route::get('biblioteca-oficial', [Admin\OfficialLibraryController::class, 'index'])->name('library.index');
        Route::get('biblioteca-oficial/{series}', [Admin\OfficialLibraryController::class, 'show'])->name('library.show');
        Route::post('biblioteca-oficial/{series}/usar', [Admin\OfficialLibraryController::class, 'copy'])->name('library.copy');
        Route::post('licoes/{lesson}/status', Admin\LessonStatusController::class)->name('lessons.status');
        Route::post('licoes/{lesson}/audio', Admin\LessonAudioController::class)->name('lessons.audio');
        Route::post('licoes/{lesson}/capa', [Admin\LessonCoverController::class, 'store'])->name('lessons.cover.store');
        Route::delete('licoes/{lesson}/capa', [Admin\LessonCoverController::class, 'destroy'])->name('lessons.cover.destroy');
        Route::put('licoes/{lesson}/ordem/{relation}', Admin\LessonOrderController::class)
            ->whereIn('relation', ['materials', 'readings', 'blocks'])
            ->name('lessons.reorder');

        Route::scopeBindings()->group(function () {
            Route::post('licoes/{lesson}/materiais', [Admin\LessonMaterialController::class, 'store'])->name('lessons.materials.store');
            // POST (e não PUT) para permitir envio de arquivo via multipart.
            Route::post('licoes/{lesson}/materiais/{material}', [Admin\LessonMaterialController::class, 'update'])->name('lessons.materials.update');
            Route::delete('licoes/{lesson}/materiais/{material}', [Admin\LessonMaterialController::class, 'destroy'])->name('lessons.materials.destroy');

            Route::post('licoes/{lesson}/blocos', [Admin\LessonBlockController::class, 'store'])->name('lessons.blocks.store');
            Route::put('licoes/{lesson}/blocos/{block}', [Admin\LessonBlockController::class, 'update'])->name('lessons.blocks.update');
            Route::delete('licoes/{lesson}/blocos/{block}', [Admin\LessonBlockController::class, 'destroy'])->name('lessons.blocks.destroy');

            Route::post('licoes/{lesson}/leituras', [Admin\LessonReadingController::class, 'store'])->name('lessons.readings.store');
            Route::put('licoes/{lesson}/leituras/{reading}', [Admin\LessonReadingController::class, 'update'])->name('lessons.readings.update');
            Route::delete('licoes/{lesson}/leituras/{reading}', [Admin\LessonReadingController::class, 'destroy'])->name('lessons.readings.destroy');
        });
    });

require __DIR__.'/settings.php';
