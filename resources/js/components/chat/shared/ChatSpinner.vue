<script setup>
defineProps({
    size: {
        type: String,
        default: 'md',
        validator: (value) => ['sm', 'md', 'lg'].includes(value),
    },
});

const sizeClasses = {
    sm: 'size-4 text-base',
    md: 'size-8 text-[2rem]',
    lg: 'size-12 text-[3rem]',
};
</script>

<template>
    <span
        class="app-icon fa-solid fa-circle-notch text-sage motion-safe:animate-spin dark:text-soft-sage"
        :class="sizeClasses[size]"
        role="status"
        aria-label="Загрузка"
    />
</template>
