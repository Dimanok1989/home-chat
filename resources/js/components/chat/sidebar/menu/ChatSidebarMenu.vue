<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import ChatSidebarMenuRow from './ChatSidebarMenuRow.vue';
import ChatSidebarMenuProfileItem from './ChatSidebarMenuProfileItem.vue';
import ChatSidebarMenuInviteItem from './ChatSidebarMenuInviteItem.vue';

defineProps({
    isAdmin: Boolean,
    avatarUrl: {
        type: String,
        default: null,
    },
    avatarName: {
        type: String,
        default: '',
    },
    avatarInitial: {
        type: String,
        default: null,
    },
});

const emit = defineEmits(['openProfile', 'openSettings', 'openInvite', 'openUsers']);

const menuOpen = ref(false);
const menuRef = ref(null);

function toggleMenu() {
    menuOpen.value = !menuOpen.value;
}

function closeMenu() {
    menuOpen.value = false;
}

function handleOpenProfile() {
    closeMenu();
    emit('openProfile');
}

function handleOpenSettings() {
    closeMenu();
    emit('openSettings');
}

function handleOpenInvite() {
    closeMenu();
    emit('openInvite');
}

function handleDocumentClick(event) {
    if (!menuRef.value?.contains(event.target)) {
        closeMenu();
    }
}

onMounted(() => {
    document.addEventListener('click', handleDocumentClick);
});

onUnmounted(() => {
    document.removeEventListener('click', handleDocumentClick);
});
</script>

<template>
    <div ref="menuRef" class="relative shrink-0">
        <button
            type="button"
            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-ink transition hover:bg-pale dark:text-pale dark:hover:bg-night-hover"
            aria-label="Меню"
            aria-haspopup="true"
            :aria-expanded="menuOpen"
            @click.stop="toggleMenu"
        >
            <span class="app-icon fa-solid fa-bars h-5 w-5 text-[1.25rem]" aria-hidden="true"></span>
        </button>

        <div
            v-if="menuOpen"
            class="absolute left-0 z-20 mt-1 w-48 py-1 rounded-2xl border border-line bg-card shadow-xl dark:border-night-line dark:bg-night-raised dark:shadow-night-raised"
        >
            <ChatSidebarMenuProfileItem
                :avatar-url="avatarUrl"
                :name="avatarName"
                :initial="avatarInitial"
                @click="handleOpenProfile"
            />
            <ChatSidebarMenuRow @click="handleOpenSettings">
                <template #icon>
                    <span class="grid size-6 shrink-0 place-items-center">
                        <span class="app-icon fa-solid fa-sliders size-4 text-[1rem]" aria-hidden="true"></span>
                    </span>
                </template>
                Настройки
            </ChatSidebarMenuRow>
            <ChatSidebarMenuRow v-if="isAdmin" @click="closeMenu(); emit('openUsers')">
                <template #icon>
                    <span class="grid size-6 shrink-0 place-items-center">
                        <span class="app-icon fa-solid fa-users size-4" aria-hidden="true"></span>
                    </span>
                </template>
                Пользователи
            </ChatSidebarMenuRow>
            <ChatSidebarMenuInviteItem @click="handleOpenInvite" />
        </div>
    </div>
</template>
