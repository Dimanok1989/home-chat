<script setup>
defineProps({
    visible: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <div
        v-if="visible"
        class="pointer-events-none absolute inset-0 z-20 flex items-center justify-center bg-pale/60 backdrop-blur-[1px] dark:from-ink/30 dark:via-ink/40 dark:to-ink/30"
    >
        <p class="rounded-xl bg-card/90 px-6 py-3 text-sm font-medium text-primary shadow-sm dark:bg-ink/90 dark:text-pale">
            Перетащите файлы сюда
        </p>
    </div>
</template>
