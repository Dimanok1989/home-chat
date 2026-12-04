<script setup>
import { computed } from 'vue';
import { formatDateTime, formatTime } from '../../../utils/chatFormat';

const props = defineProps({
    createdAt: { type: String, required: true },
    editedAt: { type: String, default: null },
    isMine: { type: Boolean, default: false },
    readAt: { type: String, default: null },
    readByOthers: { type: Boolean, default: false },
    onImage: { type: Boolean, default: false },
});
const readLabel = computed(() => props.readAt ? `Прочитано ${formatDateTime(props.readAt)}` : 'Прочитано');
</script>

<template>
    <div class="flex items-center justify-end gap-0.5 whitespace-nowrap text-[11px] leading-none tabular-nums"
        :class="onImage ? 'pointer-events-none absolute right-1 bottom-1 rounded-full bg-black/50 px-1.5 py-1 text-white' : 'mt-1 text-dim dark:text-soft-sage'">
        <span v-if="editedAt" class="mr-1" :title="formatDateTime(editedAt)">изменено</span>
        <time :datetime="createdAt">{{ formatTime(createdAt) }}</time>
        <span v-if="isMine && readByOthers" class="inline-flex"
            :class="onImage ? 'text-white' : 'text-[#3d7848] dark:text-soft-sage'"
            :title="readLabel">
            <span class="sr-only">{{ readLabel }}</span>
            <span class="app-icon fa-solid fa-check h-3 w-3 text-[0.5625rem]" aria-hidden="true"></span>
        </span>
    </div>
</template>
