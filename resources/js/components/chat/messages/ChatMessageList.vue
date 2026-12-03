<script setup>
import { computed, ref } from 'vue';
import ChatDateSeparator from './ChatDateSeparator.vue';
import ChatMessage from './ChatMessage.vue';
import ChatSpinner from '../shared/ChatSpinner.vue';
import ChatUnreadSeparator from './ChatUnreadSeparator.vue';
import { shouldShowDateSeparator } from '../../../utils/chatFormat';

const props = defineProps({
    messages: {
        type: Array,
        default: () => [],
    },
    liveReadTimes: { type: Map, default: () => new Map() },
    lastReadMessageIdByOthers: { type: Number, default: 0 },
    showAvatars: { type: Boolean, default: true },
    loadingOlder: {
        type: Boolean,
        default: false,
    },
    loading: {
        type: Boolean,
        default: false,
    },
    highlightedMessageId: {
        type: Number,
        default: null,
    },
    firstUnreadMessageId: {
        type: Number,
        default: null,
    },
});

const emit = defineEmits(['scroll', 'openViewer', 'showContextMenu', 'scrollToMessage', 'startDirectFromAvatar']);

const messagesContainer = ref(null);

const displayMessages = computed(() => [...props.messages].reverse());

function originalIndex(displayIndex) {
    return props.messages.length - 1 - displayIndex;
}

defineExpose({
    messagesContainer,
});
</script>

<template>
    <div
        ref="messagesContainer"
        class="messages-scroll flex flex-1 flex-col-reverse gap-1.5 overflow-y-auto px-3 py-2 md:px-2"
        @scroll="emit('scroll')"
    >
        <p
            v-if="props.messages.length === 0 && !props.loading"
            class="text-center text-sm text-gray-500 dark:text-gray-400"
        >
            Сообщений пока нет. Напишите первым!
        </p>

        <template
            v-for="(message, displayIndex) in displayMessages"
            :key="message.id"
        >
            <ChatMessage
                :message="message"
                :read-by-others="message.is_mine && (Boolean(message.first_read_at) || message.id <= lastReadMessageIdByOthers)"
                :read-at="message.is_mine ? (message.first_read_at ?? liveReadTimes.get(Number(message.id))) : null"
                :show-avatars="showAvatars"
                :highlighted="highlightedMessageId === message.id"
                @open-viewer="emit('openViewer', $event)"
                @show-context-menu="(event, payload) => emit('showContextMenu', event, payload)"
                @scroll-to-message="emit('scrollToMessage', $event)"
                @start-direct-from-avatar="emit('startDirectFromAvatar', $event)"
            />

            <ChatUnreadSeparator
                v-if="firstUnreadMessageId && message.id === firstUnreadMessageId"
            />

            <ChatDateSeparator
                v-if="shouldShowDateSeparator(props.messages, originalIndex(displayIndex))"
                :date="message.created_at"
            />
        </template>

        <div
            v-if="loadingOlder"
            class="flex justify-center py-2"
        >
            <ChatSpinner size="sm" />
        </div>
    </div>
</template>

<style scoped>
.messages-scroll {
    scrollbar-width: none;
    -ms-overflow-style: none;
}

.messages-scroll::-webkit-scrollbar {
    display: none;
}
</style>
