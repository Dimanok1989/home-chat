<script setup>
import { computed, ref } from 'vue';
import { formatDateTime, isSystemMessage, isCallMessage, parseCallMessage, parseRegistrationMessage } from '../../../utils/chatFormat';
import ChatMessageReplyQuote from './ChatMessageReplyQuote.vue';
import ChatUserAvatar from '../shared/ChatUserAvatar.vue';
import ChatLinkifiedText from '../shared/ChatLinkifiedText.vue';
import ChatLinkPreview from './ChatLinkPreview.vue';
import ChatMessageAttachments from './ChatMessageAttachments.vue';
import ChatMessageTimestamp from './ChatMessageTimestamp.vue';

const props = defineProps({
    message: {
        type: Object,
        required: true,
    },
    readAt: { type: String, default: null },
    readByOthers: { type: Boolean, default: false },
    showAvatars: { type: Boolean, default: true },
    endsGroup: { type: Boolean, default: true },
    highlighted: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['openViewer', 'showContextMenu', 'scrollToMessage', 'startDirectFromAvatar']);

const avatarMenuOpen = ref(false);
const avatarMenuX = ref(0);
const avatarMenuY = ref(0);

const regUserMenuOpen = ref(false);
const regUserMenuX = ref(0);
const regUserMenuY = ref(0);

const callInfo = computed(() => parseCallMessage(props.message));

const regUser = computed(() => {
    if (!isSystemMessage(props.message)) return null;
    return parseRegistrationMessage(props.message.body);
});

function messageCanShowContextMenu(msg) {
    return !isSystemMessage(msg) && !isCallMessage(msg);
}

function handleImageClick(attachment) {
    emit('openViewer', attachment);
}

function handleImageContextMenu(event, attachment) {
    event.stopPropagation();
    emit('showContextMenu', event, {
        message: props.message,
        image: attachment,
    });
}

function handleMessageContextMenu(event) {
    if (!messageCanShowContextMenu(props.message)) {
        return;
    }

    emit('showContextMenu', event, {
        message: props.message,
    });
}

function handleAvatarClick(event) {
    event.stopPropagation();
    avatarMenuX.value = event.clientX;
    avatarMenuY.value = event.clientY;
    avatarMenuOpen.value = true;
}

function closeAvatarMenu() {
    avatarMenuOpen.value = false;
}

function handleStartDirect() {
    avatarMenuOpen.value = false;
    emit('startDirectFromAvatar', {
        id: props.message.user_id,
        display_name: props.message.user_name,
        avatar_url: props.message.user_avatar_url,
        initial: props.message.user_initial,
    });
}

function handleRegUserNameClick(event) {
    if (!regUser.value) return;
    event.stopPropagation();
    regUserMenuX.value = event.clientX;
    regUserMenuY.value = event.clientY;
    regUserMenuOpen.value = true;
}

function closeRegUserMenu() {
    regUserMenuOpen.value = false;
}

function handleStartDirectToRegUser() {
    if (!regUser.value) return;
    regUserMenuOpen.value = false;
    emit('startDirectFromAvatar', {
        id: regUser.value.id,
        display_name: regUser.value.name,
        avatar_url: null,
        initial: regUser.value.name ? regUser.value.name.charAt(0).toUpperCase() : '?',
    });
}
</script>

<template>
    <div
        class="flex"
        :class="isSystemMessage(message)
            ? 'justify-center'
            : (message.is_mine ? 'justify-end' : 'justify-start')"
        :data-message-id="message.id"
    >
        <div
            v-if="isSystemMessage(message)"
            :title="formatDateTime(message.created_at)"
            class="max-w-[85%] cursor-default rounded-3xl bg-surface/65 px-5 py-3 text-center text-sm text-ink dark:bg-night-panel dark:text-pale"
        >
            <ChatMessageAttachments
                v-if="message.attachments?.length"
                :attachments="message.attachments"
                @open-viewer="handleImageClick"
                @image-context-menu="handleImageContextMenu"
            />

            <p
                v-if="message.body && !regUser"
                class="whitespace-pre-wrap break-words"
            >
                <ChatLinkifiedText :text="message.body" />
            </p>
            <ChatMessageTimestamp v-if="message.body && !regUser && !message.link_preview"
                :created-at="message.created_at" />

            <p
                v-if="message.body && regUser"
                class="whitespace-pre-wrap break-words"
            >
                Новый пользователь
                <button
                    type="button"
                    class="cursor-pointer font-semibold text-primary underline underline-offset-2 hover:text-primary dark:text-soft-sage dark:hover:text-pale"
                    @click="handleRegUserNameClick"
                >
                    {{ regUser.name }}
                </button>
                зарегистрировался.
            </p>

            <Teleport to="body">
                <div
                    v-if="regUserMenuOpen"
                    class="fixed inset-0 z-50"
                    @click="closeRegUserMenu"
                ></div>

                <div
                    v-if="regUserMenuOpen"
                    class="fixed z-50 min-w-44 overflow-hidden rounded-lg border border-line bg-card py-1 shadow-lg dark:border-night-line dark:bg-night-raised dark:shadow-night-raised"
                    :style="{ left: regUserMenuX + 'px', top: regUserMenuY + 'px' }"
                >
                    <button
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-ink hover:bg-pale dark:text-pale dark:hover:bg-night-hover"
                        @click="handleStartDirectToRegUser"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="h-4 w-4"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
                        </svg>
                        Написать личное сообщение
                    </button>
                </div>
            </Teleport>
        </div>

        <!-- Call message -->
        <div
            v-else-if="callInfo"
            class="flex max-w-[88%] items-end gap-2 md:max-w-[75%]"
            :class="message.is_mine ? 'flex-row-reverse' : ''"
        >
            <div
                class="message-bubble flex items-center gap-3 rounded-2xl px-4 py-3"
                :class="message.is_mine
                    ? 'bg-pale text-ink dark:bg-night-outgoing dark:text-canvas'
                    : 'border border-line bg-card text-ink dark:border-night-line dark:bg-night-incoming dark:text-canvas'"
            >
                <!-- Call icon -->
                <div
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full"
                    :class="message.is_mine
                        ? 'bg-soft-sage dark:bg-primary'
                        : 'bg-pale dark:bg-primary'"
                >
                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        class="h-5 w-5"
                        :class="message.is_mine
                            ? 'text-primary dark:text-pale'
                            : 'text-ink dark:text-pale'"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path :d="callInfo.icon" />
                    </svg>
                </div>

                <!-- Call info -->
                <div class="min-w-0">
                    <p class="text-sm font-medium leading-tight">
                        {{ callInfo.label }}
                    </p>
                    <p
                        v-if="callInfo.duration"
                        class="mt-0.5 text-xs leading-tight"
                        :class="message.is_mine
                            ? 'text-primary dark:text-pale'
                            : 'text-dim dark:text-soft-sage'"
                    >
                        {{ callInfo.duration }}
                    </p>
                </div>

                <ChatMessageTimestamp class="ml-auto shrink-0 self-end"
                    :created-at="message.created_at" :is-mine="message.is_mine"
                    :read-by-others="readByOthers" :read-at="readAt" />
            </div>
        </div>

        <div
            v-else
            :class="message.is_mine ? 'max-w-[82%]' : 'max-w-[88%]'"
            class="flex items-end gap-2 md:max-w-[75%]"
        >
            <div v-if="!message.is_mine && showAvatars" class="relative shrink-0 self-end pb-1">
                <button
                    type="button"
                    class="cursor-pointer rounded-full transition-opacity hover:opacity-80 focus:outline-none"
                    @click="handleAvatarClick"
                >
                    <ChatUserAvatar
                        :avatar-url="message.user_avatar_url"
                        :name="message.user_name"
                        :initial="message.user_initial"
                        size="sm"
                    />
                </button>

                <Teleport to="body">
                    <div
                        v-if="avatarMenuOpen"
                        class="fixed inset-0 z-50"
                        @click="closeAvatarMenu"
                    ></div>

                    <div
                        v-if="avatarMenuOpen"
                        class="fixed z-50 min-w-44 overflow-hidden rounded-lg border border-line bg-card py-1 shadow-lg dark:border-night-line dark:bg-night-raised dark:shadow-night-raised"
                        :style="{ left: avatarMenuX + 'px', top: avatarMenuY + 'px' }"
                    >
                        <button
                            type="button"
                            class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-ink hover:bg-pale dark:text-pale dark:hover:bg-night-hover"
                            @click="handleStartDirect"
                        >
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                class="h-4 w-4"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            >
                                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
                            </svg>
                            Написать личное сообщение
                        </button>
                    </div>
                </Teleport>
            </div>

            <div
                class="message-bubble relative min-w-0 rounded-2xl px-3 py-1.5 shadow-xs dark:hover:ring-1 dark:hover:ring-night-hover"
                :class="[
                    message.is_mine
                        ? 'bg-pale text-ink dark:bg-night-outgoing dark:text-canvas'
                        : 'border border-line bg-card text-ink dark:border-night-line dark:bg-night-incoming dark:text-canvas',
                    'cursor-context-menu',
                    endsGroup && (message.is_mine ? 'message-tail-right' : 'message-tail-left'),
                    highlighted && (message.is_mine ? 'message-bubble-highlight-mine' : 'message-bubble-highlight-other'),
                ]"
                @contextmenu.prevent="handleMessageContextMenu"
            >
                <p v-if="!message.is_mine && showAvatars" class="mb-1 text-xs font-medium text-dim dark:text-soft-sage">
                    {{ message.user_name }}
                </p>

                <ChatMessageReplyQuote
                    v-if="message.reply_to"
                    :reply-to="message.reply_to"
                    :is-mine="message.is_mine"
                    @scroll-to-message="emit('scrollToMessage', $event)"
                />

                <ChatMessageAttachments
                    v-if="message.attachments?.length"
                    :attachments="message.attachments"
                    @open-viewer="handleImageClick"
                    @image-context-menu="handleImageContextMenu"
                />

                <p v-if="message.body" class="whitespace-pre-wrap [overflow-wrap:anywhere] text-sm">
                    <ChatLinkifiedText :text="message.body" />
                </p>

                <ChatLinkPreview v-if="message.link_preview" :preview="message.link_preview" :is-mine="message.is_mine" />

                <ChatMessageTimestamp :created-at="message.created_at" :is-mine="message.is_mine"
                    :read-by-others="readByOthers" :read-at="readAt" />
            </div>
        </div>
    </div>
</template>

<style scoped>
.message-tail-right {
    border-bottom-right-radius: 2px;
}

.message-tail-left {
    border-bottom-left-radius: 2px;
}

.message-tail-right::after,
.message-tail-left::after {
    position: absolute;
    width: 7px;
    height: 8px;
    background: inherit;
    pointer-events: none;
    content: '';
}

.message-tail-right::after {
    right: -4px;
    bottom: 0;
    transform: skewX(32deg);
}

.message-tail-left::after {
    left: -5px;
    bottom: -1px;
    border-bottom: inherit;
    border-left: inherit;
    transform: skewX(-32deg);
}

.message-bubble-highlight-mine,
.message-bubble-highlight-other {
    animation: message-highlight 2s ease-out;
}

@keyframes message-highlight {
    0%, 20% {
        box-shadow: 0 0 0 3px var(--color-sage);
    }
}
</style>
