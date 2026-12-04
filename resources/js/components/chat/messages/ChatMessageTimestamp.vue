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
        <span v-if="isMine && readByOthers" class="inline-flex text-[#3d7848] dark:text-soft-sage"
            :title="readLabel">
            <span class="sr-only">{{ readLabel }}</span>
            <span class="app-icon fa-solid fa-check h-3 w-3 text-[0.5625rem]" aria-hidden="true"></span>
        </span>
    </div>
</template>
