<script setup>
import { computed } from 'vue';
import ChatSidebarPanelHeader from './ChatSidebarPanelHeader.vue';
import ChatUserAvatar from '../shared/ChatUserAvatar.vue';

const props = defineProps({
    profile: {
        type: Object,
        default: null,
    },
    loading: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['back', 'logout', 'edit']);

const infoRows = computed(() => {
    if (!props.profile) {
        return [];
    }

    const rows = [];

    if (props.profile.username) {
        rows.push({ label: 'Username', value: `@${props.profile.username}` });
    }

    return rows;
});
</script>

<template>
    <div class="flex h-full flex-col">
        <ChatSidebarPanelHeader title="Профиль" @back="emit('back')" />

        <div v-if="loading" class="flex flex-1 items-center justify-center p-4">
            <p class="text-sm text-dim dark:text-soft-sage">Загрузка...</p>
        </div>

        <div v-else-if="!profile" class="flex flex-1 flex-col items-center justify-center p-4 text-center">
            <p class="text-sm text-primary dark:text-soft-sage">{{ error || 'Не удалось загрузить профиль' }}</p>
            <button
                type="button"
                class="mt-3 rounded-lg border border-soft-sage px-3 py-2 text-sm font-medium text-ink hover:bg-canvas dark:border-night-line dark:text-pale dark:hover:bg-night-hover"
                @click="emit('back')"
            >
                Назад к чатам
            </button>
        </div>

        <div v-else class="flex flex-1 flex-col overflow-y-auto p-4">
            <div class="flex flex-col items-center text-center">
                <ChatUserAvatar
                    :avatar-url="profile.avatar_url"
                    :name="profile.display_name"
                    :initial="profile.initial"
                    size="lg"
                />

                <h3 class="mt-4 text-lg font-semibold">{{ profile.display_name }}</h3>
            </div>

            <dl v-if="infoRows.length > 0" class="mt-6 space-y-3">
                <div
                    v-for="row in infoRows"
                    :key="row.label"
                    class="rounded-lg border border-line px-3 py-2 dark:border-night-line"
                >
                    <dt class="text-xs font-medium uppercase tracking-wide text-dim dark:text-soft-sage">
                        {{ row.label }}
                    </dt>
                    <dd class="mt-0.5 truncate text-sm text-ink dark:text-canvas">
                        {{ row.value }}
                    </dd>
                </div>
            </dl>

            <div class="mt-auto space-y-2 pt-6">
                <button
                    type="button"
                    class="w-full rounded-lg border border-soft-sage px-3 py-2 text-sm font-medium text-ink hover:bg-canvas dark:border-night-line dark:text-pale dark:hover:bg-night-hover"
                    @click="emit('edit')"
                >
                    Редактировать профиль
                </button>
                <button
                    type="button"
                    class="w-full rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-600 hover:bg-red-50 active:bg-red-100 dark:border-red-800 dark:text-red-400 dark:hover:bg-red-950/30 dark:active:bg-red-950/60"
                    @click="emit('logout')"
                >
                    Выход из профиля
                </button>
            </div>
        </div>
    </div>
</template>
