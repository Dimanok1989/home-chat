<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import ChatConfirmModal from '../modals/ChatConfirmModal.vue';
import ChatUserAvatar from '../shared/ChatUserAvatar.vue';
import ChatSidebarPanelHeader from './ChatSidebarPanelHeader.vue';

const emit = defineEmits(['back', 'deleted', 'restored']);
const currentUserId = Number(document.querySelector('meta[name="user-id"]')?.content);
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const query = ref('');
const showDeleted = ref(false);
const users = ref([]);
const page = ref(1);
const hasMore = ref(false);
const selectedId = ref(null);
const user = ref(null);
const loading = ref(false);
const error = ref('');
const confirming = ref(false);
const deleting = ref(false);
const restoring = ref(false);
const confirmingAdminGrant = ref(false);
const grantingAdmin = ref(false);
const refresh = ref(0);

const formatter = new Intl.DateTimeFormat('ru-RU', { dateStyle: 'medium', timeStyle: 'short' });
const formatDate = (value) => value ? formatter.format(new Date(value)) : 'Нет данных';

const stats = computed(() => user.value ? [
    ['Сообщения', user.value.messages_count],
    ['Группы', user.value.groups_count],
    ['Личные чаты', user.value.direct_chats_count],
    ['Дата регистрации', formatDate(user.value.created_at)],
    ['Последняя активность', formatDate(user.value.last_seen_at)],
] : []);

watch([query, showDeleted], () => { page.value = 1; });

