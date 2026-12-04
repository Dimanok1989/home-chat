<script setup>
import { buildMessagePreview } from '../../../utils/chatFormat';
import ChatReplyQuoteBlock from './ChatReplyQuoteBlock.vue';

defineProps({
    message: {
        type: Object,
        required: true,
    },
});

defineEmits(['cancel']);
</script>

<template>
    <div class="mb-2 flex items-stretch gap-2">
        <ChatReplyQuoteBlock
            class="min-w-0 flex-1"
            compact
            :title="message.user_name"
            :subtitle="buildMessagePreview(message)"
            :is-mine="false"
        />

        <button
            type="button"
            class="flex h-8 w-8 shrink-0 items-center justify-center self-center rounded-full text-dim transition hover:bg-pale hover:text-ink dark:hover:bg-night-hover dark:hover:text-pale cursor-pointer"
            aria-label="Отменить ответ"
            @click="$emit('cancel')"
        >
            <span class="app-icon fa-solid fa-xmark h-4 w-4 text-[1rem]" aria-hidden="true"></span>
        </button>
    </div>
</template>
