# EBD — Escola Bíblica Dominical

O lugar permanente e organizado dos estudos da EBD. O WhatsApp continua sendo o canal de aviso; o conteúdo (lições, PDFs, leituras, vídeos, referências) fica aqui, fácil de achar hoje e daqui a alguns anos.

O fluxo do produto:

**Domingos da classe → preparação durante a semana → aula no domingo → resumo da classe → biblioteca**

- **Início**: responde "o que eu preciso estudar para o próximo domingo?" (a lição atual da classe e o próximo encontro dela, "2º encontro" quando a lição rende mais de um domingo, aviso de domingo sem EBD, leitura do dia e materiais).
- **Lição** (`/licoes/{slug}`): no formato da revista (número, versículo-chave, alvo, estudo em I/II/III) e além dela: contexto, teologia, curiosidades, conceitos e anotações pessoais. Lições públicas abrem **sem login**.
- **Semana de estudo** no Início, para quem é da classe: a lição atual em destaque ("Lição N de M" da série, a data só como previsão), a leitura de hoje (ler e marcar ali mesmo), a curiosidade do dia ("Para hoje") e "Nesta série" (as estudadas, a atual e as próximas). **Minha semana** (`/minha-semana`) é a lista dos dias, para adiantar ou pôr em dia. O aluno entra por um **link pessoal** enviado no WhatsApp, sem senha. Não há modo de acompanhar a aula pelo celular: a ideia é chegar ao domingo já tendo estudado.
- **Biblioteca** (`/biblioteca`): sem busca, as lições ficam por série (as séries atuais abertas primeiro, as concluídas no fim); a busca é por título, conteúdo, série e texto bíblico, com filtro por classe. **Meu progresso** mostra a sequência, os selos em grade e cada série com a presença e as leituras de cada lição.
- **Gestão** (`/admin`): área à parte (backoffice), com cabeçalho e menu próprios (a igreja, as classes, a biblioteca oficial e os dados da igreja), aberta pelo botão "Gestão" do topo; "Voltar ao app" leva de volta ao estudo. A gestão gira em torno da **lição atual** de cada classe: ela fica quantos domingos precisar e só muda quando o professor conclui ("Concluir e passar para a próxima" na Visão geral, ou `finish_meeting` pelo MCP); a próxima vem da ordem da série (`number`). Só o próximo encontro existe adiantado, com a lição atual. Cada classe tem um cartão com "Fazer chamada" e as abas Visão geral (a lição atual, as próximas da série, quem precisa de atenção, chamadas pendentes e a última chamada), Lições (as séries em cartões recolhíveis: a atual aberta, as concluídas no fim; tornar série atual, concluir, "Estudar esta agora"), Alunos (lista com situação, últimos domingos e leitura da lição atual; a página de cada aluno com perfil e abas de presença, estudos, anotações e acesso) e Ajustes; Relatório (por série, com a chamada aluno × domingo) e Dúvidas ficam no menu do cartão.

> Decisões de arquitetura, modelagem e trade-offs estão em [`docs/arquitetura.md`](docs/arquitetura.md).

---

## Stack

| Camada                 | Tecnologia                                                                 |
| ---------------------- | -------------------------------------------------------------------------- |
| Backend                | Laravel 13 · PHP 8.5 (Docker/CI; funciona a partir do 8.3)                 |
| Frontend               | Inertia 3 · React 19 · TypeScript · Tailwind CSS 4 · Vite 8 (via Vite+)    |
| Banco                  | PostgreSQL 18 (busca full-text com `unaccent`)                             |
| Cache e filas          | Redis 8                                                                    |
| Autenticação           | Laravel Fortify (starter kit oficial React)                                |
| Rotas tipadas no front | Laravel Wayfinder                                                          |
| E-mail em dev          | Mailpit                                                                    |
| Qualidade              | PHPUnit 12 · Pint · Larastan (nível 7) · Oxlint/Oxfmt (`vp check`) · `tsc` |

---

## 1. Requisitos

- Docker com Docker Compose v2
- `make` (opcional, só atalhos; os comandos equivalentes estão no `Makefile`)
- Git

