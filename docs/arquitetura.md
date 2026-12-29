# Arquitetura e decisões

Documento curto com o "porquê" das escolhas. Para rodar o projeto, veja o [README](../README.md).

## Visão geral

Monólito Laravel com Inertia + React. Sem API separada, sem microsserviços. A organização segue o que um desenvolvedor Laravel espera encontrar:

```
Request ─▶ Form Request (validação) ─▶ Controller (fino) ─▶ Policy (autorização)
                                              │
                                              ├─▶ Action (regra de negócio / escrita)
                                              └─▶ Query (leitura mais elaborada)
                                              │
                                              ▼
                                   API Resource ─▶ Inertia::render(page, props)
```

- **Actions** (`app/Actions`) concentram as regras: `CreateLesson`, `UpdateLesson`, `ChangeLessonStatus`, `GenerateLessonSlug`, `StoreLessonMaterial`, `ReorderLessonItems`, `AddClassroomMember`… Uma classe, um método `handle()`, injetável por container. CRUD trivial sem regra (editar uma leitura, por exemplo) fica no controller com `$model->update($request->validated())`.
- **Queries** (`app/Queries`) para leituras com regra: `CurrentLessonQuery` (lição da semana), `StudyWeekQuery`, `AttendanceBookQuery`, `HomeStudyQuery`, `ClassroomOverviewQuery` (gestão da classe) e `LibrarySearch` (busca).
- **Resources** (`app/Http/Resources`) definem o formato dos dados enviados às páginas. São os mesmos que uma API REST devolveria.
- **Sem repository pattern**: o Eloquent já é a camada de persistência; escopos (`Lesson::visibleTo()`, `ClassMeeting::active()`) cobrem a reutilização de consultas.
- **DTOs** não foram criados: os Form Requests já entregam arrays validados e as Actions documentam o que esperam.

## Modelagem

```
users ──< classroom_user >── classrooms ──< series ──< lessons ──< lesson_blocks
  │         (role: teacher|student)  │                   │   ├──< lesson_materials
  ├──< access_links                  │                   │   └──< lesson_readings
  ├──< reading_checkins >────────────┼───────────────────┤
  ├──< lesson_notes >────────────────┼───────────────────┘
  ├──< user_badges                   └──< class_meetings ──< attendances
  └──< lesson_authors                     (encontros: domingo x lição)
```

| Tabela               | Observações                                                                                                                                                                                                                                                                                                                                                                                                      |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `users`              | `is_admin` para a administração geral. `avatar_path`: foto de perfil no disco `public` (o app recorta e reduz para 512px antes de enviar). `email` e `password` são opcionais: aluno criado pelo professor entra pelo link pessoal até completar o cadastro. `phone` (só dígitos, com DDI) monta o link do WhatsApp. `birth_date` e `gender` (`male`/`female`) servem aos aniversários e ao relatório da classe. |
| `classroom_user`     | Papel **por classe** (`teacher`/`student`), com `unique(classroom_id, user_id)`. `created_at` é a data de entrada na classe (usada nos indicadores de presença).                                                                                                                                                                                                                                                 |
| `classrooms`         | Classe (Jovens, Adultos…). `Classroom` porque `Class` é palavra reservada. `current_lesson_id` / `current_series_id` / `current_lesson_started_at`: o que a classe estuda agora.                                                                                                                                                                                                                                 |
| `series`             | A revista/trimestre de uma classe. Slug único por classe. `concluded_at`: marcada como concluída pelo professor.                                                                                                                                                                                                                                                                                                 |
| `lessons`            | Espelha a lição da revista: `number` (único por série), título, texto base, `key_verse`, `goal` e o estudo principal em Markdown (`content`). `status` é só editorial. `studied_at`: quando a classe concluiu a lição. `scheduled_for` é **cache** (ver abaixo).                                                                                                                                                 |
| `class_meetings`     | **Encontros** da classe: `held_on`, `lesson_id` (opcional), `status` (`planned`/`held`/`cancelled`), `title`, `notes` (só professor), `attendance_taken_at`, `visitors_count`. Único por classe e dia.                                                                                                                                                                                                           |
| `lesson_blocks`      | Blocos além do estudo principal: `kind` (roteiro, se houver tempo, nota de precisão, notas, contexto, teologia, curiosidade, aplicação, conceito), `audience` (`teacher`/`student`), Markdown e `drip_weekday`.                                                                                                                                                                                                  |
| `lesson_materials`   | Uma tabela para todos os tipos (`pdf`, `file`, `link`, `video`, `audio`, `reference`). `audience` separa material só do professor (ex.: manual completo do NotebookLM).                                                                                                                                                                                                                                          |
| `lesson_readings`    | Leituras da semana; `weekday` ISO (1 = segunda … 7 = domingo) ou nulo.                                                                                                                                                                                                                                                                                                                                           |
| `bible_verses`       | Texto bíblico (uma versão, NAA), um versículo por linha com `book` (1–66, `App\Enums\BibleBook`), `chapter`, `verse`. Preenchida por `bible:import`, nunca por migration ou seed versionado: o texto tem direitos autorais e fica fora do Git.                                                                                                                                                                   |
| `access_links`       | Links pessoais de acesso. Só o hash sha256 do token; no máximo um ativo por pessoa (índice único parcial); contador de uso.                                                                                                                                                                                                                                                                                      |
| `reading_checkins`   | Leitura marcada: uma por pessoa, lição e dia do plano (`weekday`), marcável a qualquer momento. `read_on` guarda quando a pessoa marcou (fuso da igreja).                                                                                                                                                                                                                                                        |
| `lesson_notes`       | Anotação pessoal. **Privada**: não existe rota nem prop que a entregue a outra pessoa.                                                                                                                                                                                                                                                                                                                           |
| `user_badges`        | Selos pessoais; os "por trimestre" guardam `series_id`. Único por pessoa, selo e série.                                                                                                                                                                                                                                                                                                                          |
| `push_subscriptions` | Aparelhos inscritos nos lembretes (Web Push): `endpoint` único, chaves `p256dh`/`auth` do navegador. Um aparelho pertence a quem entrou por último nele.                                                                                                                                                                                                                                                         |
| `attendances`        | Presença = existir a linha. Falta só conta em encontro com chamada feita e para quem já estava na classe.                                                                                                                                                                                                                                                                                                        |

