<script setup>
import { formatDate } from '../../../utils/chatFormat';

defineProps({
    date: {
        type: String,
        required: true,
    },
});
</script>

<template>
    <div class="flex justify-center py-1">
        <span
            class="rounded-full bg-emerald-950/65 px-3 py-1 text-xs font-semibold text-white dark:bg-emerald-950"
        >
            {{ formatDate(date) }}
        </span>
    </div>
</template>