Não precisa de PHP, Composer, Node ou PostgreSQL instalados na máquina.

## 2. Configurar o `.env`

```bash
cp .env.example .env
```

O `.env.example` já vem pronto para o Docker. Os pontos que você talvez queira mudar:

| Variável                                                              | Para quê                                                                                               |
| --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| `EBD_CHURCH_NAME`                                                     | Nome da igreja exibido na interface                                                                    |
| `EBD_TIMEZONE`                                                        | Fuso usado para "hoje", próxima aula e leitura do dia (padrão `America/Sao_Paulo`)                     |
| `EBD_REGISTRATION_ENABLED`                                            | Liga/desliga o auto-cadastro                                                                           |
| `EBD_MATERIALS_DISK`                                                  | Disco dos arquivos enviados (`local` em dev; `s3` para S3/R2)                                          |
| `EBD_ACCESS_LINK_REMEMBER_DAYS`                                       | Dias que o aparelho do aluno fica conectado após usar o link pessoal (padrão 400)                      |
| `EBD_ACCESS_LINK_TTL_DAYS`                                            | Validade do link pessoal em dias (vazio = até ser trocado ou bloqueado)                                |
| `EBD_ONBOARDING_REQUIRED`                                             | Aluno completa o cadastro (e-mail, senha, WhatsApp, nascimento, gênero) antes de usar o app            |
| `EBD_PASSWORD_RESET_BY_EMAIL`                                         | "Esqueci minha senha" por e-mail; `false` orienta a pedir um link novo ao professor                    |
| `EBD_RISK_MISSED_MEETINGS`, `EBD_RISK_INACTIVE_DAYS`                  | Limites de "alunos que precisam de atenção" (padrão 2 faltas seguidas / 10 dias sem leitura)           |
| `APP_PORT`, `VITE_PORT`, `FORWARD_DB_PORT`, `FORWARD_MAILPIT_UI_PORT` | Portas publicadas no host                                                                              |
| `DOCKER_UID`, `DOCKER_GID`                                            | Seu usuário no Linux (`id -u`/`id -g`), para os arquivos criados pelo container ficarem com o seu dono |

`DB_HOST`, `REDIS_HOST` e `MAIL_HOST` ficam como `127.0.0.1` no `.env` (útil para rodar comandos fora do Docker); dentro dos containers o `compose.yaml` sobrescreve com os nomes dos serviços.

## 3. Subir tudo pela primeira vez

```bash
make setup
```

O `make setup` cria o `.env` (se não existir), constrói a imagem, instala dependências PHP e Node, gera a `APP_KEY` e as chaves do OAuth (`storage/oauth-*.key`, fora do Git), sobe os containers, recria o banco e popula os dados de desenvolvimento.

Depois acesse:

- Aplicação: <http://localhost:8000>
- E-mails capturados (Mailpit): <http://localhost:8025>

Sem `make`, o equivalente é:

```bash
cp .env.example .env
docker compose build
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps app npm install
docker compose run --rm --no-deps app php artisan key:generate
docker compose run --rm --no-deps app php artisan passport:keys
docker compose up -d
docker compose exec app php artisan migrate:fresh --seed
```

### Serviços do `compose.yaml`

| Serviço    | O que faz                                                                        |
| ---------- | -------------------------------------------------------------------------------- |
| `app`      | `php artisan serve` na porta 8000 (healthcheck em `/up`)                         |
| `vite`     | servidor do Vite com hot reload (porta 5173)                                     |
| `worker`   | `queue:listen` processando a fila (Redis)                                        |
| `postgres` | PostgreSQL 18 com volume persistente `pgdata`; cria também o banco `ebd_testing` |
| `redis`    | cache e filas                                                                    |
| `mailpit`  | caixa de e-mail falsa para desenvolvimento                                       |

## 4. Instalar dependências

```bash
make install          # composer install + npm install dentro do container
```

## 5. Migrations

```bash
make migrate          # php artisan migrate
```

## 6. Dados de desenvolvimento

```bash
make seed             # só popula
make fresh            # apaga tudo, roda as migrations e popula
```

