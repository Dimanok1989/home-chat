<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { formatTime } from '../../../utils/chatFormat';
import ChatEditProfileModal from './ChatEditProfileModal.vue';
import ChatSidebarMenu from './menu/ChatSidebarMenu.vue';
import ChatSidebarProfile from './ChatSidebarProfile.vue';
import { useTheme } from '../../../composables/useTheme';
import ChatSidebarSettings from './ChatSidebarSettings.vue';
import ChatUserAvatar from '../shared/ChatUserAvatar.vue';
import ChatLinkifiedText from '../shared/ChatLinkifiedText.vue';

const props = defineProps({
    rooms: {
        type: Array,
        default: () => [],
    },
    activeRoomId: {
        type: Number,
        default: null,
    },
    roomOnline: {
        type: Object,
        default: () => ({}),
    },
    incomingCall: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['selectRoom', 'startDirect', 'openCreateGroup', 'showRoomContextMenu', 'acceptIncomingCall', 'dismissIncomingCall']);


const { themeMode, setThemeMode } = useTheme();
const savingTheme = ref(false);
const themeError = ref('');

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
const fallbackUserName = document.querySelector('meta[name="user-name"]')?.getAttribute('content') ?? '';

const menuAvatar = computed(() => ({
    avatarUrl: profile.value?.avatar_url ?? null,
    name: profile.value?.display_name || fallbackUserName,
    initial: profile.value?.initial ?? null,
}));

const searchQuery = ref('');
const searchResults = ref([]);
const searching = ref(false);
let searchDebounceTimer = null;

const sidebarView = ref('chats');
const profile = ref(null);
const profileLoading = ref(false);
const profileError = ref('');
const showEditProfileModal = ref(false);
const savingProfile = ref(false);
const editProfileError = ref('');

const roomFilters = [
    { id: 'all', label: 'Все' },
    { id: 'direct', label: 'Личные' },
    { id: 'group', label: 'Групповые' },
];
const roomFilter = ref('all');

const filteredRooms = computed(() => {
    const query = searchQuery.value.trim().toLocaleLowerCase();

    return props.rooms.filter((room) => {
        const type = room.type === 'direct' ? 'direct' : 'group';

        return (roomFilter.value === 'all' || roomFilter.value === type)
            && room.title.toLocaleLowerCase().includes(query);
    });
});

const hasSearch = computed(() => searchQuery.value.trim().length > 0);
const showSearchResults = computed(() => hasSearch.value && roomFilter.value !== 'group');

function formatUnreadCount(count) {
    if (count > 9) {
        return '9+';
    }

    return String(count);
}

const roomDateFormatter = new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'short' });

function formatRoomTime(value) {
    const date = new Date(value);

    return date.toDateString() === new Date().toDateString()
        ? formatTime(value)
        : roomDateFormatter.format(date);
}

function formatRoomPreview(room) {
    const lastMessage = room.last_message;

    if (!lastMessage?.preview) {
        return 'Нет сообщений';
    }

    if (room.type === 'global' || room.type === 'group') {
        const author = lastMessage.user_name ? `${lastMessage.user_name}: ` : '';

        return `${author}${lastMessage.preview}`;
    }

    return lastMessage.preview;
}

function roomAvatar(room) {
    if (room.type === 'direct' && room.peer) {
        return {
            avatarUrl: room.peer.avatar_url,
            name: room.peer.display_name,
            initial: room.peer.initial,
            online: Boolean(props.roomOnline[room.id]),
        };
    }

    return {
        avatarUrl: room.avatar_url,
        name: room.title,
        initial: null,
        online: false,
    };
}

function isEmptyRoomPreview(room) {
    return !room.last_message?.preview;
}

async function performSearch(query, signal) {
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
            signal,
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error('Не удалось выполнить поиск');
        }

        const data = await response.json();
        if (!signal.aborted) searchResults.value = data.users ?? [];
    } catch {
        if (!signal.aborted) searchResults.value = [];
    } finally {
        if (!signal.aborted) searching.value = false;
    }
}

watch(searchQuery, (value, _, onCleanup) => {
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    clearTimeout(searchDebounceTimer);

    if (!value.trim()) {
        searchResults.value = [];
        searching.value = false;
        return;
    }

    searching.value = true;
    searchDebounceTimer = setTimeout(() => {
        performSearch(value, controller.signal);
    }, 300);
});

