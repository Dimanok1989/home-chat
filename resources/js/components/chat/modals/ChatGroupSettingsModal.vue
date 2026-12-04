<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ChatUserAvatar from '../shared/ChatUserAvatar.vue';

const props = defineProps({ room: { type: Object, required: true } });
const emit = defineEmits(['close', 'saved']);

const saving = ref(false);
const error = ref('');
const name = ref(props.room.title);
const description = ref(props.room.description ?? '');
const avatar = ref(null);
const avatarError = ref('');
const removeAvatar = ref(false);

const dialog = ref(null);
const members = ref([...(props.room.members ?? [])]);
const originalIds = new Set(members.value.map((member) => member.id));
const query = ref('');
const results = ref([]);
const searching = ref(false);
const searchError = ref('');
const candidates = computed(() => results.value.filter(
    (user) => !members.value.some((member) => member.id === user.id),
));

onMounted(() => dialog.value.showModal());
onBeforeUnmount(() => dialog.value.close());

function removeMember(id) {
    if (id !== props.room.creator_id) members.value = members.value.filter((member) => member.id !== id);
}

watch(query, (value, _, onCleanup) => {
    const term = value.trim();
    const controller = new AbortController();
    results.value = [];
    searchError.value = '';
    searching.value = Boolean(term);
    if (!term) return;

    const timer = setTimeout(async () => {
        try {
            const response = await fetch('/api/users/search?' + new URLSearchParams({ q: term }), {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (!controller.signal.aborted) results.value = data.users ?? [];
        } catch {
            if (!controller.signal.aborted) searchError.value = 'Не удалось выполнить поиск';
        } finally {
            if (!controller.signal.aborted) searching.value = false;
        }
    }, 300);

    onCleanup(() => {
        clearTimeout(timer);
        controller.abort();
    });
});

function selectAvatar(event) {
    const file = event.target.files[0] ?? null;
    avatar.value = file;
    avatarError.value = file && file.size > 2 * 1024 * 1024
        ? 'Выберите фото размером до 2 МБ.'
        : '';
}

async function save() {
    if (saving.value || (avatarError.value && !removeAvatar.value)) return;

    error.value = '';
    saving.value = true;
    const body = new FormData();
    body.set('_method', 'PATCH');
    body.set('name', name.value.trim());
    body.set('description', description.value.trim());

    const memberIds = new Set(members.value.map((member) => member.id));
    for (const id of memberIds) {
        if (!originalIds.has(id)) body.append('add_user_ids[]', id);
    }
    for (const id of originalIds) {
        if (!memberIds.has(id)) body.append('remove_user_ids[]', id);
    }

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
        if (response.status === 413) {
            throw new Error('Сервер отклонил загрузку из-за размера запроса. Попробуйте выбрать фото меньшего размера.');
        }

        const data = await response.json();

        if (!response.ok) {
            throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message);
        }

        emit('saved', data.room);
        emit('close');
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
    <dialog ref="dialog" aria-labelledby="group-settings-title"
        class="m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto overscroll-contain rounded-2xl bg-card text-ink shadow-xl backdrop:bg-black/50 dark:backdrop:bg-black/70 dark:bg-night-raised dark:shadow-night-raised dark:text-pale"
        @cancel.prevent="!saving && emit('close')">
        <h2 id="group-settings-title" class="sticky top-0 z-10 border-b border-line bg-card px-5 py-4 text-lg font-semibold dark:border-night-line dark:bg-night-raised">
            {{ room.type === 'global' ? 'Настройки чата' : 'Настройки группы' }}
        </h2>
        <form class="grid gap-4 p-5" @submit.prevent="save">
            <label class="grid gap-1.5 text-sm font-medium">
                Название
                <input v-model="name" required maxlength="100" :disabled="saving"
                    class="w-full rounded-lg border border-line bg-transparent px-3 py-2 dark:border-night-line dark:bg-night-inset" />
            </label>
            <label class="grid gap-1.5 text-sm font-medium">
                Описание
                <textarea v-model="description" rows="4" maxlength="1000" :disabled="saving"
                    class="w-full resize-y rounded-lg border border-line bg-transparent px-3 py-2 dark:border-night-line dark:bg-night-inset" />
            </label>
            <label class="grid min-w-0 gap-1.5 text-sm font-medium">
                Фото чата
                <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" :disabled="saving || removeAvatar"
                    class="w-full text-xs file:mr-2 file:rounded-lg file:bg-surface file:px-2 file:py-1.5 dark:file:bg-primary"
                    @change="selectAvatar" />
                <span class="text-xs font-normal text-dim dark:text-soft-sage">JPG, PNG, WebP или GIF до 2 МБ</span>
            </label>
            <p v-if="avatarError && !removeAvatar" role="alert" class="text-sm">{{ avatarError }}</p>
            <label v-if="room.avatar_url" class="flex items-center gap-2 text-sm">
                <input v-model="removeAvatar" type="checkbox" :disabled="saving" />
                Удалить текущее фото
            </label>
            <fieldset v-if="room.type === 'group'" :disabled="saving" class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">Участники</legend>
                <ul class="grid gap-2">
                    <li v-for="member in members" :key="member.id" class="flex items-center gap-2">
                        <ChatUserAvatar :avatar-url="member.avatar_url" :name="member.display_name"
                            :initial="member.initial" size="xs" />
                        <span class="min-w-0 flex-1 truncate text-sm">{{ member.display_name }}</span>
                        <span v-if="member.id === room.creator_id" class="text-xs text-dim dark:text-soft-sage">Владелец</span>
                        <button v-else type="button" class="rounded-lg px-2 py-1 text-sm hover:bg-pale dark:hover:bg-night-hover"
                            :aria-label="'Удалить участника ' + member.display_name" @click="removeMember(member.id)">
                            Удалить
                        </button>
                    </li>
                </ul>
                <label class="grid gap-1.5 text-sm font-medium">
                    Добавить участников
                    <input v-model="query" type="search" placeholder="Имя или логин"
                        class="rounded-lg border border-line bg-transparent px-3 py-2 dark:border-night-line dark:bg-night-inset" />
                </label>
                <p v-if="searching" role="status" class="text-sm">Поиск…</p>
                <p v-else-if="searchError" role="alert" class="text-sm">{{ searchError }}</p>
                <p v-else-if="query.trim() && !candidates.length" class="text-sm">Нет пользователей для добавления</p>
                <ul v-else-if="candidates.length" class="max-h-40 overflow-y-auto rounded-lg border border-line dark:border-night-line">
                    <li v-for="user in candidates" :key="user.id">
                        <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-pale dark:hover:bg-night-hover"
                            @click="members.push({ ...user, display_name: user.name })">
                            <ChatUserAvatar :avatar-url="user.avatar_url" :name="user.name" :initial="user.initial" size="xs" />
                            <span class="min-w-0 flex-1 truncate">{{ user.name }}</span>
                            <span>Добавить</span>
                        </button>
                    </li>
                </ul>
            </fieldset>
            <p v-if="error" role="alert" class="text-sm text-primary dark:text-soft-sage">{{ error }}</p>
            <div class="flex flex-wrap gap-2">
                <button type="submit" :disabled="saving || (Boolean(avatarError) && !removeAvatar)" class="rounded-lg bg-primary px-3 py-2 text-sm font-semibold text-card hover:bg-primary disabled:opacity-60">
                    {{ saving ? 'Сохранение…' : 'Сохранить' }}
                </button>
                <button type="button" :disabled="saving" class="rounded-lg px-3 py-2 text-sm hover:bg-pale dark:hover:bg-night-hover" @click="emit('close')">
                    Отмена
                </button>
            </div>
        </form>

    </dialog>
</template>