O seed cria as classes **Jovens** e **Adultos**, a série **Jornada dos Milagres de Jesus** com a lição **A Santidade de Deus** (Lucas 5:1–11) no próximo domingo, a **Lição 11 — É Necessário** (Jo 9) completa no formato da revista (blocos e curiosidades liberadas por dia), aulas anteriores com chamada, uma série do ano passado, uma lição restrita a membros e um rascunho. As datas são calculadas a partir de hoje, então a home sempre tem uma "próxima aula".

**Usuários de desenvolvimento (apenas ambiente local, senha `password` para todos):**

| E-mail                | Perfil                                                              |
| --------------------- | ------------------------------------------------------------------- |
| `admin@ebd.test`      | Administrador (todas as classes, cadastro de classes e professores) |
| `professor@ebd.test`  | Professor da classe Jovens                                          |
| `professora@ebd.test` | Professora da classe Adultos                                        |
| `aluno@ebd.test`      | Aluno da classe Jovens (aniversário hoje, para o Resumo)            |
| `aluna@ebd.test`      | Aluna da classe Adultos                                             |

Os alunos já têm cadastro completo (WhatsApp, nascimento e gênero). A **Aluna do link** (Jovens) não tem e-mail nem senha: gere o link dela em Alunos para testar a entrada pelo link e a tela "Completar cadastro".

> ⚠️ Essas credenciais existem só para desenvolvimento. O `DatabaseSeeder` se recusa a rodar com `APP_ENV=production`.

## 7. Frontend

O serviço `vite` já sobe junto (`make up`) com hot reload. Para gerar o build de produção:

```bash
make build-assets     # npm run build
```

As rotas do Laravel viram funções TypeScript tipadas (Wayfinder) em `resources/js/routes` e `resources/js/actions`. Esses arquivos são gerados pelo plugin do Vite e ficam fora do git.

## 8. Testes e qualidade

```bash
make test             # php artisan test (usa o banco ebd_testing do PostgreSQL)
make lint             # Pint --test + vp check (oxlint + oxfmt)
make analyse          # Larastan + tsc
make format           # corrige formatação PHP e front
make check            # tudo o que o CI roda
```

Os testes rodam em **PostgreSQL** de propósito: a busca da biblioteca usa recursos específicos dele.

## 9. Filas

A fila usa Redis e o serviço `worker` já processa os jobs (hoje: e-mail de redefinição de senha).

```bash
make queue                                   # logs do worker
docker compose restart worker                # após mudar código de jobs
docker compose exec app php artisan queue:failed
```

## 10. Derrubar e resetar

```bash
make down             # para os containers (o banco continua no volume)
make reset            # APAGA os volumes (inclusive o banco) e roda o setup de novo
```

---

## Rodar sem Docker (opcional)

Com PHP 8.3+ (extensões `pdo_pgsql`, `intl`, `redis`), Composer, Node 22+, PostgreSQL e Redis locais:

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
# crie os bancos ebd e ebd_testing e ajuste DB_* no .env
php artisan migrate:fresh --seed
composer dev          # servidor + vite + fila + logs
```

---

## Estrutura de pastas

```
app/
  Actions/          regras de negócio (criar lição, publicar, enviar material, slug, reordenar...)
  Enums/            LessonStatus, LessonVisibility, MaterialType, ClassroomRole, Weekday
  Events/           LessonPublished (gancho para notificações futuras)
  Http/
    Controllers/    finos: validam (Form Request), autorizam (Policy), chamam Actions/Queries
    Controllers/Admin/
    Middleware/     props compartilhadas do Inertia, cabeçalhos de segurança
    Requests/       validação
    Resources/      representação JSON usada pelo Inertia (e por uma futura API)
  Models/           Eloquent (+ Concerns/HasPosition para itens ordenáveis)
  Notifications/
  Policies/         quem pode ver/editar o quê
  Queries/          consultas de leitura (próxima aula, biblioteca)
  Support/          ChurchCalendar (fuso da igreja), Markdown seguro
config/ebd.php      configurações do produto
database/           migrations, factories, seeders
docker/             Dockerfile e init do PostgreSQL
resources/js/
  components/       lesson/, admin/, ui/ (primitivos shadcn)
  layouts/          app (navegação), admin, auth, settings
  pages/            uma página Inertia por tela
  types/            tipos espelhando os Resources
