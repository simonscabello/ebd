<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AddManagedStudent;
use App\Mcp\Tools\AdvanceLessonTool;
use App\Mcp\Tools\CancelMeetingTool;
use App\Mcp\Tools\FinishMeetingTool;
use App\Mcp\Tools\GetClassroomOverview;
use App\Mcp\Tools\GetLesson;
use App\Mcp\Tools\GetStudentProgress;
use App\Mcp\Tools\ListClassrooms;
use App\Mcp\Tools\ListLessons;
use App\Mcp\Tools\ListMeetings;
use App\Mcp\Tools\ListReflections;
use App\Mcp\Tools\ListStudents;
use App\Mcp\Tools\MoveStudent;
use App\Mcp\Tools\RecordAttendanceTool;
use App\Mcp\Tools\RemoveLessonItem;
use App\Mcp\Tools\SaveLessonBlockTool;
use App\Mcp\Tools\SaveLessonCoverTool;
use App\Mcp\Tools\SaveLessonDraft;
use App\Mcp\Tools\SaveLessonMaterial;
use App\Mcp\Tools\SaveLessonReading;
use App\Mcp\Tools\SaveMeetingTool;
use App\Mcp\Tools\SaveReflectionTool;
use App\Mcp\Tools\SetCurrentLessonTool;
use App\Mcp\Tools\UpdateStudent;
use Laravel\Mcp\Server;

/**
 * Servidor MCP do EBD (rota /mcp, ver routes/ai.php).
 *
 * Agentes de IA (Claude no navegador, no celular ou no Claude Code) operam o
 * app em nome de um professor ou administrador, com as mesmas permissões das
 * telas de gestão. Só as reflexões do dono podem ser publicadas por aqui;
 * publicar lições e apagar dados ficam de fora de propósito.
 */
class EbdServer extends Server
{
    protected string $name = 'Didaché';

    protected string $version = '1.0.0';

    /** Todas as ferramentas numa página só: nem todo cliente pede a página seguinte. */
    public int $defaultPaginationLength = 50;

    protected string $instructions = <<<'MARKDOWN'
        Servidor da Didaché, um site de estudos bíblicos e reflexões aberto a qualquer pessoa.
        Você age em nome da pessoa logada, com as permissões dela. Classes, alunos e encontros
        são uma parte secundária: só trate deles quando a pessoa pedir.

        Reflexões (o blog do dono do site; só a conta dele tem estas ferramentas):
        - Use list_reflections e save_reflection direto, sem passar pelas classes.
        - Podem ser publicadas por aqui, quando a pessoa pedir; mostre o texto formatado e a capa antes.

        Estudos (nas ferramentas, "lição" é o mesmo que estudo):
        - Os estudos do site ficam na "Biblioteca oficial": pegue o slug dela em list_classrooms.
          Uma classe pode ter cópia da mesma série; se a pessoa não falar da classe, use a biblioteca.
          Se a biblioteca não aparecer na lista, use a classe que a pessoa indicar.
        - O que você cria ou edita fica como rascunho. Num estudo publicado, só a capa muda por aqui.
        - Publicar é sempre feito pela pessoa, no site; ofereça o link (edit_url). Numa classe,
          publicar avisa os alunos por notificação.

        Classes:
        - Cada classe se reúne num dia da semana; encontros em outro dia são recusados.
        - A lição atual fica quantos encontros precisar. Para trocar, use set_current_lesson; quando
          terminar, advance_lesson (ou finish_meeting com continues=false). A agenda não é planejada:
          só o próximo encontro existe adiantado, com a lição atual.
        - Se uma ferramenta devolver mais de um aluno com o nome, pergunte qual é e use o id.

        Sempre:
        - Datas em AAAA-MM-DD, no fuso da igreja da classe.
        - Antes de alterar algo que a pessoa não pediu explicitamente, confirme com ela.
        - As alterações ficam registradas em nome da pessoa.
    MARKDOWN;

    protected array $tools = [
        // Consultas
        ListClassrooms::class,
        GetClassroomOverview::class,
        ListLessons::class,
        GetLesson::class,
        ListMeetings::class,
        ListStudents::class,
        GetStudentProgress::class,

        // Lições (sempre rascunho)
        SaveLessonDraft::class,
        SaveLessonBlockTool::class,
        SaveLessonReading::class,
        SaveLessonMaterial::class,
        SaveLessonCoverTool::class,
        RemoveLessonItem::class,

        // Agenda e presença
        SetCurrentLessonTool::class,
        AdvanceLessonTool::class,
        SaveMeetingTool::class,
        RecordAttendanceTool::class,
        FinishMeetingTool::class,
        CancelMeetingTool::class,

        // Alunos
        AddManagedStudent::class,
        UpdateStudent::class,
        MoveStudent::class,

        // Reflexões (só o dono do site)
        ListReflections::class,
        SaveReflectionTool::class,
    ];
}
