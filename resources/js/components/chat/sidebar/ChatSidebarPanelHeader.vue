<script setup>
defineProps({
    backLabel: { type: String, default: 'Назад к чатам' },
    title: { type: String, required: true },
});

const emit = defineEmits(['back']);
</script>

<template>
    <div class="flex items-center gap-2 border-b border-line px-3 py-2 dark:border-night-line">
        <button
            type="button"
            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-ink hover:bg-pale dark:text-pale dark:hover:bg-night-hover"
            :aria-label="backLabel"
            @click="emit('back')"
        >
            <span class="app-icon fa-solid fa-arrow-left h-5 w-5 text-[1.25rem]" aria-hidden="true"></span>
        </button>
        <h2 class="text-sm font-semibold">{{ title }}</h2>
    </div>
</template>
