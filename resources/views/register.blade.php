<!DOCTYPE html>
<html lang="ru">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Регистрация — Домашний чат</title>

        <link rel="icon" href="/homechat-favicon.ico" sizes="any">
        <link rel="icon" href="/homechat-favicon-32x32.png" type="image/png" sizes="32x32">
        <link rel="icon" href="/homechat-favicon-16x16.png" type="image/png" sizes="16x16">
        <link rel="apple-touch-icon" href="/homechat-touch-icon.png">

        @vite(['resources/css/app.css'])
    </head>
    <body class="antialiased bg-canvas">
        <div class="flex min-h-screen items-center justify-center px-4">
            <div class="w-full max-w-md rounded-2xl border border-line bg-card p-8 shadow-sm">
                <div class="mb-8 text-center">
                    <h1 class="text-2xl font-semibold text-ink">Домашний чат</h1>
                    <p class="mt-2 text-sm text-dim">Регистрация по приглашению</p>
                </div>

                @if ($errors->any())
                    <div class="mb-6 rounded-xl border border-line bg-surface px-4 py-3 text-sm text-primary">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form method="POST" enctype="multipart/form-data" action="{{ route('register.invite.submit', ['token' => $token]) }}" class="space-y-5">
                    @csrf

                    <div>
                        <label for="username" class="mb-2 block text-sm font-medium text-ink">Логин</label>
                        <input
                            id="username"
                            name="username"
                            type="text"
                            value="{{ old('username') }}"
                            required
                            autofocus
                            autocomplete="username"
                            class="w-full rounded-xl border border-soft-sage px-4 py-3 text-sm outline-none focus:border-sage focus:ring-2 focus:ring-line"
                            placeholder="Придумайте логин"
                        >
                    </div>

                    <div>
                        <label for="name" class="mb-2 block text-sm font-medium text-ink">Имя</label>
                        <input
                            id="name"
                            name="name"
                            type="text"
                            value="{{ old('name') }}"
                            required
                            class="w-full rounded-xl border border-soft-sage px-4 py-3 text-sm outline-none focus:border-sage focus:ring-2 focus:ring-line"
                            placeholder="Ваше имя"
                        >
                    </div>

                    <div>
                        <label for="password" class="mb-2 block text-sm font-medium text-ink">Пароль</label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            required
                            autocomplete="new-password"
                            class="w-full rounded-xl border border-soft-sage px-4 py-3 text-sm outline-none focus:border-sage focus:ring-2 focus:ring-line"
                            placeholder="Придумайте пароль"
                        >
                    </div>

                    <div>
                        <label for="password_confirmation" class="mb-2 block text-sm font-medium text-ink">Подтверждение пароля</label>
                        <input
                            id="password_confirmation"
                            name="password_confirmation"
                            type="password"
                            required
                            autocomplete="new-password"
                            class="w-full rounded-xl border border-soft-sage px-4 py-3 text-sm outline-none focus:border-sage focus:ring-2 focus:ring-line"
                            placeholder="Повторите пароль"
                        >
                    </div>

                    <div>
                        <label for="avatar" class="mb-2 block text-sm font-medium text-ink">Фото профиля</label>
                        <input
                            id="avatar"
                            name="avatar"
                            type="file"
                            accept="image/*"
                            aria-describedby="avatar-hint"
                            class="w-full rounded-xl border border-soft-sage px-4 py-3 text-sm"
                        >
                        <p id="avatar-hint" class="mt-1 text-xs text-dim">По желанию. До 2 МБ.</p>
                    </div>

                    <button
                        type="submit"
                        class="w-full rounded-xl primary-button px-4 py-3 text-sm font-medium transition"
                    >
                        Зарегистрироваться
                    </button>
                </form>
            </div>
        </div>
    </body>
</html>