Integridade no banco, não só na aplicação: FKs com `restrict`/`cascade` conforme o caso, `CHECK` para todos os enums, `CHECK` que proíbe liberar em "Para hoje" um bloco do professor e que exige arquivo ou URL nos materiais (exceto referências).

**JSON/JSONB não foi usado**: tudo que existe hoje é claramente relacional.

### Referências bíblicas

A referência continua sendo texto livre (`lessons.bible_reference`, `lesson_readings.reference`): é o que o professor escreve e o que a tela mostra. O texto do trecho é resolvido **na leitura**, por `App\Support\Bible\Reference::parse()` (entende "Lc 5.12-16", "Sl 23", "Gn 1.1-2.3", "Mt 5.3-12; 6.9-13", "Jo 3.16,18", livros numerados e nomes sem acento) e `Bible::passage()`, que consulta `bible_verses` por trecho, na ordem escrita. Referência não reconhecida ou texto não importado devolvem `null`, e os Resources entregam `passage: null`: nada quebra, só não aparece o texto. Não há cache: é uma consulta por trecho em índice único, mais barata do que invalidar cache a cada reimportação.

Não guardamos o texto na lição de propósito: trocar a versão bíblica (reimportar) atualiza todas as lições de uma vez, e a referência escrita nunca diverge do texto exibido.

**Soft delete só em `lessons`**: lições são o acervo de longo prazo. Ao excluir, os domingos planejados ficam livres e os encontros já realizados continuam como histórico; se era a lição atual, a classe passa para a próxima da série.

A linha do contexto (`App\Support\Bible\ContextLine` + `context-line.tsx`) mostra o versículo-chave dentro do texto base, um traço por versículo, na lição e no topo do Início. Trecho que atravessa capítulos ou cita um capítulo inteiro usa o número de versículos da Bíblia importada; sem ela, com mais de 60 versículos ou com o versículo fora do trecho, a linha não aparece e a página mostra só as referências.

### Lição atual x domingo (encontros)

A revista tem ~18 lições, mas há domingos sem EBD e lições que ocupam dois ou três domingos porque a conversa rendeu. Por isso a classe segue uma **lição atual** (`classrooms.current_lesson_id`), e o domingo é só quando ela acontece.

