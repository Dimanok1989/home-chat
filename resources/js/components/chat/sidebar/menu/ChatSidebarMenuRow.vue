<script setup>
defineProps({
    danger: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['click']);
</script>

<template>
    <div class="px-1">
        <button
            type="button"
            class="flex w-full items-center gap-2 rounded-2xl px-3 py-2 text-sm font-bold"
            :class="danger
                ? 'text-red-600 hover:bg-red-50 active:bg-red-100 dark:text-red-400 dark:hover:bg-red-900/50 dark:active:bg-red-900/65'
                : 'text-ink hover:bg-pale dark:text-pale dark:hover:bg-night-hover'"
            @click="$emit('click')"
        >
            <slot name="icon" />
            <slot />
        </button>
    </div>
</template>