function handleUserClick(user) {
    searchQuery.value = '';
    searchResults.value = [];
    emit('startDirect', user);
}

function handleRoomClick(roomId) {
    emit('selectRoom', roomId);
}

function onRoomKeydown(event, roomId) {
    if (event.target.closest('a')) {
        return;
    }

    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        handleRoomClick(roomId);
    }
}

function handleRoomContextMenu(event, room) {
    if (room.type !== 'direct') {
        return;
    }

    emit('showRoomContextMenu', event, room);
}

function openSettings() {
    sidebarView.value = 'settings';
}

async function saveThemeMode(event) {
    const select = event.target;
    savingTheme.value = true;
    themeError.value = '';

    try {
        const response = await fetch('/api/settings', {
            method: 'PATCH',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ theme_mode: select.value }),
        });

        if (!response.ok) {
            throw new Error();
        }

        const data = await response.json();
        setThemeMode(data.theme_mode);
    } catch {
        select.value = themeMode.value;
        themeError.value = 'Не удалось сохранить режим';
    } finally {
        savingTheme.value = false;
    }
}

async function loadProfile({ showLoading = false } = {}) {
    if (showLoading) {
        profileLoading.value = true;
    }
    profileError.value = '';

    try {
        const response = await fetch('/api/profile', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error('Не удалось загрузить профиль');
        }

        const data = await response.json();
        profile.value = data.profile;
    } catch (err) {
        if (showLoading) {
            profileError.value = err.message ?? 'Не удалось загрузить профиль';
        }
    } finally {
        if (showLoading) {
            profileLoading.value = false;
        }
    }
}

async function openProfile() {
    sidebarView.value = 'profile';

    if (!profile.value) {
        await loadProfile({ showLoading: true });
    }
}

function backToChats() {
    sidebarView.value = 'chats';
}

function openEditProfile() {
    editProfileError.value = '';
    showEditProfileModal.value = true;
}

function closeEditProfile() {
    if (savingProfile.value) {
        return;
    }

    showEditProfileModal.value = false;
    editProfileError.value = '';
}

async function resizeProfileAvatar(file) {
    try {
        const image = await createImageBitmap(file);
        const canvas = document.createElement('canvas');

        try {
            const scale = Math.min(1, 512 / Math.max(image.width, image.height));
            canvas.width = Math.max(1, Math.round(image.width * scale));
            canvas.height = Math.max(1, Math.round(image.height * scale));
            const context = canvas.getContext('2d', { alpha: false });
            context.fillStyle = '#fff';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.imageSmoothingQuality = 'high';
            context.drawImage(image, 0, 0, canvas.width, canvas.height);
        } finally {
            image.close();
        }

        const avatar = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));
        if (avatar?.type === 'image/jpeg') {
            return avatar;
        }
    } catch {
        // Show the same message for decoding and encoding errors.
    }

    throw new Error('Не удалось обработать фото. Выберите другое изображение.');
}

async function saveProfile({ name, avatar, remove_avatar }) {
    savingProfile.value = true;
    editProfileError.value = '';

    try {
        const formData = new FormData();
        formData.append('name', name);

        if (avatar) {
            formData.append('avatar', await resizeProfileAvatar(avatar), 'avatar.jpg');
        }

        if (remove_avatar) {
            formData.append('remove_avatar', '1');
        }

        const response = await fetch('/api/profile', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            credentials: 'same-origin',
            body: formData,
        });

        if (response.status === 413) {
            throw new Error('Размер запроса превышает лимит сервера.');
        }

        if (!response.ok) {
            const data = await response.json().catch(() => ({}));
            const validationError = data.errors
                ? Object.values(data.errors).flat().join(' ')
                : null;
            throw new Error(validationError ?? data.message ?? 'Не удалось сохранить профиль');
        }

        const data = await response.json();
        profile.value = data.profile;
        showEditProfileModal.value = false;
    } catch (err) {
        editProfileError.value = err.message ?? 'Не удалось сохранить профиль';
    } finally {
        savingProfile.value = false;
    }
}

async function logout() {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '/logout';

    const tokenInput = document.createElement('input');
    tokenInput.type = 'hidden';
    tokenInput.name = '_token';
    tokenInput.value = csrfToken;
    form.appendChild(tokenInput);

    document.body.appendChild(form);
    form.submit();
}