- **Lição atual**: fica quantos domingos precisar e só muda quando o professor conclui ("Concluir e passar para a próxima", ou "Encerrar aula" com a lição terminada: `AdvanceLesson`). A próxima é a primeira não estudada da série atual depois dela na ordem do `number`; sem seguinte, a que ficou para trás. "Estudar esta agora" (`SetCurrentLesson`) troca à mão; "Tornar série atual" (`SetCurrentSeries`) começa uma série; "Marcar como concluída" (`ConcludeSeries`) fecha a série e dá o selo de presença.
- **Encontros como projeção** (`SyncUpcomingMeeting`): só o próximo encontro em aberto existe adiantado, com a lição atual; ele roda nas ações e de hora em hora (cada igreja vira o dia no seu fuso). Encontro com chamada, encerrado, realizado, "sem EBD" ou com título (evento ou aula especial) não muda. "Sem EBD" cancela o domingo e a lição atual vai para o seguinte; "Voltar a ter EBD" desfaz.
- **Férias** (`programs.vacation_starts_on`/`vacation_ends_on`, `SetProgramVacation`): a administração marca o período em Programas, e vale para todas as classes do programa. A projeção pula o período: a lição atual vai para o primeiro encontro da volta, sem lembretes nem chamada no meio. Encontro com título (evento) continua. Os dias de férias não contam como dias sem leitura em "Precisa de atenção". **Lição das férias** (`lessons.vacation_from`, `VacationLessonQuery`): no período, a última que já começou toma o lugar da atual no Início e em Minha semana, com leituras que contam na sequência; `PublishVacationLessons` publica cada uma às 8h do dia dela. Na igreja do dono do site, o Início mostra também as últimas reflexões.
- **Página de cada domingo** (`/domingos/{id}`): a lição do dia, a chamada (feita ou corrigida a qualquer momento depois do dia, inclusive em domingo sem lição) e "onde paramos". "Fazer chamada" (`/classes/{classe}/chamada`) abre o de hoje, criado com a lição atual se faltar.
- **Lição da semana** (`CurrentLessonQuery`): a lição atual e o próximo encontro dela (ou um encontro com título antes dele). Mostra "2º encontro" quando a lição rende, avisa domingos sem EBD no caminho; sem lição atual, a última estudada não volta para o destaque. Lição ainda em rascunho aparece como "em preparação".
- `lessons.scheduled_for` é mantido por `SyncLessonSchedule` (primeiro encontro ativo) só para a biblioteca e listagens.
- **Passagem** (2026-10-27): a migração `2026_10_29_000200_backfill_current_lesson` preencheu a lição atual a partir da agenda antiga, e o comando `ebd:licao-atual` (simulação por padrão, `--force` com cópia em `storage/app/private/backups/`) apagou os domingos futuros vazios.

### Ciclo de vida da lição

```
draft ──publicar──▶ published
  ▲                    │
  └────despublicar─────┘
```

"Concluída" não é status: é `studied_at`, marcado quando a classe conclui a lição. Publicar não exige data. A primeira publicação dispara `LessonPublished`, que avisa a classe por notificação (`NotifyClassroomOfLessonPublished`).

A migração `2026_09_23_001000_backfill_meetings_and_simplify_lesson_status` converteu os dados antigos: cada lição com data virou um encontro (realizado se estava concluída ou já passou), `completed` virou `published` e as notas do professor viraram um bloco `teacher_note`.

## Acesso público x privado

O objetivo é: **link do WhatsApp → conteúdo**, sem tela de login no meio.

| Situação                            | Visitante               | Membro da classe | Professor da classe / admin |
| ----------------------------------- | ----------------------- | ---------------- | --------------------------- |
| Rascunho                            | 404                     | 404              | ✅                          |
| Publicada, **pública**              | ✅                      | ✅               | ✅                          |
| Publicada, **só membros**           | redireciona para login  | ✅               | ✅                          |
| Blocos e materiais do professor     | ❌ (nem são carregados) | ❌               | ✅                          |
| Leitura e anotação (dados pessoais) | —                       | só os próprios   | só os próprios              |
| Progresso e presença de um aluno    | ❌                      | só os próprios   | ✅ (nunca as anotações)     |

- A regra vive em `LessonPolicy::view()` e é espelhada no escopo `Lesson::visibleTo()` para listas (home, biblioteca).
- Conteúdo do professor é filtrado **na consulta** (`LessonController::present`) com `LessonPolicy::viewTeacherContent`; arquivos do professor dão 404 para os demais em `MaterialFileController`.
- Para usuário logado sem acesso respondemos 404, não 403, para não confirmar que um conteúdo restrito existe.

