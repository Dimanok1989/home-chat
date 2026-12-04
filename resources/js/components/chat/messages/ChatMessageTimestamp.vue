<script setup>
import { computed } from 'vue';
import { formatDateTime, formatTime } from '../../../utils/chatFormat';

const props = defineProps({
    createdAt: { type: String, required: true },
    isMine: { type: Boolean, default: false },
    readAt: { type: String, default: null },
    readByOthers: { type: Boolean, default: false },
});
const readLabel = computed(() => props.readAt ? `Прочитано ${formatDateTime(props.readAt)}` : 'Прочитано');
</script>

<template>
    <div class="mt-1 flex items-center justify-end gap-0.5 whitespace-nowrap text-[11px] leading-none tabular-nums text-dim dark:text-soft-sage">
        <time :datetime="createdAt">{{ formatTime(createdAt) }}</time>
        <span v-if="isMine" class="inline-flex text-[#3d7848] dark:text-soft-sage"
            :title="readByOthers ? readLabel : 'Отправлено'">
            <span class="sr-only">{{ readByOthers ? readLabel : 'Отправлено' }}</span>
            <svg aria-hidden="true" class="h-3 w-4" viewBox="0 0 16 12" fill="none"
                stroke="currentColor" stroke-width="1.15" stroke-linecap="round" stroke-linejoin="round">
                <path d="m1 7 3 3 6.5-7" />
                <path v-if="readByOthers" d="m7.5 9.5.5.5 6.5-7" />
            </svg>
        </span>
    </div>
</template>
