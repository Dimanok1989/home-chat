<script setup>
import { computed } from 'vue';
import { formatDateTime, formatTime } from '../../../utils/chatFormat';

const props = defineProps({
    createdAt: { type: String, required: true },
    readAt: { type: String, default: null },
    readByOthers: { type: Boolean, default: false },
});
const readLabel = computed(() => props.readAt ? `Прочитано ${formatDateTime(props.readAt)}` : 'Прочитано');
</script>

<template>
    <div class="mt-1 flex items-center justify-end gap-1 whitespace-nowrap text-[11px] leading-none tabular-nums text-slate-500 dark:text-slate-400">
        <time :datetime="createdAt">{{ formatTime(createdAt) }}</time>
        <span v-if="readByOthers" class="inline-flex text-teal-700 dark:text-teal-300" :title="readLabel">
            <span class="sr-only">{{ readLabel }}</span>
            <svg aria-hidden="true" class="size-3.5" viewBox="0 0 16 16" fill="none"
                stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="m1 8 3 3 6-6m-2 6 6-6" />
            </svg>
        </span>
    </div>
</template>