## Slugs e URLs

URL pública: `/licoes/{slug}`, curta e boa para WhatsApp.

- Slug **global** (único na tabela), gerado do título.
- Colisão: primeiro tenta `titulo-{classe}` (`a-santidade-de-deus-adultos`), depois sufixo numérico.
- Lições excluídas continuam reservando o slug, para um link antigo nunca apontar para outro conteúdo.
- O slug pode ser editado **só enquanto a lição é rascunho**. Depois de publicada, o link pode ter sido compartilhado e fica congelado.

_Trade-off:_ não usamos `/classes/{classe}/licoes/{slug}` para manter a URL curta. Se um dia for preciso renomear links publicados, o caminho é uma tabela de redirecionamentos (`lesson_slug_redirects`).

## Busca da biblioteca

PostgreSQL full-text, sem Elasticsearch:

- configuração `ebd_portuguese` = `portuguese` + `unaccent` ("licao" encontra "lição", "santidade" encontra "santidades");
- coluna `lessons.search_vector` **gerada** (`GENERATED ALWAYS … STORED`) com pesos: título e texto bíblico (A), resumo, versículo-chave e alvo (B), estudo principal (C) e blocos de aluno (D), com índice GIN;
- como coluna gerada não lê outras tabelas, o texto dos blocos de **aluno** é copiado para `lessons.blocks_text` por `SyncLessonSearchText`. Blocos do professor nunca entram: o trecho destacado os revelaria;
- o título da série também é pesquisado (join);
- a entrada do usuário é convertida em termos-prefixo (`sant:*`), apenas letras e números, sempre via binding: não há como injetar sintaxe de `tsquery`;
- o trecho destacado (`ts_headline`) é escapado no servidor e só então recebe `<mark>`.

_Limitações conhecidas:_ abreviações bíblicas ("Lc 5") não são expandidas; títulos de materiais não entram no índice.

## Conteúdo em Markdown

O professor escreve o estudo em Markdown. A conversão é no servidor (`App\Support\Markdown`) com HTML bruto removido e links inseguros bloqueados, então o front pode renderizar o HTML com segurança. Títulos `##`/`###` dividem o estudo em partes.

_Trade-off:_ um editor visual (rich text) seria mais amigável para alguns professores, mas traria sanitização de HTML, mais dependências e mais superfície de XSS. Markdown com dicas no formulário é suficiente para começar.

## Chamada e encerramento da aula

Ficam na gestão: **Fazer chamada** abre o encontro de hoje direto nos nomes (a lista inteira é reenviada a cada mudança, então Wi-Fi ruim não duplica nada). Quando a lição termina, o professor usa **Concluir e passar para a próxima** na Visão geral da classe; se ela continua, não há nada a fazer, porque o próximo encontro recebe a mesma lição. As anotações do encontro ficam na página do domingo, e o roteiro e as notas do professor aparecem na página da lição, na parte "Professor". Pelo MCP, `finish_meeting` ainda encerra a aula de uma vez. O antigo Modo Domingo saiu em 2026-10-27: a ideia é chegar ao domingo já tendo estudado, e não acompanhar a aula pelo celular.

## Semana de estudo do aluno

- **Semana de leitura**: o plano de uma lição vai da segunda-feira até o domingo do encontro (`ChurchCalendar::readingWeekday`, `Lesson::readingWeekdayToday`). Fora dessa semana não há "leitura de hoje": no domingo, a leitura de domingo da lição seguinte só vale no domingo dela. A mesma regra vale para a página da lição, o Início, "Leituras da semana" e os lembretes.
- **Semana de estudo** (`StudyWeekQuery`): semana de segunda a domingo da lição atual, com a leitura de cada dia; qualquer dia pode ser marcado como lido a qualquer momento (adiantar ou ler tudo no fim de semana), e o check-in guarda o dia do plano (`weekday`) e a data em que foi marcado (`read_on`, do servidor), curiosidades e conceitos liberados um por dia (`drip_weekday` ou distribuição automática), progresso e sequência de dias. Fica no **Início** (leitura de hoje marcável, faixa da semana, "Para hoje" e atalhos), que reaproveita a lição atual já calculada; **Leituras da semana** (`/minha-semana`) é só a lista dos dias. Login pelo link, cadastro completo e lembretes levam ao Início.
- **Selos** (`AwardBadges`), concedidos no momento da ação, sem scheduler: semana completa (leituras de segunda a sábado de uma lição), 7 e 30 dias seguidos, leitor fiel e presença em todos os domingos do trimestre. São pessoais: **não há ranking**.
- **Sequência** (`StudyStreak`): dias (`read_on`) em que marcou leitura ou teve presença no domingo; continua viva se o último dia foi ontem.

