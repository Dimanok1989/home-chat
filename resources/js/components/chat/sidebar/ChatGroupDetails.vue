<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import ChatUserAvatar from '../shared/ChatUserAvatar.vue';

const props = defineProps({
    room: { type: Object, required: true },
    currentUserId: { type: Number, required: true },
    onlineUsers: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'settings']);
const isGlobal = computed(() => props.room.type === 'global');
const isGroup = computed(() => props.room.type === 'group');
const onlineIds = computed(() => new Set(props.onlineUsers.map((user) => Number(user.id))));
const closeButton = ref(null);
const search = ref('');
const members = ref([]);
const loading = ref(false);
const loadError = ref(false);
const lastSeenFormat = new Intl.DateTimeFormat('ru-RU', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

watch([() => search.value.trim(), () => props.room.members], ([query], previous, onCleanup) => {
    const request = new AbortController();
    loading.value = true;
    loadError.value = false;

    async function loadMembers() {
        try {
            const params = new URLSearchParams({ search: query });
            const response = await fetch(`/api/chat-rooms/${props.room.id}/members?${params}`, {
                headers: { Accept: 'application/json' },
                signal: request.signal,
            });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (!request.signal.aborted) members.value = data.members;
        } catch {
            if (!request.signal.aborted) loadError.value = true;
        } finally {
            if (!request.signal.aborted) loading.value = false;
        }
    }

    const timer = window.setTimeout(loadMembers, previous?.length && query !== previous[0] ? 250 : 0);
    onCleanup(() => {
        window.clearTimeout(timer);
        request.abort();
    });
}, { immediate: true });

onMounted(() => {
    if (!window.matchMedia('(min-width: 1280px)').matches) {
        closeButton.value?.focus();
    }
});

</script>

<template>
    <aside id="group-details" :aria-label="isGroup ? 'О группе' : 'О чате'"
        class="absolute inset-y-0 right-0 z-30 flex w-full max-w-sm flex-col overflow-y-auto overscroll-contain border-l border-line bg-card shadow-xl dark:shadow-night-raised dark:border-night-line dark:bg-night-panel xl:static xl:w-72 xl:shrink-0 xl:rounded-2xl xl:border-0 xl:shadow-sm 2xl:w-84"
        @keydown.esc.stop="emit('close')"
    >
        <div class="sticky top-0 z-10 flex min-h-16 items-center justify-between border-b border-line bg-card px-5 pt-[env(safe-area-inset-top)] dark:border-night-line dark:bg-night-panel xl:pt-0">
            <h2 class="font-semibold">{{ isGroup ? 'О группе' : 'О чате' }}</h2>
            <button ref="closeButton" type="button" aria-label="Закрыть сведения о чате"
                class="grid size-9 place-items-center rounded-lg text-dim hover:bg-pale dark:text-soft-sage dark:hover:bg-night-hover"
                @click="emit('close')">
                <span class="app-icon fa-solid fa-xmark size-5 text-[1.25rem]" aria-hidden="true"></span>
            </button>
        </div>

        <div class="border-b border-line p-5 dark:border-night-line">
            <div class="flex flex-col items-center gap-3 rounded-2xl bg-canvas px-4 py-5 text-center dark:bg-night-inset">
                <ChatUserAvatar :avatar-url="room.avatar_url ?? room.peer?.avatar_url" :name="room.title" size="lg" />
                <h3 class="w-full font-bold break-words">{{ room.title }}</h3>
                <p v-if="room.description" class="w-full text-sm whitespace-pre-wrap break-words text-ink dark:text-pale">{{ room.description }}</p>
            </div>
            <button v-if="room.can_edit_room_settings" type="button"
                class="mt-4 w-full rounded-xl bg-surface px-3 py-2 text-sm font-semibold text-primary hover:bg-pale dark:bg-night-panel dark:text-pale dark:hover:bg-night-hover"
                @click="emit('settings')">
                {{ isGlobal ? 'Настройки чата' : 'Настройки группы' }}
            </button>
        </div>

        <section class="p-5">
            <h3 class="mb-3 flex items-center justify-between gap-2 text-sm font-semibold">
                Участники
            </h3>
            <input v-model="search" type="search" maxlength="100" aria-label="Поиск участников"
                placeholder="Поиск по имени"
                class="mb-4 w-full rounded-lg border border-line bg-canvas px-3 py-2 text-sm dark:border-night-line dark:bg-night-inset" />
            <p v-if="loading || loadError || !members.length" role="status" class="text-sm text-dim dark:text-soft-sage">
                {{ loading ? 'Загрузка…' : loadError ? 'Не удалось загрузить участников' : 'Участники не найдены' }}
            </p>
            <ul v-else class="grid gap-3">
                <li v-for="member in members" :key="member.id" class="flex items-center gap-3">
                    <ChatUserAvatar :avatar-url="member.avatar_url" :name="member.display_name"
                        :initial="member.initial" :online="onlineIds.has(member.id)" size="sm" />
                    <div class="min-w-0 flex-1">
                        <div class="flex items-baseline gap-1">
                            <p class="truncate text-sm font-medium">{{ member.display_name }}</p>
                            <span v-if="member.id === currentUserId" class="shrink-0 text-xs text-dim dark:text-soft-sage">Вы</span>
                        </div>
                        <p v-if="onlineIds.has(member.id)" class="text-xs text-primary dark:text-pale">В сети</p>
                        <p v-else-if="member.last_seen_at" class="text-xs text-dim dark:text-soft-sage">
                            был(а)
                            <time :datetime="member.last_seen_at">
                                {{ lastSeenFormat.format(new Date(member.last_seen_at)) }}
                            </time>
                        </p>
                    </div>
                    <span v-if="member.id === Number(room.creator_id)"
                        class="shrink-0 rounded-full bg-surface px-2 py-1 text-xs font-semibold text-primary dark:bg-night-selected dark:text-pale">
                        Создатель
                    </span>
                </li>
            </ul>
        </section>
    </aside>
</template>
