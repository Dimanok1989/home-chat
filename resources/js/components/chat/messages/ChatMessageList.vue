<script setup>
import { computed, ref } from 'vue';
import ChatDateSeparator from './ChatDateSeparator.vue';
import ChatMessage from './ChatMessage.vue';
import ChatSpinner from '../shared/ChatSpinner.vue';
import ChatUnreadSeparator from './ChatUnreadSeparator.vue';
import { isCallMessage, isSystemMessage, shouldShowDateSeparator } from '../../../utils/chatFormat';

const props = defineProps({
    messages: {
        type: Array,
        default: () => [],
    },
    liveReadTimes: { type: Map, default: () => new Map() },
    lastReadMessageIdByOthers: { type: Number, default: 0 },
    canDeleteSystemMessages: { type: Boolean, default: false },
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

const displayMessages = computed(() => {
    let continuesGroup = false;
    return props.messages.map((message, index) => {
        const startsDate = shouldShowDateSeparator(props.messages, index);
        const startsUnread = message.id === props.firstUnreadMessageId;
        const groupedWithPrevious = continuesGroup && !startsDate && !startsUnread;
        continuesGroup = canGroup(message, props.messages[index + 1]);
        return { message, startsDate, startsUnread, groupedWithPrevious };
    }).map((row, index, rows) => ({
        ...row,
        endsGroup: !rows[index + 1]?.groupedWithPrevious,
    })).reverse();
});

function canGroup(message, next) {
    if (!next || message.user_id == null || message.user_id !== next.user_id
        || isSystemMessage(message) || isSystemMessage(next)
        || isCallMessage(message) || isCallMessage(next)) {
        return false;
    }

    const elapsed = Date.parse(next.created_at) - Date.parse(message.created_at);
    return elapsed >= 0 && elapsed < 60_000;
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
            class="chat-wallpaper-hint self-center"
        >
            Сообщений пока нет. Напишите первым!
        </p>

        <template
            v-for="{ message, startsDate, startsUnread, groupedWithPrevious, endsGroup } in displayMessages"
            :key="message.id"
        >
            <ChatMessage
                :message="message"
                :read-by-others="message.is_mine && (Boolean(message.first_read_at) || message.id <= lastReadMessageIdByOthers)"
                :read-at="message.is_mine ? (message.first_read_at ?? liveReadTimes.get(Number(message.id))) : null"
                :show-avatars="showAvatars"
                :can-delete-system-messages="canDeleteSystemMessages"
                :class="{ 'message-group-continuation': groupedWithPrevious }"
                :ends-group="endsGroup"
                :highlighted="highlightedMessageId === message.id"
                @open-viewer="emit('openViewer', $event)"
                @show-context-menu="(event, payload) => emit('showContextMenu', event, payload)"
                @scroll-to-message="emit('scrollToMessage', $event)"
                @start-direct-from-avatar="emit('startDirectFromAvatar', $event)"
            />

            <ChatUnreadSeparator
                v-if="startsUnread"
            />

            <ChatDateSeparator
                v-if="startsDate"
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

.message-group-continuation {
    margin-top: -4px;
}
</style>
