@php
    /** @var \Laravel\Passport\Client $client */
    /** @var \App\Models\User $user */
    $allowed = $user->canAccessAdmin();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

    <script>
        (function () {
            if ('{{ $appearance ?? 'system' }}' === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>

    <style>
        html { background-color: oklch(0.982 0.006 85); }
        html.dark { background-color: oklch(0.235 0.003 250); }
    </style>

    <title>Conectar {{ $client->name }} · {{ config('brand.name') }}</title>
    <meta name="robots" content="noindex">
    <link rel="icon" href="/favicon.ico?v=peixe" sizes="32x32">
    <link rel="icon" href="/favicon.svg?v=peixe" type="image/svg+xml">

    @vite(['resources/css/app.css'])
</head>
<body class="bg-background font-sans text-foreground antialiased">
<main class="flex min-h-svh items-center justify-center p-4">
    <div class="w-full max-w-md rounded-xl border border-border bg-card p-6 text-card-foreground">
        <div class="mb-5 flex items-center gap-3">
            <img src="/favicon.svg?v=peixe" alt="" class="size-10 rounded-lg">
            <div>
                <p class="text-sm text-muted-foreground">{{ config('brand.name') }}</p>
                <h1 class="text-xl font-semibold leading-tight">Conectar {{ $client->name }}</h1>
            </div>
        </div>

        @if ($allowed)
            <p class="text-sm text-muted-foreground">
                <strong class="font-medium text-foreground">{{ $client->name }}</strong> vai poder, em seu nome:
            </p>

            <ul class="mt-3 space-y-2 text-sm">
                @can('own-platform')
                    <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-primary"></span>escrever, alterar e publicar reflexões;</li>
                @endcan
                <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-primary"></span>ler os estudos, trocar as capas e escrever ou alterar rascunhos;</li>
                <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-primary"></span>nas classes que você gerencia, ver os alunos (contato, nascimento e progresso) e alterar cadastros, presença e encontros.</li>
            </ul>

            <p class="mt-4 rounded-lg bg-muted p-3 text-sm text-muted-foreground">
                Publicar um estudo, mudar o texto de um já publicado e apagar estudos ou reflexões continua só com você, no site.
                As alterações ficam registradas no seu nome.
            </p>
        @else
            <p class="rounded-lg bg-muted p-3 text-sm">
                Sua conta não pode conectar um assistente de IA. Isso é só para quem cuida do conteúdo da {{ config('brand.name') }}.
            </p>
        @endif

        <p class="mt-4 text-sm text-muted-foreground">
            Conta: <span class="font-medium text-foreground">{{ $user->name }}</span>@if ($user->email) ({{ $user->email }})@endif
        </p>

        <div class="mt-6 flex gap-3">
            <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit" class="h-10 w-full rounded-lg border border-border bg-background px-4 text-sm font-medium hover:bg-muted">
                    {{ $allowed ? 'Não permitir' : 'Voltar' }}
                </button>
            </form>

            @if ($allowed)
                <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="flex-1">
                    @csrf
                    <input type="hidden" name="state" value="">
                    <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit" class="h-10 w-full rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90">
                        Permitir acesso
                    </button>
                </form>
            @endif
        </div>
    </div>
</main>
</body>
</html>