## Gestão da classe

A gestão é organizada em torno da classe (`/admin/classes/{classe}`): um cartão com a classe, a série atual, "Fazer chamada" e o menu (chamadas anteriores, relatório, dúvidas), e as abas **Visão geral · Lições · Alunos · Ajustes**. O Painel (`/admin`) mostra cada classe com a lição atual e os domingos pendentes; professores veem só as próprias classes. Quem dá aula na classe é definido pela administração, em Ajustes (seção Professores). A barra lateral tem a igreja, as classes, a biblioteca oficial e os dados da igreja. Para o dono do site, `/admin` leva direto aos Estudos (`/dono/biblioteca`) e o menu não mostra as classes; os endereços delas continuam valendo.

- **Visão geral** (`ClassroomOverviewQuery`, também usado pela ferramenta `get_classroom_overview` do MCP): a lição atual em destaque (desde quando, quantos já leram, apresentar, mensagem do grupo, concluir e passar), as próximas da série sem datas, chamadas pendentes, quem precisa de atenção (com WhatsApp), aniversariantes e a última chamada.
- **Lições** (`/licoes`): as séries em cartões recolhíveis, a atual aberta e as concluídas no fim; lições estudadas recolhidas; tornar série atual, concluir/reabrir, "Estudar esta agora".
- **Alunos** (`/alunos`): a lista com a situação (faltas seguidas, aniversário, nunca entrou, cadastro pendente, novo ou em dia), os últimos 8 domingos e se já leu a lição atual. "Adicionar aluno" avisa quando já existe nome parecido na classe (`FindSimilarStudents`, o mesmo do MCP).
- **Página do aluno** (`/alunos/{id}`): perfil à esquerda (contato e WhatsApp, idade e gênero, presença, lições lidas) e abas Resumo, Presença (domingo a domingo desde que entrou), Estudos (por lição), Anotações e Acesso. Inclui **anotações do professor** (`student_notes`: só professores da classe e a administração veem; quem escreveu ou a administração edita), acesso ao app (cadastro, link, aparelhos com lembrete), mover de classe e remover. O professor corrige nome, WhatsApp, nascimento e gênero de qualquer aluno (`UpdateStudentProfile`); o e-mail (login) só em conta sem senha ou pela administração.
- **Relatório** (`/relatorio`): fechado por série (revista). Padrão: a série da lição atual; senão a que está em andamento; senão a última; sem série, os últimos 3 meses. Mostra a chamada aluno × domingo (em branco antes de o aluno entrar), totais por domingo e visitantes, frequência por gênero e estudo em casa por lição; imprime em A4 deitado.
- **Vocabulário:** Lição atual; Estudada; Série atual / concluída; Domingo (Planejado, Realizado, Sem EBD); Chamada (o ato e a lista); Presentes (contagem); Frequência (taxa); Estudo em casa; Onde paramos (a anotação do domingo); Alunos (nunca "Membros").

### Uma regra para cada número

Tudo sai do **livro de chamada** (`AttendanceBookQuery` → `AttendanceBook`) e de `HomeStudyQuery`, calculado na leitura, sem tabelas de agregação: o volume de uma classe de EBD é pequeno.

