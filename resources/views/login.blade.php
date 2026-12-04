<!DOCTYPE html>
<html lang="ru">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Вход — Домашний чат</title>
        <link rel="icon" href="/homechat-favicon.ico" sizes="any">
        <link rel="apple-touch-icon" href="/homechat-touch-icon.png">
        @vite(['resources/css/app.css'])
    </head>
    <body class="bg-canvas text-ink antialiased">
        <main class="grid min-h-svh lg:grid-cols-[minmax(0,1.08fr)_minmax(0,1fr)]">
            <header
                class="relative isolate flex min-h-56 items-end overflow-hidden bg-ink px-7 py-8 text-card sm:px-12 lg:m-4 lg:rounded-3xl lg:px-14 lg:py-14 xl:px-20 xl:py-20"
            >
                <img
                    src="{{ asset('login-background.webp') }}"
                    alt=""
                    fetchpriority="high"
                    class="absolute inset-0 -z-20 h-full w-full object-cover object-[center_45%]"
                >
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-ink via-ink/30 to-transparent" aria-hidden="true"></div>
                <div>
                    <svg class="mb-4 size-9 lg:mb-6 lg:size-12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 10h9m-9 4h6M21 11.5a8.5 8.5 0 0 1-8.5 8.5H4l1.5-4A8.5 8.5 0 1 1 21 11.5Z"/>
                    </svg>
                    <h1 class="text-3xl font-semibold tracking-tight">Домашний чат</h1>
                </div>
            </header>

            <section aria-labelledby="login-title" class="flex items-center justify-center px-7 py-10 sm:px-12 lg:py-16">
                <div class="w-full max-w-sm">
                    <h2 id="login-title" class="text-3xl font-semibold tracking-tight">Вход в чат</h2>

                    @if ($errors->any())
                        <div role="alert" class="mt-5 rounded-xl border border-line bg-surface px-4 py-3 text-sm text-primary">
                            {{ $errors->first() }}
                        </div>
                    @endif

                    <form method="POST" action="{{ route('login.submit') }}" class="mt-7 space-y-5">
                        @csrf

                        <div>
                            <label for="login" class="mb-2 block text-sm font-medium">Имя пользователя</label>
                            <input
                                id="login"
                                name="login"
                                type="text"
                                value="{{ old('login') }}"
                                required
                                autocomplete="username"
                                autocapitalize="none"
                                spellcheck="false"
                                class="w-full rounded-xl border border-soft-sage bg-card px-4 py-3 focus:border-primary focus:outline-2 focus:outline-offset-2 focus:outline-primary"
                            >
                        </div>

                        <div>
                            <label for="password" class="mb-2 block text-sm font-medium">Пароль</label>
                            <input
                                id="password"
                                name="password"
                                type="password"
                                required
                                autocomplete="current-password"
                                class="w-full rounded-xl border border-soft-sage bg-card px-4 py-3 focus:border-primary focus:outline-2 focus:outline-offset-2 focus:outline-primary"
                            >
                        </div>

                        <label class="flex w-fit cursor-pointer items-center gap-2 text-sm text-ink">
                            <input type="checkbox" name="remember" value="1" class="size-4 accent-primary" @checked(old('remember'))>
                            Запомнить меня
                        </label>

                        <button
                            type="submit"
                            aria-describedby="privacy-notice"
                            class="w-full cursor-pointer rounded-xl primary-button px-4 py-3 font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        >
                            Войти
                        </button>

                        <p id="privacy-notice" class="text-sm leading-relaxed text-ink">
                            Входя в чат, вы подтверждаете, что ознакомились с
                            <a href="{{ route('privacy') }}" class="font-medium text-primary underline underline-offset-2">политикой конфиденциальности</a>.
                        </p>
                    </form>

                    <p class="mt-7 border-t border-soft-sage pt-5 text-sm leading-relaxed text-ink">
                        Регистрация на сайте не предусмотрена и невозможна. Учётные записи выдаёт администратор по личному запросу.
                    </p>
                </div>
            </section>
        </main>
    </body>
</html>