onMounted(() => {
    void loadProfile();
});

onUnmounted(() => {
    clearTimeout(searchDebounceTimer);
});
</script>

<template>
    <aside class="flex h-full w-full shrink-0 flex-col bg-card dark:bg-night-panel md:w-72 md:rounded-2xl md:shadow-sm dark:md:ring-1 dark:md:ring-night-line lg:w-80 2xl:w-92">
        <slot />

        <!-- Incoming call notification banner -->
        <div
            v-if="incomingCall"
            class="animate-slide-down border-b border-line bg-surface p-3 dark:border-night-line dark:bg-night-raised"
        >
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-sage text-sm font-bold text-card">
                    {{ incomingCall.peer?.initial ?? '?' }}
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold text-primary dark:text-pale">
                        Входящий звонок
                    </p>
                    <p class="truncate text-xs text-primary dark:text-pale">
                        {{ incomingCall.peer?.display_name ?? 'Пользователь' }}
                    </p>
                </div>
                <div class="flex shrink-0 gap-2">
                    <button
                        type="button"
                        class="flex h-9 w-9 items-center justify-center rounded-full bg-sage text-card shadow transition hover:bg-primary active:scale-95"
                        aria-label="Принять звонок"
                        title="Принять"
                        @click="emit('acceptIncomingCall')"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="h-5 w-5"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z" />
                        </svg>
                    </button>
                    <button
                        type="button"
                        class="flex h-9 w-9 items-center justify-center rounded-full bg-red-500 text-white shadow transition hover:bg-red-600 active:scale-95 active:bg-red-700"
                        aria-label="Отклонить звонок"
                        title="Отклонить"
                        @click="emit('dismissIncomingCall')"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="h-5 w-5"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="M18 6 6 18" />
                            <path d="m6 6 12 12" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <div v-if="sidebarView === 'chats'" class="border-b border-line p-3 dark:border-night-line">
            <div class="flex items-center gap-2">
                <ChatSidebarMenu
                    :avatar-url="menuAvatar.avatarUrl"
                    :avatar-name="menuAvatar.name"
                    :avatar-initial="menuAvatar.initial"
                    @open-profile="openProfile"
                    @open-settings="openSettings"
                    @logout="logout"
                />

                <label class="flex min-w-0 flex-1 items-center gap-2 rounded-full bg-surface px-3 text-dim focus-within:ring-2 focus-within:ring-sage dark:bg-night-inset dark:text-soft-sage">
                    <svg aria-hidden="true" class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="6" /><path d="m16 16 4 4" />
                    </svg>
                    <input v-model="searchQuery" type="search" aria-label="Поиск чатов и людей"
                        placeholder="Поиск" class="min-w-0 flex-1 py-2.5 text-sm text-ink outline-none dark:text-canvas" />
                </label>
                <button
                    type="button"
                    class="grid size-9 shrink-0 place-items-center rounded-full bg-primary text-card transition hover:bg-primary dark:bg-night-selected dark:hover:bg-night-hover"
                    aria-label="Новая группа" title="Новая группа"
                    @click="emit('openCreateGroup')"
                >
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 5v14M5 12h14" />
                    </svg>
                </button>
            </div>

            <div class="mt-3 flex gap-1 rounded-xl bg-surface p-1 dark:bg-night-inset" role="group" aria-label="Фильтр чатов">
                <button v-for="filter in roomFilters" :key="filter.id" type="button"
                    :aria-pressed="roomFilter === filter.id" @click="roomFilter = filter.id"
                    class="min-w-0 flex-1 rounded-lg px-1 py-1.5 text-sm font-semibold text-ink hover:text-primary aria-pressed:bg-card aria-pressed:text-primary aria-pressed:shadow-xs dark:text-pale dark:hover:bg-night-hover dark:aria-pressed:bg-night-selected dark:aria-pressed:text-pale">
                    {{ filter.label }}
                </button>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto">
            <ChatSidebarProfile
                v-if="sidebarView === 'profile'"
                :profile="profile"
                :loading="profileLoading"
                :error="profileError"
                @back="backToChats"
                @logout="logout"
                @edit="openEditProfile"
            />

            <ChatSidebarSettings
                v-else-if="sidebarView === 'settings'"
                :theme-mode="themeMode"
                :saving="savingTheme"
                :error="themeError"
                @back="backToChats"
                @change-mode="saveThemeMode"
            />

            <template v-else>
                <div class="p-2">
                    <!-- Search results -->
                    <template v-if="showSearchResults">
                        <p class="px-2 py-1 text-xs font-semibold uppercase tracking-wide text-dim dark:text-soft-sage">
                            Пользователи
                        </p>

                        <p v-if="searching" class="px-3 py-2 text-sm text-dim dark:text-soft-sage">
                            Поиск...
                        </p>

                        <ul v-else-if="searchResults.length > 0">
                            <li
                                v-for="user in searchResults"
                                :key="user.id"
                                class="mb-1"
                            >
                                <button
                                    type="button"
                                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left hover:bg-pale dark:hover:bg-night-hover"
                                    @click="handleUserClick(user)"
                                >
                                    <ChatUserAvatar
                                        :avatar-url="user.avatar_url"
                                        :name="user.name"
                                        :initial="user.initial"
                                        size="sm"
                                    />
                                    <span class="block truncate text-sm font-medium">{{ user.name }}</span>
                                </button>
                            </li>
                        </ul>

                        <p v-else class="px-3 py-2 text-sm text-dim dark:text-soft-sage">
                            Никого не найдено
                        </p>
                    </template>

                    <p v-if="showSearchResults" class="px-3 py-2 text-xs font-semibold uppercase tracking-wide text-dim dark:text-soft-sage">
                        Чаты
                    </p>
                    <ul>
                        <li
                            v-for="room in filteredRooms"
                            :key="room.id"
                            class="mb-1"
                        >
                            <div
                                role="button"
                                tabindex="0"
                                :aria-current="room.id === activeRoomId ? 'true' : undefined"
                                class="flex w-full items-start gap-3 rounded-xl px-3 py-2.5 text-left transition-colors"
                                :class="[
                                    room.id === activeRoomId
                                        ? 'bg-surface ring-1 ring-inset ring-line dark:bg-night-selected dark:ring-night-line'
                                        : 'hover:bg-pale dark:hover:bg-night-hover',
                                    'cursor-context-menu',
                                ]"
                                @click="handleRoomClick(room.id)"
                                @keydown="onRoomKeydown($event, room.id)"
                                @contextmenu.prevent="handleRoomContextMenu($event, room)"
                            >
                                <ChatUserAvatar
                                    :avatar-url="roomAvatar(room).avatarUrl"
                                    :name="roomAvatar(room).name"
                                    :initial="roomAvatar(room).initial"
                                    :online="roomAvatar(room).online"
                                    size="md"
                                />
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold">{{ room.title }}</span>
                                    <span
                                        class="mt-0.5 block truncate text-[13px]"
                                        :class="isEmptyRoomPreview(room)
                                            ? 'italic text-dim/50 dark:text-soft-sage'
                                            : 'text-dim dark:text-soft-sage'"
                                    >
                                        <ChatLinkifiedText :text="formatRoomPreview(room)" />
                                    </span>
                                </span>
                                <span class="flex shrink-0 flex-col items-end gap-1">
                                    <time v-if="room.last_message_at" :datetime="room.last_message_at"
                                        class="text-[11px] text-dim tabular-nums dark:text-soft-sage">
                                        {{ formatRoomTime(room.last_message_at) }}
                                    </time>
                                    <span v-if="room.unread_count > 0"
                                        class="flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1.5 text-xs font-semibold text-card dark:bg-primary"
                                        :aria-label="`${room.unread_count} непрочитанных`">
                                        {{ formatUnreadCount(room.unread_count) }}
                                    </span>
                                </span>
                            </div>
                        </li>
                    </ul>

                    <p v-if="filteredRooms.length === 0" class="px-3 py-2 text-sm text-dim dark:text-soft-sage">
                        {{ hasSearch ? 'Чаты не найдены' : 'Нет чатов' }}
                    </p>
                </div>
            </template>
        </div>

        <Teleport to="body">
            <ChatEditProfileModal
                :show="showEditProfileModal"
                :profile="profile"
                :saving="savingProfile"
                :error="editProfileError"
                @close="closeEditProfile"
                @save="saveProfile"
            />
        </Teleport>
    </aside>
</template>
