<script setup>
import { ref, watch } from 'vue';
import ChatUserAvatar from '../shared/ChatUserAvatar.vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    creating: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['close', 'create']);

const groupName = ref('');
const searchQuery = ref('');
const searchResults = ref([]);
const selectedUsers = ref([]);
const searching = ref(false);
let searchDebounceTimer = null;

watch(() => props.show, (visible) => {
    if (!visible) {
        resetForm();
    }
});

function resetForm() {
    groupName.value = '';
    searchQuery.value = '';
    searchResults.value = [];
    selectedUsers.value = [];
    searching.value = false;
}

function isSelected(userId) {
    return selectedUsers.value.some((user) => user.id === userId);
}

function toggleUser(user) {
    if (isSelected(user.id)) {
        selectedUsers.value = selectedUsers.value.filter((item) => item.id !== user.id);
        return;
    }

    selectedUsers.value = [...selectedUsers.value, user];
}

function removeUser(userId) {
    selectedUsers.value = selectedUsers.value.filter((item) => item.id !== userId);
}

async function performSearch(query) {
    const trimmed = query.trim();

    if (!trimmed) {
        searchResults.value = [];
        searching.value = false;
        return;
    }

    searching.value = true;

    try {
        const params = new URLSearchParams({ q: trimmed });
        const response = await fetch(`/api/users/search?${params}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error('Не удалось выполнить поиск');
        }

        const data = await response.json();
        searchResults.value = data.users ?? [];
    } catch {
        searchResults.value = [];
    } finally {
        searching.value = false;
    }
}

watch(searchQuery, (value) => {
    clearTimeout(searchDebounceTimer);

    if (!value.trim()) {
        searchResults.value = [];
        searching.value = false;
        return;
    }

    searching.value = true;
    searchDebounceTimer = setTimeout(() => {
        performSearch(value);
    }, 300);
});

function handleSubmit() {
    const name = groupName.value.trim();

    if (!name || selectedUsers.value.length === 0 || props.creating) {
        return;
    }

    emit('create', {
        name,
        userIds: selectedUsers.value.map((user) => user.id),
    });
}
</script>

<template>
    <div
        v-if="show"
        class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 dark:bg-black/70 p-4"
    >
        <div
            class="flex max-h-[90vh] w-full max-w-lg flex-col rounded-2xl bg-card shadow-xl dark:bg-night-raised dark:shadow-night-raised"
            role="dialog"
            aria-modal="true"
        >
            <div class="border-b border-line p-5 dark:border-night-line">
                <h3 class="text-lg font-semibold text-ink dark:text-canvas">
                    Новая группа
                </h3>
            </div>

            <div class="flex-1 space-y-4 overflow-y-auto p-5">
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink dark:text-pale">
                        Название группы
                    </label>
                    <input
                        v-model="groupName"
                        type="text"
                        maxlength="100"
                        placeholder="Например, Команда проекта"
                        class="w-full rounded-lg border border-soft-sage bg-card px-3 py-2 text-sm outline-none focus:border-sage focus:ring-1 focus:ring-sage dark:border-night-line dark:bg-night-inset dark:text-canvas"
                    />
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-ink dark:text-pale">
                        Участники
                    </label>

                    <div v-if="selectedUsers.length > 0" class="mb-2 flex flex-wrap gap-2">
                        <span
                            v-for="user in selectedUsers"
                            :key="user.id"
                            class="inline-flex items-center gap-1 rounded-full bg-pale py-1 pl-1 pr-2 text-xs text-primary dark:bg-ink/50 dark:text-pale"
                        >
                            <ChatUserAvatar
                                :avatar-url="user.avatar_url"
                                :name="user.name"
                                :initial="user.initial"
                                size="xxs"
                                aria-hidden="true"
                            />
                            {{ user.name }}
                            <button
                                type="button"
                                class="inline-grid size-5 place-items-center rounded-full hover:bg-soft-sage dark:hover:bg-night-hover"
                                :aria-label="`Убрать ${user.name}`"
                                :disabled="creating"
                                @click="removeUser(user.id)"
                            >
                                <span class="fa-solid fa-xmark" aria-hidden="true"></span>
                            </button>
                        </span>
                    </div>

                    <input
                        v-model="searchQuery"
                        type="search"
                        placeholder="Поиск пользователей"
                        class="w-full rounded-lg border border-soft-sage bg-card px-3 py-2 text-sm outline-none focus:border-sage focus:ring-1 focus:ring-sage dark:border-night-line dark:bg-night-inset dark:text-canvas"
                    />

                    <p v-if="searching" class="mt-2 text-sm text-dim dark:text-soft-sage">
                        Поиск...
                    </p>

                    <ul v-else-if="searchResults.length > 0" class="mt-2 max-h-40 overflow-y-auto rounded-lg border border-line dark:border-night-line">
                        <li
                            v-for="user in searchResults"
                            :key="user.id"
                        >
                            <button
                                type="button"
                                class="flex w-full items-center justify-between px-3 py-2 text-left text-sm hover:bg-canvas dark:hover:bg-night-hover"
                                :disabled="creating"
                                @click="toggleUser(user)"
                            >
                                <span class="flex items-center gap-3">
                                    <ChatUserAvatar
                                        :avatar-url="user.avatar_url"
                                        :name="user.name"
                                        :initial="user.initial"
                                        size="xs"
                                    />
                                    <span class="block font-medium">{{ user.name }}</span>
                                </span>
                                <span
                                    class="text-xs font-semibold"
                                    :class="isSelected(user.id) ? 'text-primary' : 'text-dim'"
                                >
                                    {{ isSelected(user.id) ? 'Выбран' : 'Добавить' }}
                                </span>
                            </button>
                        </li>
                    </ul>
                </div>

                <p v-if="error" class="text-sm text-primary dark:text-soft-sage">
                    {{ error }}
                </p>
            </div>

            <div class="flex justify-end gap-3 border-t border-line p-5 dark:border-night-line">
                <button
                    type="button"
                    :disabled="creating"
                    class="rounded-xl border border-soft-sage px-4 py-2 text-sm font-medium text-ink hover:bg-canvas disabled:opacity-50 dark:border-night-line dark:text-pale dark:hover:bg-night-hover"
                    @click="emit('close')"
                >
                    Отмена
                </button>
                <button
                    type="button"
                    :disabled="creating || !groupName.trim() || selectedUsers.length === 0"
                    class="rounded-xl primary-button px-4 py-2 text-sm font-medium"
                    @click="handleSubmit"
                >
                    {{ creating ? 'Создание...' : 'Создать' }}
                </button>
            </div>
        </div>
    </div>
</template>