tests/Feature, tests/Unit
```

## Como adicionar uma funcionalidade

1. **Modelo/migration** se houver dado novo (`php artisan make:migration`), com FKs, índices e constraints.
2. **Regra de negócio** em uma Action (`app/Actions/...`) — nada de regra dentro de controller ou página React.
3. **Autorização** na Policy do modelo.
4. **Validação** em um Form Request.
5. **Controller** fino chamando a Action e devolvendo `Inertia::render('pasta/pagina', [...])` com Resources.
6. **Página** em `resources/js/pages/...`, usando as rotas geradas pelo Wayfinder (`@/routes/...`).
7. **Teste** de feature cobrindo a regra e a permissão.

## Texto bíblico

As referências (texto base da lição e leituras da semana) aparecem com o texto completo quando o trecho é reconhecido e o texto bíblico está no banco (`bible_verses`). Sem importação, ou com uma referência que o app não entende, a tela mostra só a referência, como antes.

O texto **não fica no repositório**: a Nova Almeida Atualizada é da Sociedade Bíblica do Brasil. O JSON (`pt_naa.json`, formato com 66 livros → capítulos → versículos, já ignorado pelo Git) fica só no computador de quem importa:

```bash
php artisan bible:import pt_naa.json
```

O comando mostra o banco de destino e pede confirmação; `--force` pula a pergunta, `--fresh` apaga o que existia antes. É idempotente (reimportar atualiza sem duplicar). O `db:seed` de desenvolvimento importa sozinho se o arquivo estiver na raiz do projeto.

Formatos aceitos nas referências: `Lucas 5:12-16`, `Lc 5.12-16`, `Sl 23`, `Gn 1.1-2.3`, `Mt 5.3-12; 6.9-13`, `Jo 3.16,18`, `1 Coríntios 13`, `Rm 8.28-30; Jo 14.1-6`. Ao digitar uma leitura no admin, uma prévia confirma como a referência foi entendida. A versão e o crédito exibidos vêm de `EBD_BIBLE_VERSION` e `EBD_BIBLE_CREDIT` (`config/ebd.php`).

## Notificações push

Lembretes no celular pelo PWA (Web Push), sempre **por classe**:

| Quando                | Quem recebe                               | Conteúdo                                                       |
| --------------------- | ----------------------------------------- | -------------------------------------------------------------- |
| Todo dia às 9h        | membros com aparelho inscrito             | leitura de hoje da lição da semana (ou "releia o texto base")  |
| Todo dia às 20h       | idem                                      | "Ainda dá tempo" ou, para quem já leu, lembrete para relembrar |
| Sábado às 8h          | membros da classe com encontro no domingo | "Amanhã tem EBD!" com a lição                                  |
| Ao publicar uma lição | todos os membros da classe                | "Nova lição: …"                                                |

Horários no fuso da igreja (`EBD_TIMEZONE`), definidos em `routes/console.php`. Os comandos `ebd:remind-readings {morning|evening}` e `ebd:remind-lesson` podem ser rodados à mão para testar.

- A pessoa ativa em **Perfil → Notificações** ou no convite que aparece no Início. Vale por aparelho; no iPhone só funciona com o app instalado na tela inicial. O botão **Testar** manda uma notificação só para os aparelhos da própria pessoa.
- Chaves VAPID: `php artisan ebd:vapid-keys` gera o par; `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` e `VAPID_SUBJECT` vão no `.env` (ou no Railway). Sem chaves, as inscrições são aceitas mas nada é enviado. Trocar as chaves invalida as inscrições existentes.
- Inscrições expiradas (o serviço de push responde 404/410) são apagadas no envio seguinte.
- A assinatura VAPID usa BCMath (`ext-bcmath` no `composer.json` e no `Dockerfile`). Sem ela a biblioteca só avisa no log e usa a implementação lenta.
- O service worker (`public/sw.js`) mostra a notificação e, ao tocar, abre a página indicada. Ao mudar o `sw.js`, aumente a `VERSION`.

## Agentes de IA (MCP)

O app tem um servidor [MCP](https://modelcontextprotocol.io) em `/mcp` para que agentes de IA (Claude no navegador, no celular ou no Claude Code) cuidem do site **em nome da pessoa logada**, com as mesmas permissões das telas de gestão. Só conecta quem acessa a gestão (dono do site, administrador, coordenador ou professor), e as ferramentas de reflexões só aparecem para o dono. O que o agente lê ao conectar está em `$instructions`, em `app/Mcp/Servers/EbdServer.php`: estudos e reflexões primeiro, classes só quando a pessoa pede.

**Conectar no Claude:** _Configurações → Conectores → Adicionar conector personalizado_, com a URL `https://usedidache.com.br/mcp`. O Claude abre o login da Didaché e a tela "Conectar Claude"; depois de permitir, o conector fica disponível no navegador e no app do celular. No Claude Code: `claude mcp add --transport http ebd https://usedidache.com.br/mcp`.