- **Início do aluno na classe** (`Enrollment::sinceMap`): o menor entre o dia seguinte à entrada (no fuso da igreja) e a primeira presença na classe. Quem é cadastrado durante a aula de domingo só conta naquele domingo se estiver na chamada; uma chamada corrigida depois antecipa o início.
- **Frequência do aluno:** presenças ÷ domingos com chamada desde o início. **Frequência da classe:** Σ presentes ÷ Σ esperados. Visitantes ficam fora da taxa. Domingos sem chamada ou sem EBD não entram.
- **Faltas seguidas:** domingos com chamada mais recentes sem presença, só a partir do início do aluno.
- **Estudo em casa (lição):** alunos que contavam no domingo da lição e marcaram alguma leitura ÷ esses alunos; média de dias = dias marcados ÷ leitores.
- **Precisa de atenção** (`StudentsNeedingAttention`): `EBD_RISK_MISSED_MEETINGS` faltas seguidas ou `EBD_RISK_INACTIVE_DAYS` dias sem leitura nas lições da classe. Quem entrou há menos de 14 dias fica de fora, e quem já leu o plano inteiro da lição atual não conta como "sem leitura" (uma lição de dois domingos tem uma semana só de leituras).
- **Pendência:** domingo passado que continua "Planejado".
- **Período** (`Period`): a série da lição da semana (datas da série ou, sem elas, do primeiro ao último domingo das lições dela); sem série, os últimos 3 meses.

Só os alunos atuais entram nos números. Quem sai da classe continua na chamada dos domingos em que esteve (a chamada só sincroniza a lista dos alunos atuais), mas some das contas; ver "Débitos".

## Autenticação e autorização

- **Fortify** (headless, oficial) via starter kit React: login, logout, cadastro opcional, "esqueci minha senha" e confirmação de senha. 2FA, passkeys e verificação de e-mail foram removidos para reduzir atrito.
- **Link pessoal do aluno** (`/entrar#token`): o professor cadastra o aluno só com nome (e WhatsApp) e envia o link. Decisões:
    - o token (48 caracteres aleatórios) vai no **fragmento** da URL: não chega ao servidor no GET, não aparece em logs e o preview do WhatsApp não consegue entrar. A página lê o fragmento, apaga-o da barra de endereços e envia por POST (com CSRF);
    - o banco guarda só o `sha256`; o link em claro aparece uma vez, no flash da resposta;
    - login com "lembrar de mim" longo (`EBD_ACCESS_LINK_REMEMBER_DAYS`) e `session()->regenerate()`. Conta sem senha devolve `''` em `getAuthPassword()`: o Laravel recusa o cookie "lembrar de mim" quando a senha não é string, e o aluno perdia o acesso quando a sessão (2h) expirava;
    - gerar outro link revoga o anterior; "Bloquear acesso" revoga, troca o `remember_token` e apaga as sessões (`SESSION_DRIVER=database`), e só vale para alunos que não são professores nem admin; remover o aluno da classe revoga o link dela;
    - links **nunca** autenticam professores ou administradores; promover a professor revoga os links;
    - rate limit por IP (10/min e 50/dia) e mensagem de erro genérica.
- **Completar cadastro** (`/completar-cadastro`, middleware `EnsureProfileIsComplete`): aluno de classe ativa (que não é professor nem admin) sem senha, e-mail, WhatsApp, nascimento ou gênero é levado a esta tela antes de usar o app; depois volta para a página que pediu. Ficam liberados só sair, o próprio link e as inscrições de push. Ao criar a senha o link é revogado e o login é refeito com "lembrar de mim" (o cookie guarda um resumo da senha). `EBD_ONBOARDING_REQUIRED=false` desliga a exigência em emergência.
- **Recuperar a senha:** em produção "Esqueci minha senha" manda um link por e-mail pelo Resend (`EBD_PASSWORD_RESET_BY_EMAIL=true`, `MAIL_MAILER=resend`); com a flag desligada, a tela orienta a pedir um link novo ao professor. O professor da classe gera link para qualquer aluno, inclusive quem já tem senha; entrar por ele **apaga a senha antiga** e leva a criar outra em "Completar cadastro". Quem gerou fica em `access_links.created_by`, e a pessoa percebe porque precisa criar senha nova.
- **Perfil** (`/conta`): foto, "Meus dados", senha, avisos no celular (só para o dono e quem tem classe ativa) e aparência. "Meus dados" pede nome e e-mail; WhatsApp, nascimento e gênero só aparecem para aluno ou para quem tem classe ativa. A tela de senha abre sem pedir confirmação: trocar a senha já exige a senha atual. E-mails são guardados em minúsculas (é assim que o login e o "adicionar por e-mail" procuram).
- Rate limit: login (Fortify, 5/min), link pessoal, estudo do aluno (60/min), arquivos (60/min) e biblioteca (90/min).

## Agentes de IA (MCP)

Servidor MCP com o pacote oficial `laravel/mcp` (`app/Mcp`, rota em `routes/ai.php`), autenticado por OAuth com o Passport.

