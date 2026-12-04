<script setup>
import { onMounted, ref } from 'vue';

const emit = defineEmits(['back']);

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
const invitation = ref(null);
const generating = ref(false);
const error = ref('');
const copyStatus = ref('');

async function generateInvitation() {
    generating.value = true;
    invitation.value = null;
    error.value = '';
    copyStatus.value = '';

    try {
        const response = await fetch('/api/invitations', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error('Не удалось создать приглашение');
        }

        const data = await response.json();
        invitation.value = data.invitation;
    } catch {
        error.value = 'Не удалось создать приглашение. Попробуйте ещё раз.';
    } finally {
        generating.value = false;
    }
}

async function copyLink() {
    try {
        await navigator.clipboard.writeText(invitation.value.url);
        copyStatus.value = 'Ссылка скопирована';
    } catch {
        copyStatus.value = 'Выделите ссылку и скопируйте её вручную.';
    }
}

onMounted(generateInvitation);
</script>

<template>
    <div>
        <div class="flex items-center gap-2 border-b border-line px-3 py-2 dark:border-night-line">
            <button
                type="button"
                class="flex size-8 shrink-0 items-center justify-center rounded-full text-ink hover:bg-pale dark:text-pale dark:hover:bg-night-hover"
                aria-label="Назад к чатам"
                @click="emit('back')"
            >
                <span class="app-icon fa-solid fa-arrow-left size-5 text-[1.25rem]" aria-hidden="true"></span>
            </button>
            <h2 class="text-sm font-semibold">Пригласить в чат</h2>
        </div>

        <div class="space-y-3 p-4 text-sm">
            <p v-if="generating" role="status">Создаём ссылку…</p>
            <p v-if="error" role="alert">{{ error }}</p>

            <template v-if="invitation">
                <label for="invitation-url" class="block font-medium">Ссылка на регистрацию</label>
                <input
                    id="invitation-url"
                    :value="invitation.url"
                    readonly
                    class="w-full rounded-lg border border-line bg-surface px-3 py-2 dark:border-night-line dark:bg-night-inset"
                    @focus="$event.target.select()"
                >
                <p class="text-dim dark:text-soft-sage">Ссылка одноразовая и действует 15 минут.</p>
                <button type="button" class="primary-button rounded-lg px-4 py-2" @click="copyLink">
                    Скопировать ссылку
                </button>
                <p v-if="copyStatus" role="status">{{ copyStatus }}</p>
            </template>

            <button
                v-if="!generating"
                type="button"
                class="block rounded-lg border border-line px-4 py-2 dark:border-night-line"
                @click="generateInvitation"
            >
                {{ invitation ? 'Создать ещё одну ссылку' : 'Повторить' }}
            </button>
        </div>
    </div>
</template>