| Grupo                 | Ferramentas                                                                                                                         |
| --------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| Reflexões (só o dono) | `list_reflections`, `save_reflection`                                                                                               |
| Consultas             | `list_classrooms`, `get_classroom_overview`, `list_lessons`, `get_lesson`, `list_meetings`, `list_students`, `get_student_progress` |
| Estudos (lições)      | `save_lesson_draft`, `save_lesson_block`, `save_lesson_reading`, `save_lesson_material`, `save_lesson_cover`, `remove_lesson_item`  |
| Lição atual           | `set_current_lesson`, `advance_lesson`                                                                                              |
| Encontros e chamada   | `save_meeting`, `record_attendance`, `finish_meeting`, `cancel_meeting`                                                             |
| Alunos                | `add_managed_student`, `update_student`, `move_student`                                                                             |

- **Onde ficam os estudos do site:** na Biblioteca oficial, que aparece em `list_classrooms` junto com as classes. Uma classe pode ter cópia da mesma série.
- **Reflexões podem ser publicadas pelo agente**, quando a pessoa pede. A capa vai por um link de envio que vale 30 minutos, devolvido por `save_reflection`.
- **Fica de fora de propósito:** publicar lição (numa classe, avisa os alunos), editar lição publicada (só a capa muda), apagar reflexão, lição, série, encontro ou membro, gerar ou revogar link de acesso, criar classe e definir professores. Isso continua só no site.
- **Histórico:** toda alteração feita por um agente fica em `audit_logs` (quem, qual aplicativo, ferramenta, argumentos, antes e depois). Registros com mais de um ano são apagados pelo `model:prune` agendado.
- **Tokens:** valem 1 dia e são renovados sozinhos pelo aplicativo (refresh de 30 dias). Tokens vencidos são limpos pelo `passport:purge` agendado.
- **Desenvolvimento:** `php artisan mcp:inspector mcp` abre o MCP Inspector contra o servidor local. Os testes ficam em `tests/Feature/Mcp`.

## Estratégia de storage

Uploads usam a abstração de filesystem do Laravel com o disco definido em `EBD_MATERIALS_DISK`. Os arquivos ficam **fora da pasta pública**, com nome aleatório, e são entregues por `/materiais/{id}/arquivo` só depois de checar a permissão da lição. Em disco local o Laravel faz o stream; em disco `s3` (AWS S3, Cloudflare R2, MinIO) a aplicação redireciona para uma URL temporária assinada.

Para usar S3/R2:

```bash
composer require league/flysystem-aws-s3-v3 "^3.0"
```

e no `.env`: `EBD_MATERIALS_DISK=s3`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION` (`auto` no R2), `AWS_BUCKET`, `AWS_ENDPOINT` (no R2: `https://<account>.r2.cloudflarestorage.com`).

Limites de upload: PDF/arquivos 30 MB, áudio 60 MB (`EBD_MAX_UPLOAD_KB`, `EBD_MAX_AUDIO_KB`). Em produção, `upload_max_filesize`/`post_max_size` do PHP e o limite do proxy (nginx `client_max_body_size`) precisam acompanhar.

## Deploy no Railway

Produção: **https://usedidache.com.br** (healthcheck em `/up`).