- **Age como a pessoa.** O token é de um usuário; cada ferramenta (base `App\Mcp\Tools\EbdTool`) chama as mesmas Policies das telas (`Gate::forUser`) e só enxerga as classes de `manageableClassroomIds()`. Aluno não vê nenhuma ferramenta, e a rota exige `can:access-admin`.
- **Mesmas regras, mesmas Actions.** As regras de validação saíram dos Form Requests para traits em `app/Concerns` (`LessonValidationRules`, `MeetingValidationRules`, `StudentValidationRules`) e são usadas pelas telas, pelo `lesson:import` e pelo MCP. O trabalho é sempre das Actions (`ImportLessonDraft`, `SaveLessonBlock`, `RecordAttendance`...).
- **Nomes, não ids.** O agente conversa com a pessoa: classes são achadas por slug ou nome, alunos por nome sem acento. Quando o nome é ambíguo, o erro lista os candidatos com id para o agente perguntar.
- **Só rascunho.** Nenhuma ferramenta publica lição (há um teste que procura `ChangeLessonStatus` em `app/Mcp`), e numa lição publicada só a capa muda (`save_lesson_cover`). Materiais com arquivo continuam só no app. As reflexões, o blog do dono, são a exceção: `save_reflection` publica quando ele pede, e a capa vai por um link assinado de 30 minutos (`reflections.cover.upload`), porque base64 dentro da chamada é grande demais para o agente.
- **Chamada sem surpresa.** `record_attendance` exige `mode`: `add` soma aos presentes, `set` troca a lista (a Action sincroniza a lista inteira). A resposta traz presentes e ausentes para a pessoa conferir.
- **Link de acesso não passa pelo agente.** O link em claro só existe uma vez, na tela de Alunos; gerar outro revogaria o anterior sem ninguém ver o novo. Por isso o MCP cadastra o aluno sem link.
- **Auditoria.** `audit_logs` guarda quem, por qual aplicativo (cliente OAuth), a ferramenta, os argumentos (textos longos viram tamanho + hash), o antes e o depois, e as tentativas negadas. Serve para conferir e desfazer; o app não lê a tabela.
- **Tela de consentimento em Blade** (`resources/views/mcp/authorize.blade.php`). Como o Fortify devolve para `/oauth/authorize` numa navegação do Inertia, o middleware `RequireFullPageVisit` transforma essa volta em carregamento de página inteira.

## Frontend

- Starter kit oficial (Inertia + React + TS + Tailwind + primitivos shadcn/Radix). Não há painel administrativo pronto (Filament/Nova): ele imporia visual de "sistema administrativo", e a gestão aqui é pequena e precisa ser boa no celular.
- Tipografia: Literata (leitura) + Inter (interface), **auto-hospedadas** via `@fontsource` (sem CDN, bom para privacidade e PWA).
- Duas cascas: o **app** (`AppLayout`) e a **gestão** (`AdminLayout`, páginas `admin/*` e `owner/*`), cada uma com o próprio topo e menu inferior. No app, visitante e quem não tem classe ativa veem Início, Estudos e Reflexões; quem tem classe ativa vê Início, Biblioteca e, se for membro dela, Minha semana. As páginas públicas (`site/*`) usam `SiteLayout`, que é o `AppLayout` com rodapé. Na gestão, o dono do site vê só Estudos e Reflexões. Professores e administradores entram na gestão pelo botão "Gestão" do topo e voltam por "Voltar ao app"; a semana de estudo vale para qualquer membro de classe, professor ou aluno (`auth.user.is_member`).
- Mobile-first: navegação inferior no celular, alvos de toque de 44px, `<select>` nativo, seções âncora, compartilhamento pelo menu nativo (Web Share API).
- Dark mode aproveitando o mecanismo do starter kit.
- Wayfinder gera funções tipadas para as rotas do Laravel: renomear uma rota quebra o `tsc`, não a produção.

## PWA

`public/manifest.webmanifest`, ícones (incluindo maskable) e `public/sw.js`, registrado só no build de produção.

