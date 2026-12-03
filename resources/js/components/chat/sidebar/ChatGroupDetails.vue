<script setup>
import { computed, onMounted, ref } from 'vue';
import ChatUserAvatar from '../shared/ChatUserAvatar.vue';

const props = defineProps({
    room: { type: Object, required: true },
    currentUserId: { type: Number, required: true },
    onlineUsers: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'saved']);
const canEdit = computed(() => props.room.creator_id === props.currentUserId);
const onlineIds = computed(() => new Set(props.onlineUsers.map((user) => Number(user.id))));
const closeButton = ref(null);
onMounted(() => {
    if (!window.matchMedia('(min-width: 1280px)').matches) {
        closeButton.value?.focus();
    }
});

const editing = ref(false);
const saving = ref(false);
const error = ref('');
const name = ref('');
const description = ref('');
const avatar = ref(null);
const removeAvatar = ref(false);

function edit() {
    name.value = props.room.title;
    description.value = props.room.description ?? '';
    avatar.value = null;
    removeAvatar.value = false;
    error.value = '';
    editing.value = true;
}

async function save() {
    if (saving.value) return;

    error.value = '';
    saving.value = true;
    const body = new FormData();
    body.set('_method', 'PATCH');
    body.set('name', name.value.trim());
    body.set('description', description.value.trim());

    if (avatar.value && !removeAvatar.value) body.set('avatar', avatar.value);
    if (removeAvatar.value) body.set('remove_avatar', '1');

    try {
        const response = await fetch(`/api/chat-rooms/${props.room.id}/group`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            body,
        });
        const data = await response.json();

        if (!response.ok) {
            throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message);
        }

        emit('saved', data.room);
        editing.value = false;
    } catch (failure) {
        error.value = failure instanceof SyntaxError
            ? 'Не удалось сохранить настройки группы'
            : failure.message || 'Не удалось сохранить настройки группы';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <aside id="group-details" aria-label="О группе"
        class="absolute inset-y-0 right-0 z-30 flex w-full max-w-sm flex-col overflow-y-auto overscroll-contain border-l border-slate-200 bg-white shadow-xl dark:border-gray-800 dark:bg-gray-900 xl:static xl:w-72 xl:shrink-0 xl:rounded-2xl xl:border-0 xl:shadow-sm 2xl:w-84"
        @keydown.esc.stop="emit('close')"
    >
        <div class="sticky top-0 z-10 flex min-h-16 items-center justify-between border-b border-slate-100 bg-white px-5 pt-[env(safe-area-inset-top)] dark:border-gray-800 dark:bg-gray-900 xl:pt-0">
            <h2 class="font-semibold">{{ editing ? 'Настройки группы' : 'О группе' }}</h2>
            <button ref="closeButton" type="button" aria-label="Закрыть панель группы"
                class="grid size-9 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-gray-800"
                @click="emit('close')">
                <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="m6 6 12 12M18 6 6 18" />
                </svg>
            </button>
        </div>

        <div v-if="!editing" class="border-b border-slate-100 p-5 dark:border-gray-800">
            <div class="flex flex-col items-center gap-3 rounded-2xl bg-slate-50 px-4 py-5 text-center dark:bg-gray-800/60">
                <ChatUserAvatar :avatar-url="room.avatar_url" :name="room.title" size="lg" />
                <h3 class="w-full font-bold break-words">{{ room.title }}</h3>
                <p v-if="room.description" class="w-full text-sm whitespace-pre-wrap break-words text-slate-600 dark:text-slate-300">{{ room.description }}</p>
            </div>
            <button v-if="canEdit" type="button"
                class="mt-4 w-full rounded-xl bg-teal-50 px-3 py-2 text-sm font-semibold text-teal-700 hover:bg-teal-100 dark:bg-teal-950 dark:text-teal-200 dark:hover:bg-teal-900"
                @click="edit">
                Настройки группы
            </button>
        </div>

        <form v-else class="grid gap-4 border-b border-slate-100 p-5 dark:border-gray-800" @submit.prevent="save">
            <label class="grid gap-1.5 text-sm font-medium">
                Название
                <input v-model="name" required maxlength="100" :disabled="saving"
                    class="w-full rounded-lg border border-slate-200 bg-transparent px-3 py-2 dark:border-gray-700" />
            </label>
            <label class="grid gap-1.5 text-sm font-medium">
                Описание
                <textarea v-model="description" rows="4" maxlength="1000" :disabled="saving"
                    class="w-full resize-y rounded-lg border border-slate-200 bg-transparent px-3 py-2 dark:border-gray-700" />
            </label>
            <label class="grid min-w-0 gap-1.5 text-sm font-medium">
                Фото группы
                <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" :disabled="saving || removeAvatar"
                    class="w-full text-xs file:mr-2 file:rounded-lg file:bg-slate-100 file:px-2 file:py-1.5 dark:file:bg-gray-700"
                    @change="avatar = $event.target.files[0] ?? null" />
                <span class="text-xs font-normal text-slate-500 dark:text-slate-400">JPG, PNG, WebP или GIF до 2 МБ</span>
            </label>
            <label v-if="room.avatar_url" class="flex items-center gap-2 text-sm">
                <input v-model="removeAvatar" type="checkbox" :disabled="saving" />
                Удалить текущее фото
            </label>
            <p v-if="error" role="alert" class="text-sm text-red-600 dark:text-red-400">{{ error }}</p>
            <div class="flex flex-wrap gap-2">
                <button type="submit" :disabled="saving" class="rounded-lg bg-teal-700 px-3 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-60">
                    {{ saving ? 'Сохранение…' : 'Сохранить' }}
                </button>
                <button type="button" :disabled="saving" class="rounded-lg px-3 py-2 text-sm hover:bg-slate-100 dark:hover:bg-gray-800" @click="editing = false">
                    Отмена
                </button>
            </div>
        </form>

        <section class="p-5">
            <h3 class="mb-3 flex items-center justify-between gap-2 text-sm font-semibold">
                Участники <span class="text-slate-500 dark:text-slate-400">{{ room.members?.length ?? 0 }}</span>
            </h3>
            <ul class="grid gap-3">
                <li v-for="member in room.members" :key="member.id" class="flex items-center gap-3">
                    <ChatUserAvatar :avatar-url="member.avatar_url" :name="member.display_name"
                        :initial="member.initial" :online="onlineIds.has(member.id)" size="sm" />
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium">{{ member.display_name }}</p>
                        <p v-if="member.id === room.creator_id || member.id === currentUserId" class="text-xs text-slate-500 dark:text-slate-400">
                            {{ member.id === room.creator_id ? 'Создатель' : 'Вы' }}
                        </p>
                    </div>
                </li>
            </ul>
        </section>
    </aside>
</template>