Produção roda no [Railway](https://railway.com), no projeto **EBD** (região `us-east4`), com a imagem montada pelo `Dockerfile` da raiz (`railway.json` fixa esse builder para o `app` e o `scheduler`). Até 2026-10-05 o build era o automático do **Railpack**; ele quebrou ao baixar o plugin do PHP pelo mise, e o `Dockerfile` reproduz o que ele fazia. O `compose.yaml` e o `docker/php/Dockerfile` continuam sendo **só para desenvolvimento local**.

### Arquitetura

```
GitHub (main) ──push──▶ Railway build (Dockerfile) ─▶ serviço "app" (FrankenPHP)
                                                        │   └─ volume: /app/storage/app (uploads)
                                                        ▼
                                                  serviço "Postgres" (PostgreSQL 18 + volume)
```

| Serviço    | O que é                                                                                                                                                        |
| ---------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `app`      | Laravel servido pelo **FrankenPHP** (Caddy + PHP 8.4), escutando na porta `$PORT` do Railway. Domínio público `*.up.railway.app` com HTTPS do próprio Railway. |
| `Postgres` | PostgreSQL gerenciado do Railway, com volume próprio. Acessado pela rede privada.                                                                              |

Não há Redis nem worker: cache e sessões ficam no PostgreSQL e a fila é `sync` (os pushes de uma classe saem em paralelo, em poucos segundos). Existe um serviço **`scheduler`** com o mesmo repositório e o start command `php artisan schedule:work`, que dispara os lembretes push (ver [Notificações push](#notificações-push)). Ele usa as mesmas variáveis do `app` por referência (`${{app.APP_KEY}}`, `${{Postgres.DATABASE_URL}}`…), sem domínio público nem healthcheck. Se um dia houver jobs pesados, crie um serviço `worker` com o start command `php artisan queue:work --tries=3 --backoff=10 --timeout=90` e troque para `QUEUE_CONNECTION=database`.

### Como a imagem é montada e iniciada

- Usa a imagem `dunglas/frankenphp` com PHP 8.4. O `Caddyfile`, o `php.ini` e o `start-container.sh` em `docker/frankenphp/` são os do Railpack v0.40.1.
- Instala as extensões declaradas como `ext-*` no `composer.json` (`bcmath`, `intl`, `pdo_pgsql`) mais as exigidas pelo Laravel. Extensão nova no `composer.json` precisa entrar também no `Dockerfile`.
- Roda `composer install`, `npm ci` e `npm run build` na mesma imagem (o Wayfinder precisa do PHP durante o build do Vite).
- No start, roda `storage:link`, `optimize:clear` e `optimize`. Os caches são refeitos **em runtime**, com as variáveis reais do ambiente, e só então sobe o FrankenPHP.

### Configuração do serviço `app`

| Configuração       | Valor                                                                     |
| ------------------ | ------------------------------------------------------------------------- |
| Source             | GitHub `simonscabello/ebd`, branch `main` (deploy automático a cada push) |
| Builder            | Dockerfile (`railway.json`)                                               |
| Pre-deploy command | `php artisan ebd:predeploy` (migrations + `ebd:promote-admins`)           |
| Healthcheck        | `/up`, timeout de 300 s                                                   |
| Volume             | montado em `/app/storage/app`                                             |
| Réplicas           | 1 (o volume exige uma única instância)                                    |

### Variáveis de ambiente (serviço `app`)

| Variável                                                        | Valor                                        | Observação                                                                                         |
| --------------------------------------------------------------- | -------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| `APP_NAME`                                                      | `EBD`                                        |                                                                                                    |
| `APP_ENV`                                                       | `production`                                 |                                                                                                    |
| `APP_DEBUG`                                                     | `false`                                      | nunca `true` em produção                                                                           |
| `APP_KEY`                                                       | gerada com `php artisan key:generate --show` | secreta; só no Railway                                                                             |
| `APP_URL`                                                       | `https://${{RAILWAY_PUBLIC_DOMAIN}}`         | referência ao domínio do próprio serviço                                                           |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE`                            | `pt_BR` / `en`                               |                                                                                                    |
| `LOG_CHANNEL` / `LOG_LEVEL`                                     | `stderr` / `info`                            | logs vão para o painel do Railway                                                                  |
| `DB_CONNECTION`                                                 | `pgsql`                                      | também faz o Railpack instalar `pdo_pgsql`                                                         |
| `DB_URL`                                                        | `${{Postgres.DATABASE_URL}}`                 | referência; nenhuma credencial fica no Git                                                         |
| `SESSION_DRIVER` / `SESSION_SECURE_COOKIE` / `SESSION_LIFETIME` | `database` / `true` / `120`                  |                                                                                                    |
| `CACHE_STORE`                                                   | `database`                                   |                                                                                                    |
| `QUEUE_CONNECTION`                                              | `sync`                                       |                                                                                                    |
| `FILESYSTEM_DISK` / `EBD_MATERIALS_DISK`                        | `local` / `local`                            | arquivos no volume                                                                                 |
| `MAIL_MAILER` / `RESEND_API_KEY`                                | `resend` / chave `re_...`                    | envio pela API HTTP do Resend (o Railway bloqueia SMTP); chave secreta, só no Railway              |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME`                          | `nao-responda@usedidache.com.br` / `Didaché` | domínio verificado no Resend (DKIM/SPF em `send`, DMARC na Cloudflare)                             |
| `EBD_CHURCH_NAME`, `EBD_TIMEZONE`, `EBD_REGISTRATION_ENABLED`   | ver `.env.example`                           |                                                                                                    |
| `EBD_ACCESS_LINK_*`, `EBD_RISK_*`                               | opcionais, ver `.env.example`                | padrões funcionam; `SESSION_DRIVER` precisa ser `database` para "Bloquear acesso" derrubar sessões |
| `EBD_ONBOARDING_REQUIRED` / `EBD_PASSWORD_RESET_BY_EMAIL`       | `true` / `true`                              | cadastro obrigatório do aluno; "Esqueci minha senha" manda o link por e-mail                       |
| `EBD_ADMIN_EMAILS`                                              | e-mails separados por vírgula                | contas promovidas a dono do sistema no pre-deploy                                                  |
| `VAPID_SUBJECT` / `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY`      | `php artisan ebd:vapid-keys`                 | notificações push; a privada é secreta, só no Railway                                              |
| `PASSPORT_PRIVATE_KEY` / `PASSPORT_PUBLIC_KEY`                  | `php artisan passport:keys --force` (local)  | OAuth do servidor MCP; conteúdo PEM completo dos arquivos gerados; a privada é secreta             |
| `RAILPACK_SKIP_MIGRATIONS`                                      | `true`                                       | as migrations rodam no pre-deploy, não no start                                                    |

### Migrations

Rodam no **pre-deploy command** (`php artisan ebd:predeploy`): um container temporário, com a imagem nova, executa `php artisan migrate --force` **uma vez por deploy**, antes de a versão nova receber tráfego. Se a migration falhar, o deploy é abortado e a versão anterior continua no ar; o erro aparece nos logs do deploy. A migration automática do Railpack no start fica desligada (`RAILPACK_SKIP_MIGRATIONS=true`) para não rodar em paralelo.

Em produção nunca rode `migrate:fresh`, `db:wipe` nem `db:seed`: os seeders são só para desenvolvimento e se recusam a rodar com `APP_ENV=production`.

> **Antes do deploy que separa lição de domingo** (migration `2026_09_23_001000_backfill_meetings_and_simplify_lesson_status`), faça um backup do PostgreSQL (_Postgres → Backups_ no Railway). Ela converte as datas das lições em encontros e remove as colunas `teacher_notes` e `completed_at` (o conteúdo das notas vira um bloco "Notas do professor"). O `down()` existe, mas o backup é a proteção real.

### Primeiro administrador

O banco de produção começa vazio. Para ter o primeiro admin:

1. Crie sua conta normalmente em `/register`.
2. No Railway, defina `EBD_ADMIN_EMAILS` com o seu e-mail.
3. Faça um redeploy. O pre-deploy (`ebd:predeploy`) roda `ebd:promote-admins`, que **só promove contas já existentes** e é idempotente.

Depois disso, crie as classes em **Gestão → Classes** e adicione os professores.

### Texto bíblico em produção

O JSON nunca sobe para o Railway: a importação roda **do seu computador**, apontando para o Postgres de produção. O banco não tem endpoint público; abra um **TCP proxy** temporário no serviço `Postgres` (_Settings → Networking → TCP Proxy_) e rode, com a URL pública que o Railway mostra em `DATABASE_PUBLIC_URL`:

```bash
DB_URL='postgresql://postgres:SENHA@HOST.proxy.rlwy.net:PORTA/railway' php artisan bible:import pt_naa.json
```

Confira o destino que o comando mostra antes de confirmar. Depois, **remova o TCP proxy** para o banco voltar a ficar só na rede privada. A tabela precisa existir: a migration roda no pre-deploy do deploy que a introduziu.

### Storage

Os materiais enviados (PDFs, áudios) ficam no **volume** do serviço `app`, montado em `/app/storage/app`, e continuam existindo entre deploys. Limitações conhecidas:

- Com volume, o serviço roda com **uma réplica**, e cada redeploy tem alguns segundos de indisponibilidade.
- O backup do volume é o do Railway; vale ativar os backups agendados no painel do volume.
- Para escalar ou usar CDN, o código já suporta disco `s3`: crie um Railway Bucket (ou S3/R2), instale `league/flysystem-aws-s3-v3` e defina `EBD_MATERIALS_DISK=s3` com as credenciais `AWS_*`.

### Logs e healthcheck

- **Logs:** aplicação (`LOG_CHANNEL=stderr`), PHP e Caddy escrevem no stdout/stderr e aparecem em _Deployments → Logs_. Falhas de build, de migration (pre-deploy) e de startup aparecem ali.
- **Healthcheck:** `GET /up`, nativo do Laravel. Neste projeto ele também executa `select 1` no PostgreSQL: se o banco não responder, devolve 500 sem detalhes e o Railway não promove o deploy.

### Segurança em produção

- `APP_DEBUG=false`: erros aparecem como página genérica, com detalhes só no log.
- O Laravel confia no proxy do Railway (`trustProxies`), então reconhece HTTPS e o host público. Em produção, todas as URLs são geradas em `https`.
- Cookies de sessão são `secure` e `SameSite=Lax`. O CSRF é o padrão do Laravel.
- `.env` não existe na imagem (as variáveis vêm do Railway), e o Caddy (`docker/frankenphp/Caddyfile`) esconde `.env*` e `.git`. O cabeçalho `X-Powered-By` é removido.
- Uploads ficam fora de `public/`; os arquivos só saem pelo controller, depois de checar a permissão da lição.
- O OAuth do servidor MCP só aceita aplicativos com retorno em `claude.ai`, `claude.com` ou `localhost` (`config/mcp.php`), e o token só funciona para professores e administradores.

### Deploys futuros

Basta fazer push na `main`. O Railway builda, roda as migrations no pre-deploy, espera o `/up` responder e então troca a versão. Para acompanhar, use o painel do projeto (_Deployments_) ou a CLI (`railway logs`).

### Pendências manuais

- **E-mail:** configure um provedor SMTP (Resend, Postmark, Brevo, etc.) com `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`. Até lá, a recuperação de senha não chega à caixa de entrada.
- **Domínio próprio:** quando houver, adicione em _Settings → Networking_. O `APP_URL` acompanha automaticamente se continuar usando `${{RAILWAY_PUBLIC_DOMAIN}}`; com domínio customizado, defina a URL explicitamente.

## API e mobile no futuro

A regra de negócio não depende do Inertia: Actions, Policies, Form Requests, Queries e API Resources são reaproveitáveis. Para expor uma API REST (app Flutter/React Native):

1. `php artisan install:api` (instala Sanctum e cria `routes/api.php`);
2. controllers em `app/Http/Controllers/Api/V1` chamando as mesmas Actions e devolvendo os mesmos Resources;
3. autenticação por token Sanctum para o app; o site continua com sessão.

Mais detalhes em [`docs/arquitetura.md`](docs/arquitetura.md).