O ícone (um D que vira peixe, com a cauda e a guelra na cor terra) é vetorial: `public/icons/didache-icon.svg` é a arte principal, `public/brand/icone-maskable.svg` é a de fundo inteiro (o sistema recorta) e `public/favicon.svg` é a versão sem guelra, para tamanhos pequenos. `docs/brand/gerar-assets.mjs` refaz os PNGs, o `favicon.ico`, a prévia de link e o símbolo do e-mail, e copia tudo para os nomes antigos (`icon-192.png`, `apple-touch-icon.png`…). `didache-badge-96.png` é a silhueta branca que o Android mostra na barra de status das notificações. O nome no topo do site é desenhado em curvas (`BrandName`, em `app-logo.tsx`), para o acento ter cor própria. Ao trocar os ícones, suba a `VERSION` do `sw.js` e mude o `?v=` dos endereços (`grep -rn "v=peixe"`): o service worker e os celulares guardam a imagem pelo endereço.

Tela de abertura (`resources/views/partials/splash.blade.php` + `resources/js/lib/splash.ts`): cobre a página enquanto o JavaScript carrega, com um versículo curto sorteado de `App\Support\SplashVerse` (só as referências ficam no código; o texto vem da Bíblia importada, e sem ela aparece uma mensagem). No app instalado, a primeira abertura do dia fica ~2s para dar tempo de ler (tocar dispensa); nas seguintes, e sempre no navegador, só aparece se o carregamento passar de 400ms.

O service worker faz cache apenas de assets versionados (`/build/*`) e ícones. Páginas HTML **não** são guardadas: sempre vêm da rede e, sem conexão, aparece `offline.html`. Isso evita mostrar conteúdo desatualizado ou dados de uma sessão logada. Leitura offline de lições fica para uma etapa futura.

## Docker

Uma imagem de desenvolvimento (PHP 8.5 CLI + Composer + Node) usada por `app`, `vite` e `worker`. O Node fica na mesma imagem porque o plugin do Wayfinder executa `php artisan` durante o Vite.

A aplicação roda com `php artisan serve` (com `PHP_CLI_SERVER_WORKERS`). Serve só para desenvolvimento: produção usa FrankenPHP, com o `Dockerfile` da raiz (veja [Deploy no Railway](../README.md#deploy-no-railway)).

## Débitos e próximos passos conhecidos

- Não há Content-Security-Policy (exige ajuste para o Vite em dev e embeds do YouTube).
- Upload de áudio grande passa pela aplicação; em produção com S3/R2 o ideal é upload direto com URL pré-assinada.
- `Content-Range` não é suportado no stream local (áudio longo não permite "pular" no disco local; no S3 funciona).
- Busca não indexa títulos de materiais.
- A "mensagem da semana" (Resumo da classe) é copiada e colada no grupo do WhatsApp: não há envio automático para grupos.
- Não há importação automática dos PDFs do NotebookLM para blocos: o conteúdo é colado em Markdown (os PDFs podem ser anexados como material, marcando "só professor" quando for o caso).
- Aluno removido da classe mantém seus registros, mas sai das listas e dos denominadores.
- Colisões de data na migração antiga (duas lições da mesma classe no mesmo dia) ficaram só com uma no encontro; a outra aparece sem data e é ajustada em Domingos.

## Notificações push

Web Push do PWA, sem serviço de terceiros: o servidor assina cada envio com as chaves VAPID e fala direto com o serviço de push do navegador (Google, Apple, Mozilla). Biblioteca `minishlink/web-push`.

- **Regra sempre por classe.** Quem decide os destinatários são as Actions em `app/Actions/Notifications`: `SendReadingReminders` (9h e 20h), `SendLessonReminder` (sábado, se há encontro amanhã) e `NotifyLessonPublished` (listener de `LessonPublished`). Todas partem de `Classroom::active()` e dos membros com aparelho inscrito.
- **Mesma lógica das telas.** A "leitura de hoje" do lembrete é a do Início (`CurrentLessonQuery` + plano de leitura; sem plano, reler o texto base de segunda a sábado). Rascunhos nunca geram lembrete, mesmo que o primeiro destinatário seja professor.
- **Envio** por trás da interface `PushSender`: `WebPushSender` em produção, `NullPushSender` sem chaves e `FakePushSender` nos testes. Um `flush` por classe manda as requisições em paralelo; 404/410 apaga a inscrição.
- **Agendamento** em `routes/console.php`, no fuso da igreja, com `onOneServer` e `withoutOverlapping`. Em produção roda no serviço `scheduler` (`schedule:work`); o `app` não agenda nada.
- **Falha nunca bloqueia.** O listener da publicação captura qualquer exceção e só reporta: publicar a lição não depende do push.
