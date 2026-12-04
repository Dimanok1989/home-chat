<script setup>
import ChatSidebarMenuRow from './ChatSidebarMenuRow.vue';

defineEmits(['click']);
</script>

<template>
    <ChatSidebarMenuRow
        danger
        aria-label="Выйти"
        @click="$emit('click')"
    >
        <template #icon>
            <span class="flex h-6 w-6 shrink-0 items-center justify-center">
                <span class="app-icon fa-solid fa-right-from-bracket h-4 w-4 text-[1rem]" aria-hidden="true"></span>
            </span>
        </template>
        Выйти
    </ChatSidebarMenuRow>
</template>