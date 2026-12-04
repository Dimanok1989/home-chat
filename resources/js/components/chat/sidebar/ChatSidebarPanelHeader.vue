<script setup>
defineProps({
    title: { type: String, required: true },
});

const emit = defineEmits(['back']);
</script>

<template>
    <div class="flex items-center gap-2 border-b border-line px-3 py-2 dark:border-night-line">
        <button
            type="button"
            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-ink hover:bg-pale dark:text-pale dark:hover:bg-night-hover"
            aria-label="Назад к чатам"
            @click="emit('back')"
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
                <path d="M19 12H5" />
                <path d="M12 19l-7-7 7-7" />
            </svg>
        </button>
        <h2 class="text-sm font-semibold">{{ title }}</h2>
    </div>
</template>
