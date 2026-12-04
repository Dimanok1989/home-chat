<script setup>
import { computed, onMounted, ref } from 'vue';
import ChatUserAvatar from '../shared/ChatUserAvatar.vue';

const props = defineProps({
    room: { type: Object, required: true },
    currentUserId: { type: Number, required: true },
    onlineUsers: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'settings']);
const isGlobal = computed(() => props.room.type === 'global');
const onlineIds = computed(() => new Set(props.onlineUsers.map((user) => Number(user.id))));
const closeButton = ref(null);
onMounted(() => {
    if (!window.matchMedia('(min-width: 1280px)').matches) {
        closeButton.value?.focus();
    }
});

</script>

<template>
    <aside id="group-details" :aria-label="isGlobal ? 'О чате' : 'О группе'"
        class="absolute inset-y-0 right-0 z-30 flex w-full max-w-sm flex-col overflow-y-auto overscroll-contain border-l border-line bg-card shadow-xl dark:shadow-night-raised dark:border-night-line dark:bg-night-panel xl:static xl:w-72 xl:shrink-0 xl:rounded-2xl xl:border-0 xl:shadow-sm 2xl:w-84"
        @keydown.esc.stop="emit('close')"
    >
        <div class="sticky top-0 z-10 flex min-h-16 items-center justify-between border-b border-line bg-card px-5 pt-[env(safe-area-inset-top)] dark:border-night-line dark:bg-night-panel xl:pt-0">
            <h2 class="font-semibold">{{ isGlobal ? 'О чате' : 'О группе' }}</h2>
            <button ref="closeButton" type="button" aria-label="Закрыть сведения о чате"
                class="grid size-9 place-items-center rounded-lg text-dim hover:bg-pale dark:text-soft-sage dark:hover:bg-night-hover"
                @click="emit('close')">
                <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="m6 6 12 12M18 6 6 18" />
                </svg>
            </button>
        </div>

        <div class="border-b border-line p-5 dark:border-night-line">
            <div class="flex flex-col items-center gap-3 rounded-2xl bg-canvas px-4 py-5 text-center dark:bg-night-inset">
                <ChatUserAvatar :avatar-url="room.avatar_url" :name="room.title" size="lg" />
                <h3 class="w-full font-bold break-words">{{ room.title }}</h3>
                <p v-if="room.description" class="w-full text-sm whitespace-pre-wrap break-words text-ink dark:text-pale">{{ room.description }}</p>
            </div>
            <button v-if="room.can_edit_room_settings" type="button"
                class="mt-4 w-full rounded-xl bg-surface px-3 py-2 text-sm font-semibold text-primary hover:bg-pale dark:bg-night-panel dark:text-pale dark:hover:bg-night-hover"
                @click="emit('settings')">
                {{ isGlobal ? 'Настройки чата' : 'Настройки группы' }}
            </button>
        </div>

        <section v-if="!isGlobal" class="p-5">
            <h3 class="mb-3 flex items-center justify-between gap-2 text-sm font-semibold">
                Участники <span class="text-dim dark:text-soft-sage">{{ room.members?.length ?? 0 }}</span>
            </h3>
            <ul class="grid gap-3">
                <li v-for="member in room.members" :key="member.id" class="flex items-center gap-3">
                    <ChatUserAvatar :avatar-url="member.avatar_url" :name="member.display_name"
                        :initial="member.initial" :online="onlineIds.has(member.id)" size="sm" />
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium">{{ member.display_name }}</p>
                        <p v-if="member.id === room.creator_id || member.id === currentUserId" class="text-xs text-dim dark:text-soft-sage">
                            {{ member.id === room.creator_id ? 'Создатель' : 'Вы' }}
                        </p>
                    </div>
                </li>
            </ul>
        </section>
    </aside>
</template>
