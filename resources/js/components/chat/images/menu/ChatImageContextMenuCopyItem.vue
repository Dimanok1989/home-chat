<script setup>
import ChatSidebarMenuRow from '../../sidebar/menu/ChatSidebarMenuRow.vue';

defineEmits(['click']);
</script>

<template>
    <ChatSidebarMenuRow @click="$emit('click')">
        <template #icon>
            <span class="flex h-6 w-6 shrink-0 items-center justify-center text-ink dark:text-pale">
                <span class="app-icon fa-solid fa-copy h-4 w-4 text-[1rem]" aria-hidden="true"></span>
            </span>
        </template>
        Копировать изображение
    </ChatSidebarMenuRow>
</template>