watch([query, page, selectedId, showDeleted, refresh], async ([search, currentPage, id, deleted], _, onCleanup) => {
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    loading.value = true;
    error.value = '';

    try {
        const params = new URLSearchParams({ q: search.trim(), page: currentPage, deleted: deleted ? '1' : '0' });
        const response = await fetch(id ? `/api/admin/users/${id}` : `/api/admin/users?${params}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });
        if (!response.ok) throw new Error();
        const data = await response.json();
        if (controller.signal.aborted) return;

        if (id) {
            user.value = data.user;
        } else {
            users.value = data.users;
            hasMore.value = data.has_more;
        }
    } catch {
        if (!controller.signal.aborted) error.value = id ? 'Не удалось загрузить карточку' : 'Не удалось загрузить пользователей';
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}, { immediate: true });

function back() {
    if (restoring.value || grantingAdmin.value) return;

    if (selectedId.value) {
        selectedId.value = null;
        user.value = null;
    } else {
        emit('back');
    }
}

const actionController = new AbortController();
onUnmounted(() => actionController.abort());

async function deleteUser() {
    if (!user.value || deleting.value) return;
    const id = user.value.id;
    deleting.value = true;
    error.value = '';

    try {
        const response = await fetch(`/api/admin/users/${id}`, {
            method: 'DELETE',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            signal: actionController.signal,
        });
        if (!response.ok) throw new Error();

        emit('deleted', id);
        page.value = 1;
        back();
    } catch {
        if (!actionController.signal.aborted) error.value = 'Не удалось удалить пользователя';
    } finally {
        deleting.value = false;
        confirming.value = false;
    }
}
async function restoreUser() {
    if (!user.value?.is_deleted || restoring.value) return;
    const id = user.value.id;
    restoring.value = true;
    error.value = '';

    try {
        const response = await fetch(`/api/admin/users/${id}/restore`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            signal: actionController.signal,
        });
        if (!response.ok) throw new Error();

        user.value.is_deleted = false;
        emit('restored', id);
        page.value = 1;
    } catch {
        if (!actionController.signal.aborted) error.value = 'Не удалось восстановить пользователя';
    } finally {
        restoring.value = false;
    }
}

async function grantAdmin() {
    if (!user.value || user.value.is_deleted || user.value.is_admin || grantingAdmin.value) return;
    const id = user.value.id;
    grantingAdmin.value = true;
    error.value = '';

    try {
        const response = await fetch(`/api/admin/users/${id}/administrator`, {
            method: 'PUT',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            signal: actionController.signal,
        });
        if (!response.ok) throw new Error();

        user.value.is_admin = true;
    } catch {
        if (!actionController.signal.aborted) error.value = 'Не удалось назначить администратора';
    } finally {
        grantingAdmin.value = false;
        confirmingAdminGrant.value = false;
    }
}
</script>

<template>
    <ChatSidebarPanelHeader
        :title="selectedId ? 'Карточка пользователя' : 'Пользователи'"
        :back-label="selectedId ? 'Назад к пользователям' : 'Назад к чатам'"
        @back="back"
    />

    <div class="space-y-3 p-3">
        <input v-if="!selectedId" v-model="query" type="search" maxlength="100"
            aria-label="Поиск пользователей" placeholder="Имя или логин"
            class="w-full rounded-xl bg-surface px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-sage dark:bg-night-inset" />

        <div v-if="!selectedId" class="flex gap-1 rounded-xl bg-surface p-1 dark:bg-night-inset" role="group" aria-label="Статус пользователей">
            <button type="button" class="flex-1 rounded-lg px-2 py-1.5 text-sm font-semibold aria-pressed:bg-card dark:aria-pressed:bg-night-selected"
                :aria-pressed="!showDeleted" @click="showDeleted = false">Активные</button>
            <button type="button" class="flex-1 rounded-lg px-2 py-1.5 text-sm font-semibold aria-pressed:bg-card dark:aria-pressed:bg-night-selected"
                :aria-pressed="showDeleted" @click="showDeleted = true">Удалённые</button>
        </div>

        <p v-if="loading" role="status" class="text-sm text-dim dark:text-soft-sage">Загрузка…</p>
        <div v-if="error" class="flex items-center justify-between gap-2 text-sm">
            <p role="alert" class="text-red-700 dark:text-red-300">{{ error }}</p>
            <button v-if="!user" type="button" class="underline" @click="refresh++">Повторить</button>
        </div>

        <template v-if="!selectedId && !loading && !error">
            <p v-if="!users.length" class="text-sm text-dim dark:text-soft-sage">Пользователи не найдены</p>
            <ul v-else>
                <li v-for="item in users" :key="item.id">
                    <button type="button" class="flex w-full items-center gap-3 rounded-xl p-2 text-left hover:bg-pale dark:hover:bg-night-hover"
                        @click="selectedId = item.id">
                        <ChatUserAvatar :avatar-url="item.avatar_url" :name="item.display_name" :initial="item.initial" size="sm" />
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-semibold">{{ item.display_name }}</span>
                            <span class="block truncate text-xs text-dim dark:text-soft-sage">@{{ item.username }}</span>
                        </span>
                    </button>
                </li>
            </ul>
            <div v-if="page > 1 || hasMore" class="flex justify-between gap-2 text-sm">
                <button type="button" :disabled="page === 1" class="rounded-lg px-2 py-1 hover:bg-pale disabled:opacity-40 dark:hover:bg-night-hover" @click="page--">Назад</button>
                <button type="button" :disabled="!hasMore" class="rounded-lg px-2 py-1 hover:bg-pale disabled:opacity-40 dark:hover:bg-night-hover" @click="page++">Далее</button>
            </div>
        </template>

        <template v-if="selectedId && user">
            <div class="flex items-center gap-3">
                <ChatUserAvatar :avatar-url="user.avatar_url" :name="user.display_name" :initial="user.initial" />
                <div class="min-w-0">
                    <h3 class="break-words font-semibold">{{ user.display_name }}</h3>
                    <p class="break-words text-sm text-dim dark:text-soft-sage">@{{ user.username }}</p>
                    <p v-if="user.is_deleted" class="text-sm text-dim dark:text-soft-sage">Аккаунт удалён</p>
                    <p v-if="user.is_admin" class="text-sm text-dim dark:text-soft-sage">Администратор</p>
                </div>
            </div>
            <dl class="space-y-2 rounded-xl bg-surface p-3 text-sm dark:bg-night-inset">
                <div v-for="[label, value] in stats" :key="label" class="flex justify-between gap-3">
                    <dt>{{ label }}</dt>
                    <dd class="text-right font-medium">{{ value }}</dd>
                </div>
            </dl>
            <button v-if="!user.is_deleted && !user.is_admin" type="button"
                class="w-full rounded-xl bg-primary px-4 py-2 text-sm font-semibold text-white hover:opacity-90"
                @click="confirmingAdminGrant = true">
                Назначить администратором
            </button>
            <button v-if="user.is_deleted" type="button" :disabled="restoring"
                class="w-full rounded-xl bg-primary px-4 py-2 text-sm font-semibold text-white hover:opacity-90 disabled:opacity-50"
                @click="restoreUser">
                {{ restoring ? 'Восстановление…' : 'Восстановить' }}
            </button>
            <button v-else-if="user.id !== currentUserId" type="button"
                class="w-full rounded-xl bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700"
                @click="confirming = true">
                Удалить пользователя
            </button>
        </template>
    </div>

    <Teleport to="body">
        <ChatConfirmModal :show="confirming" title="Удалить пользователя?"
            :message="`${user?.display_name} потеряет доступ к чату. История сообщений сохранится.`"
            confirm-label="Удалить" :loading="deleting" @close="confirming = false" @confirm="deleteUser" />
        <ChatConfirmModal :show="confirmingAdminGrant" title="Назначить администратором?"
            :message="`${user?.display_name} получит доступ к управлению пользователями и сможет назначать других администраторов.`"
            confirm-label="Назначить" loading-label="Назначение…" :loading="grantingAdmin"
            @close="confirmingAdminGrant = false" @confirm="grantAdmin" />
    </Teleport>
</template>
