<script setup>
import ChatSidebarMenuRow from './ChatSidebarMenuRow.vue';

defineProps({
    isDark: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['click']);
</script>

<template>
    <ChatSidebarMenuRow
        :aria-label="isDark ? 'Включить светлую тему' : 'Включить тёмную тему'"
        @click="$emit('click')"
    >
        <template #icon>
            <span class="flex h-6 w-6 shrink-0 items-center justify-center text-ink dark:text-pale">
                <span v-if="isDark" class="app-icon fa-solid fa-sun h-4 w-4 text-[1rem]" aria-hidden="true"></span>
                <span v-else class="app-icon fa-solid fa-moon h-4 w-4 text-[1rem]" aria-hidden="true"></span>
            </span>
        </template>
        {{ isDark ? 'Светлая тема' : 'Тёмная тема' }}
    </ChatSidebarMenuRow>
</template>
