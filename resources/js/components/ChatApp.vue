<script setup>
import { computed, nextTick, onMounted, onUnmounted, provide, ref, watch } from 'vue';
import { chatAudioKey, useChatAudio } from '../composables/useChatAudio';
import ChatAudioHeader from './chat/audio/ChatAudioHeader.vue';
import { useMediaQuery } from '../composables/useMediaQuery';
import { useToast } from '../composables/useToast';
import { useBrowserNotification } from '../composables/useBrowserNotification';
import { buildMessagePreview, isCallMessage, isSystemMessage } from '../utils/chatFormat';
import ChatCall from './call/ChatCall.vue';
import ChatConfirmModal from './chat/modals/ChatConfirmModal.vue';
import ChatCreateGroupModal from './chat/modals/ChatCreateGroupModal.vue';
import ChatGroupSettingsModal from './chat/modals/ChatGroupSettingsModal.vue';
import ChatEditMessageModal from './chat/modals/ChatEditMessageModal.vue';
import ChatSystemMessageModal from './chat/modals/ChatSystemMessageModal.vue';
import ChatDragOverlay from './chat/images/ChatDragOverlay.vue';
import ChatImageContextMenu from './chat/images/ChatImageContextMenu.vue';
import ChatRoomContextMenu from './chat/sidebar/ChatRoomContextMenu.vue';
import ChatImageViewer from './chat/images/ChatImageViewer.vue';
import ChatVideoViewer from './chat/video/ChatVideoViewer.vue';
import ChatMessageInput from './chat/messages/ChatMessageInput.vue';
import ChatMessageList from './chat/messages/ChatMessageList.vue';
import ChatSendAttachmentsModal from './chat/images/ChatSendAttachmentsModal.vue';
import { fileChunks, isChatImage } from '../utils/chatAttachments';
import ChatGroupDetails from './chat/sidebar/ChatGroupDetails.vue';
import ChatUserAvatar from './chat/shared/ChatUserAvatar.vue';
import ChatSidebar from './chat/sidebar/ChatSidebar.vue';
import ChatSpinner from './chat/shared/ChatSpinner.vue';
import ChatToast from './chat/shared/ChatToast.vue';

const MESSAGES_PAGE_SIZE = 40;

const messages = ref([]);
const rooms = ref([]);
const activeRoomId = ref(null);
const chatAudio = useChatAudio(activeRoomId, messages);
provide(chatAudioKey, chatAudio);
const roomPresenceUsers = ref({});
const roomChannels = new Map();
const pendingRoomLeaves = new Map();
/** @type {Map<number, object>} */
const pendingLinkPreviews = new Map();
const newMessage = ref('');
const currentUserId = ref(
    Number(document.querySelector('meta[name="user-id"]')?.getAttribute('content') ?? 0) || null,
);
const isAdmin = ref(document.querySelector('meta[name="is-admin"]')?.content === '1');
const sending = ref(false);
const error = ref('');
const loadingOlder = ref(false);
const hasMoreOlder = ref(true);
const initialLoadDone = ref(false);
const appReady = ref(false);
const messageListRef = ref(null);
const messageInputRef = ref(null);
const modalText = ref('');
const pendingAttachments = ref([]);
const uploadProgress = ref(null);
let attachmentSendController = null;
const viewerOpen = ref(false);
const viewerIndex = ref(0);
const viewedVideo = ref(null);
const contextMenu = ref(null);
const editingMessage = ref(null);
const roomContextMenu = ref(null);
const replyingTo = ref(null);
const highlightedMessageId = ref(null);
const lastReadMessageId = ref(null);
const lastReadMessageIdByOthers = ref(0);
const liveReadTimes = ref(new Map());
const unreadSeparatorMessageId = ref(null);
const sessionUnreadBaseline = ref(0);
const seenUnreadMessageIds = ref(new Set());
let highlightTimeout = null;
let markReadTimer = null;
let readObserver = null;
const deleteConfirm = ref({
    show: false,
    messageId: null,
    deleting: false,
});
const roomDeleteConfirm = ref({
    show: false,
    roomId: null,
    deleting: false,
});
const isDragging = ref(false);
const showCreateGroupModal = ref(false);
const creatingGroup = ref(false);
const groupError = ref('');
const isMobile = useMediaQuery('(max-width: 767px)');
const mobileChatOpen = ref(false);
const pendingDirectUser = ref(null);
const callActive = ref(false);
const callPeerUser = ref(null);
const incomingCallOffer = ref(null);
const callSignals = ref([]);
const callInstance = ref(0);
const outgoingCallMode = ref(null);
const callRoomId = computed(() => rooms.value.find((room) =>
    room.type === 'direct' && Number(room.peer?.id) === Number(callPeerUser.value?.id)
)?.id ?? null);
const incomingCallNotification = ref(null); // { peer } or null — shown in sidebar

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
const { message: toastMessage, visible: toastVisible, type: toastType, showError: showToastError, showInfo: showToastInfo, hide: hideToast } = useToast();
const browserNotify = useBrowserNotification();

function parseApiError(data, fallback) {
    if (data?.errors) {
        const messages = Object.values(data.errors).flat();

        if (messages.length > 0) {
            return messages.join(' ');
        }
    }

    return data?.message ?? fallback;
}

function notifyError(message, fallback = 'Произошла ошибка') {
    const text = message ?? fallback;
    showToastError(text);
    error.value = text;
}

const CHAT_BASE_PATH = '/chat';

function getRoomIdFromUrl() {
    const match = window.location.pathname.match(/^\/chat\/(\d+)\/?$/);

    if (!match) {
        return null;
    }

    const id = Number(match[1]);

    return Number.isInteger(id) && id > 0 ? id : null;
}

function getChatUrl(roomId = null) {
    if (roomId) {
        return `${CHAT_BASE_PATH}/${roomId}`;
    }

    return CHAT_BASE_PATH;
}

function syncUrlWithRoom(roomId, { replace } = {}) {
    const url = getChatUrl(roomId);
    const state = { roomId: roomId ?? null };
    const shouldReplace = replace ?? getRoomIdFromUrl() !== null;

    if (shouldReplace) {
        history.replaceState(state, '', url);
    } else {
        history.pushState(state, '', url);
    }
}

function isKnownRoom(roomId) {
    return rooms.value.some((room) => room.id === roomId);
}

const activeRoom = computed(() => {
    if (activeRoomId.value) {
        return rooms.value.find((room) => room.id === activeRoomId.value) ?? null;
    }

    if (pendingDirectUser.value) {
        return {
            type: 'direct',
            title: pendingDirectUser.value.display_name,
            peer: pendingDirectUser.value,
        };
    }

    return null;
});

const activePeerId = computed(() => activeRoom.value?.type === 'direct' ? activeRoom.value.peer?.id : null);
const peerPresence = ref(null);
const peerDisconnectedAt = ref({});
const activePeerOnline = computed(() => activeRoomId.value
    ? Boolean(roomOnline.value[activeRoomId.value])
    : Boolean(peerPresence.value?.online));
const lastSeenFormat = new Intl.DateTimeFormat('ru-RU', {
    dateStyle: 'medium',
    timeStyle: 'short',
});
const peerStatus = computed(() => {
    if (activePeerOnline.value) return 'В сети';
    const savedLastSeen = Date.parse(peerPresence.value?.last_seen_at) || 0;
    const disconnectedAt = peerDisconnectedAt.value[activePeerId.value] ?? 0;
    const lastSeen = Math.max(savedLastSeen, disconnectedAt);
    return lastSeen ? `Последний визит · ${lastSeenFormat.format(lastSeen)}` : '';
});

watch(activePeerId, (peerId, _, onCleanup) => {
    peerPresence.value = null;
    let request;

    async function refreshPresence() {
        request?.abort();
        request = new AbortController();
        const { signal } = request;

        try {
            const response = await fetch('/api/chat/presence', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ peer_id: peerId }),
                signal,
            });

            if (!response.ok) return;
            const presence = await response.json();
            if (!signal.aborted) peerPresence.value = presence;
        } catch (error) {
            if (!signal.aborted) console.error('Ошибка обновления статуса пользователя', error);
        }
    }

    function refreshWhenVisible() {
        if (!document.hidden) refreshPresence();
    }

    refreshPresence();
    const timer = window.setInterval(refreshPresence, 20_000);
    document.addEventListener('visibilitychange', refreshWhenVisible);
    onCleanup(() => {
        window.clearInterval(timer);
        document.removeEventListener('visibilitychange', refreshWhenVisible);
        request?.abort();
    });
}, { immediate: true });

const showGroupDetails = ref(false);
const showGroupSettings = ref(false);
const showSystemMessage = ref(false);
const groupDetailsToggle = ref(null);
const chatActionsOpen = ref(false);
const chatActions = ref(null);
const chatActionsToggle = ref(null);
const canEditRoomSettings = computed(() => Boolean(activeRoom.value?.can_edit_room_settings));
const hasRoomDetails = computed(() => Boolean(activeRoom.value?.id));
const roomDetailsLabel = computed(() => activeRoom.value?.type === 'group' ? 'О группе' : 'О чате');

watch(activeRoomId, () => {
    showGroupSettings.value = false;
    showSystemMessage.value = false;
    showGroupDetails.value = !isMobile.value && activeRoom.value?.type === 'global';
    chatActionsOpen.value = false;
});

function closeGroupDetails() {
    showGroupDetails.value = false;
    groupDetailsToggle.value?.focus();
}

function closeChatActions() {
    chatActionsOpen.value = false;
    chatActionsToggle.value?.focus();
}

function dismissChatActions(event) {
    if (chatActionsOpen.value && !chatActions.value?.contains(event.target)) {
        chatActionsOpen.value = false;
    }
}

function openGroupSettings() {
    if (chatActionsOpen.value) closeChatActions();
    showGroupSettings.value = true;
}

function openSystemMessage() {
    closeChatActions();
    showSystemMessage.value = true;
}

function applyGroupSettings(settings) {
    const room = rooms.value.find((item) => item.id === settings.id);
    if (room) Object.assign(room, settings);
}

const isChatOpen = computed(() => Boolean(activeRoomId.value || pendingDirectUser.value));
const directPeerDeleted = computed(() => Boolean(activeRoom.value?.peer?.is_deleted || pendingDirectUser.value?.is_deleted));
const canCompose = computed(() => isChatOpen.value && !directPeerDeleted.value);
const memberListRevision = ref(0);
const deletedUserIds = new Set();

const composeTarget = computed(() => activeRoomId.value
    ? `room:${activeRoomId.value}`
    : `user:${pendingDirectUser.value?.id ?? ''}`);

const peerTyping = ref(false);
let peerTypingTimer;
let typingChannel;
let typingTimer;
let lastTypingSignalAt = 0;

function clearPeerTyping() {
    window.clearTimeout(peerTypingTimer);
    peerTyping.value = false;
}

function stopTyping() {
    window.clearTimeout(typingTimer);
    typingChannel?.whisper('typing', { userId: currentUserId.value, typing: false });
    typingChannel = null;
    lastTypingSignalAt = 0;
}

function updateMessageDraft(value) {
    newMessage.value = value;
    if (!value.trim()) {
        stopTyping();
        return;
    }

    const channel = activePeerId.value && roomChannels.get(activeRoomId.value);
    if (!channel) return;

    const now = Date.now();
    if (channel !== typingChannel || now - lastTypingSignalAt >= 1000) {
        channel.whisper('typing', { userId: currentUserId.value, typing: true });
        typingChannel = channel;
        lastTypingSignalAt = now;
    }

    window.clearTimeout(typingTimer);
    typingTimer = window.setTimeout(stopTyping, 2000);
}

function handlePeerTyping(roomId, event) {
    if (roomId !== activeRoomId.value || !activePeerId.value
        || Number(event?.userId) !== Number(activePeerId.value)) return;

    clearPeerTyping();
    if (event.typing === true) {
        peerTyping.value = true;
        peerTypingTimer = window.setTimeout(clearPeerTyping, 4000);
    }
}

watch(composeTarget, () => {
    closeSendModal();
    stopTyping();
    clearPeerTyping();
});

const roomOnline = computed(() => {
    const result = {};

    for (const room of rooms.value) {
        if (room.type !== 'direct' || room.peer?.is_deleted) {
            result[room.id] = false;
            continue;
        }

        const users = roomPresenceUsers.value[room.id] ?? [];
        result[room.id] = users.some(
            (user) => Number(user.id) !== Number(currentUserId.value),
        );
    }

    return result;
});

const allChatImages = computed(() => {
    const images = [];

    for (const message of messages.value) {
        for (const attachment of message.attachments ?? []) {
            if (!isChatImage(attachment)) continue;

            images.push({
                ...attachment,
                message_created_at: message.created_at,
                message_is_mine: message.is_mine,
                message_is_system: message.is_system ?? false,
            });
        }
    }

    return images.sort((a, b) => {
        const timeA = new Date(a.message_created_at ?? a.created_at).getTime();
        const timeB = new Date(b.message_created_at ?? b.created_at).getTime();

        return timeB - timeA;
    });
});

function resolveIsMine(message) {
    if (typeof message.is_mine === 'boolean') {
        return message.is_mine;
    }

    return Boolean(
        currentUserId.value
        && message.user_id
        && Number(message.user_id) === currentUserId.value,
    );
}

function mapMessage(message) {
    return {
        ...message,
        attachments: message.attachments ?? [],
        is_mine: resolveIsMine(message),
    };
}

function resolveExposedRef(exposed) {
    if (exposed == null) {
        return null;
    }

    return typeof exposed === 'object' && 'value' in exposed ? exposed.value : exposed;
}

function getMessagesContainer() {
    return resolveExposedRef(messageListRef.value?.messagesContainer);
}

function clearReply() {
    replyingTo.value = null;
}

function cancelReply() {
    clearReply();
}

function getRoomActivityTime(room) {
    const activityAt = room.last_message_at ?? room.created_at;

    return activityAt ? new Date(activityAt).getTime() : 0;
}

function sortRooms() {
    rooms.value = [...rooms.value].sort((a, b) => {
        const timeA = getRoomActivityTime(a);
        const timeB = getRoomActivityTime(b);

        if (timeA !== timeB) {
            return timeB - timeA;
        }

        return b.id - a.id;
    });
}

function updateRoomUnread(roomId, count) {
    const room = rooms.value.find((item) => item.id === roomId);

    if (room) {
        room.unread_count = count;
    }
}

function resetUnreadSession(unreadCount) {
    sessionUnreadBaseline.value = unreadCount;
    seenUnreadMessageIds.value = new Set();
}

function updateDisplayUnreadCount() {
    if (!activeRoomId.value) {
        return;
    }

    const remaining = Math.max(0, sessionUnreadBaseline.value - seenUnreadMessageIds.value.size);
    updateRoomUnread(activeRoomId.value, remaining);
}

function getUnreadOthersMessageIds() {
    const lastRead = lastReadMessageId.value ?? 0;
    const firstUnread = unreadSeparatorMessageId.value ?? 0;

    return messages.value
        .filter((message) => !message.is_mine && message.id > lastRead && message.id >= firstUnread)
        .map((message) => message.id)
        .sort((a, b) => a - b);
}

function computeContiguousReadUpTo() {
    const lastRead = lastReadMessageId.value ?? 0;
    let readUpTo = lastRead;

    for (const id of getUnreadOthersMessageIds()) {
        if (seenUnreadMessageIds.value.has(id)) {
            readUpTo = id;
        } else {
            break;
        }
    }

    return readUpTo;
}

function recordSeenUnreadMessage(messageId) {
    const id = Number(messageId);
    const message = messages.value.find((item) => item.id === id);

    if (!message || message.is_mine) {
        return;
    }

    const lastRead = lastReadMessageId.value ?? 0;

    if (id <= lastRead || seenUnreadMessageIds.value.has(id)) {
        return;
    }

    seenUnreadMessageIds.value = new Set([...seenUnreadMessageIds.value, id]);
    updateDisplayUnreadCount();
}

function filterSeenAfterLastRead() {
    const lastRead = lastReadMessageId.value ?? 0;
    const nextSeen = new Set();

    for (const id of seenUnreadMessageIds.value) {
        if (id > lastRead) {
            nextSeen.add(id);
        }
    }

    seenUnreadMessageIds.value = nextSeen;
}

function upsertRoom(room) {
    const index = rooms.value.findIndex((item) => item.id === room.id);
    const isNew = index === -1;

    if (isNew) {
        rooms.value.push(room);
    } else {
        rooms.value[index] = { ...rooms.value[index], ...room };
    }

    sortRooms();

    if (isNew) {
        subscribeRoomPresence(room.id);
    }
}

function updateRoomPreview(message) {
    const roomId = Number(message.chat_room_id);

    if (!roomId) {
        return;
    }

    const room = rooms.value.find((item) => item.id === roomId);

    if (!room) {
        return;
    }

    room.last_message = {
        id: message.id,
        preview: buildMessagePreview(message),
        user_id: message.user_id ?? null,
        user_name: message.user_name ?? null,
        created_at: message.created_at ?? null,
    };
    room.last_message_at = message.created_at ?? room.last_message_at;
    sortRooms();
}

function updateRoomAfterDelete(payload) {
    const roomId = Number(payload.chat_room_id);

    if (!roomId) {
        return;
    }

    const room = rooms.value.find((item) => item.id === roomId);

    if (!room) {
        return;
    }

    room.last_message = payload.last_message ?? null;
    room.last_message_at = payload.last_message_at ?? room.created_at ?? null;
    sortRooms();
}

function applyLinkPreviewToMessage(messageId, payload) {
    const index = messages.value.findIndex((item) => Number(item.id) === messageId);

    if (index === -1) {
        return false;
    }

    if (payload.body === undefined || messages.value[index].body === payload.body) {
        messages.value[index] = {
            ...messages.value[index],
            link_preview: payload.link_preview,
        };
    }

    return true;
}

function mergePendingLinkPreview(messageId) {
    const preview = pendingLinkPreviews.get(messageId);

    if (!preview) {
        return;
    }

    if (applyLinkPreviewToMessage(messageId, preview)) {
        pendingLinkPreviews.delete(messageId);
    }
}

function appendMessage(message) {
    const messageId = Number(message.id);
    const existingIndex = messages.value.findIndex((item) => Number(item.id) === messageId);
    const isMine = resolveIsMine(message);

    if (existingIndex !== -1) {
        let updated = messages.value[existingIndex];

        if (isMine && !updated.is_mine) {
            updated = { ...updated, is_mine: true };
        }

        if (message.link_preview && !updated.link_preview) {
            updated = { ...updated, link_preview: message.link_preview };
        }

        if (updated !== messages.value[existingIndex]) {
            messages.value[existingIndex] = updated;
        }

        mergePendingLinkPreview(messageId);

        return;
    }

    messages.value.push(mapMessage(message));
    mergePendingLinkPreview(messageId);
    updateRoomPreview(message);

    const roomId = Number(message.chat_room_id);

    if (roomId === Number(activeRoomId.value)) {
        if (!isMine && message.id > (lastReadMessageId.value ?? 0)) {
            sessionUnreadBaseline.value += 1;
            updateDisplayUnreadCount();
        }

        nextTick(() => {
            const container = getMessagesContainer();

            if (container && (isMine || Math.abs(container.scrollTop) <= 1)) {
                container.scrollTop = 0;
            }

            setupReadObserver();
        });
    }
}

async function fetchMessages(beforeId = null, roomId = activeRoomId.value, { context = null } = {}) {
    const params = new URLSearchParams({
        limit: String(MESSAGES_PAGE_SIZE),
        room_id: String(roomId),
    });

    if (beforeId !== null) {
        params.set('before_id', String(beforeId));
    }

    if (context) {
        params.set('context', context);
    }

    const response = await fetch(`/api/messages?${params}`, {
        headers: {
            Accept: 'application/json',
        },
        credentials: 'same-origin',
    });

    if (!response.ok) {
        throw new Error('Не удалось загрузить сообщения');
    }

    return response.json();
}

async function loadMessages(roomId = activeRoomId.value) {
    try {
        const data = await fetchMessages(null, roomId, { context: 'unread' });
        if (roomId !== activeRoomId.value) return;

        updateReadReceipts(data.last_read_message_id_by_others);
        messages.value = data.messages.map(mapMessage);
        hasMoreOlder.value = data.has_more;
        lastReadMessageId.value = data.last_read_message_id ?? null;
        unreadSeparatorMessageId.value = data.first_unread_message_id ?? null;
        resetUnreadSession(data.unread_count ?? 0);
        updateDisplayUnreadCount();
    } catch (err) {
        notifyError(err.message, 'Не удалось загрузить сообщения');
    } finally {
        await nextTick();
        initialLoadDone.value = true;
        scrollToReadPosition();
        await nextTick();
        requestAnimationFrame(() => setupReadObserver());
    }
}

function scrollToReadPosition() {
    const container = getMessagesContainer();

    if (!container) {
        return;
    }

    if (unreadSeparatorMessageId.value && lastReadMessageId.value) {
        const lastReadElement = container.querySelector(`[data-message-id="${lastReadMessageId.value}"]`);

        if (lastReadElement) {
            lastReadElement.scrollIntoView({ block: 'start' });
            return;
        }
    }

    if (unreadSeparatorMessageId.value) {
        const separator = container.querySelector('[data-unread-separator]');

        if (separator) {
            separator.scrollIntoView({ block: 'start' });
            return;
        }
    }

    container.scrollTop = 0;
}

function scheduleMarkRead(messageId) {
    clearTimeout(markReadTimer);

    markReadTimer = setTimeout(() => {
        void markReadUpTo(messageId);
    }, 300);
}

async function markReadUpTo(messageId, { skipObserverSetup = false } = {}) {
    if (!activeRoomId.value || !messageId) {
        return;
    }

    const roomId = activeRoomId.value;
    const id = Number(messageId);
    const currentLastRead = lastReadMessageId.value ?? 0;

    if (id <= currentLastRead) {
        return;
    }

    try {
        const response = await fetch(`/api/chat-rooms/${roomId}/read`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            credentials: 'same-origin',
            body: JSON.stringify({ last_read_message_id: id }),
        });

        if (!response.ok) {
            return;
        }

        const data = await response.json();
        const confirmedReadId = data.last_read_message_id ?? id;
        if (roomId !== activeRoomId.value || confirmedReadId < (lastReadMessageId.value ?? 0)) return;

        lastReadMessageId.value = confirmedReadId;
        sessionUnreadBaseline.value = data.unread_count ?? 0;
        filterSeenAfterLastRead();
        updateDisplayUnreadCount();

        if (!skipObserverSetup) {
            await nextTick();
            setupReadObserver();
        }
    } catch {
        // ignore transient read-mark failures
    }
}

async function flushUnreadProgress() {
    const readUpTo = computeContiguousReadUpTo();

    if (!activeRoomId.value || readUpTo <= (lastReadMessageId.value ?? 0)) {
        return;
    }

    await markReadUpTo(readUpTo, { skipObserverSetup: true });
}

function teardownReadObserver() {
    if (readObserver) {
        readObserver.disconnect();
        readObserver = null;
    }

    clearTimeout(markReadTimer);
}

function setupReadObserver() {
    teardownReadObserver();

    const container = getMessagesContainer();

    if (!container || !activeRoomId.value || !initialLoadDone.value || document.hidden) {
        return;
    }

    const lastRead = lastReadMessageId.value ?? 0;

    const observer = new IntersectionObserver((entries) => {
        if (observer !== readObserver || document.hidden) {
            return;
        }

        for (const entry of entries) {
            if (!entry.isIntersecting || entry.intersectionRect.height <= 0 || entry.intersectionRect.width <= 0) {
                continue;
            }

            const id = Number(entry.target.dataset.messageId);

            if (!id) {
                continue;
            }

            recordSeenUnreadMessage(id);
        }

        const readUpTo = computeContiguousReadUpTo();

        if (readUpTo > (lastReadMessageId.value ?? 0)) {
            scheduleMarkRead(readUpTo);
        }
    }, {
        root: container,
        // A nonzero threshold delivers a second entry after a message only touches the edge.
        threshold: 0.000001,
    });
    readObserver = observer;

    for (const message of messages.value) {
        if (message.is_mine || message.id <= lastRead) {
            continue;
        }

        const element = container.querySelector(`[data-message-id="${message.id}"]`);

        if (element) {
            readObserver.observe(element);
        }
    }
}

async function loadRooms() {
    const response = await fetch('/api/chat-rooms', {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });

    if (!response.ok) {
        throw new Error('Не удалось загрузить список чатов');
    }

    const data = await response.json();
    rooms.value = data.rooms ?? [];
    sortRooms();
    syncRoomPresenceSubscriptions();
}

function setRoomPresence(roomId, users) {
    roomPresenceUsers.value = {
        ...roomPresenceUsers.value,
        [roomId]: users,
    };
}

function upsertRoomPresenceUser(roomId, user) {
    if (!user?.id) {
        return;
    }

    const current = roomPresenceUsers.value[roomId] ?? [];
    const existingIndex = current.findIndex((item) => item.id === user.id);

    if (existingIndex === -1) {
        setRoomPresence(roomId, [...current, user]);
        return;
    }

    const updated = [...current];
    updated[existingIndex] = user;
    setRoomPresence(roomId, updated);
}

function removeRoomPresenceUser(roomId, user) {
    if (!user?.id) {
        return;
    }

    const current = roomPresenceUsers.value[roomId] ?? [];
    const room = rooms.value.find((item) => item.id === roomId);
    if (room?.type === 'direct' && Number(room.peer?.id) === Number(user.id)) {
        peerDisconnectedAt.value[user.id] = Date.now();
    }

    setRoomPresence(roomId, current.filter((item) => item.id !== user.id));
}

function showNewMessageNotification(payload) {
    const roomId = Number(payload.chat_room_id);

    if (!roomId || roomId === Number(activeRoomId.value)) {
        return;
    }

    const room = rooms.value.find((item) => item.id === roomId);

    if (!room) {
        return;
    }

    // Only show notification for direct messages
    if (room.type !== 'direct') {
        return;
    }

    const peerName = room.peer?.display_name ?? room.title ?? 'Пользователь';
    const preview = payload.preview ?? payload.body ?? 'Новое сообщение';
    const truncatedPreview = preview.length > 50 ? preview.substring(0, 50) + '…' : preview;

    showToastInfo(`${peerName}: ${truncatedPreview}`);

    // Browser notification — just inform that there's a new message
    browserNotify.show('Новое сообщение', {
        body: 'У вас новое сообщение',
        tag: `message-${roomId}`,
    });
}

function handleUnreadCountUpdated(payload) {
    const roomId = Number(payload.chat_room_id);
    const count = Number(payload.unread_count ?? 0);

    if (!roomId || roomId === activeRoomId.value) {
        return;
    }

    updateRoomUnread(roomId, count);
    showNewMessageNotification(payload);
}

function handleMessageLinkPreviewReady(payload) {
    const messageId = Number(payload.message_id);
    const roomId = Number(payload.chat_room_id);
    const preview = payload.link_preview;

    if (!messageId || !preview) {
        return;
    }

    if (roomId !== Number(activeRoomId.value)) {
        return;
    }

    if (!applyLinkPreviewToMessage(messageId, payload)) {
        pendingLinkPreviews.set(messageId, payload);
    }
}

function handleMessageSent(payload) {
    const roomId = Number(payload.chat_room_id);

    if (!rooms.value.some((item) => item.id === roomId)) {
        void loadRooms().then(() => {
            updateRoomPreview(payload);

            if (roomId === Number(activeRoomId.value)) {
                appendMessage(payload);
            } else {
                showNewMessageNotification(payload);
            }
        });

        return;
    }

    updateRoomPreview(payload);

    if (roomId === Number(activeRoomId.value)) {
        appendMessage(payload);
    } else {
        showNewMessageNotification(payload);
    }
}

function handleMessageEdited(payload) {
    const roomId = Number(payload.chat_room_id);
    const messageId = Number(payload.id);
    const room = rooms.value.find((item) => item.id === roomId);

    if (Number(room?.last_message?.id) === messageId) {
        room.last_message = { ...room.last_message, preview: payload.preview };
    }

    if (roomId !== Number(activeRoomId.value)) {
        return;
    }

    for (const message of messages.value) {
        if (Number(message.id) === messageId && (
            message.body !== payload.body || message.edited_at !== payload.edited_at || payload.link_preview
        )) {
            message.body = payload.body;
            message.edited_at = payload.edited_at;
            message.link_preview = payload.link_preview;
        }
        if (Number(message.reply_to?.id) === messageId) {
            message.reply_to.preview = payload.preview;
        }
    }

    if (Number(replyingTo.value?.id) === messageId) {
        replyingTo.value.body = payload.body;
    }
}

function handleMessageDeleted(payload) {
    if (Number(chatAudio.track.value?.message_id) === Number(payload.id)) chatAudio.close();

    if (Number(payload.chat_room_id) === activeRoomId.value) {
        removeMessage(payload.id);
    }

    updateRoomAfterDelete(payload);
}

function handleUserDeleted({ userId }) {
    const id = Number(userId);
    if (deletedUserIds.has(id)) return;
    deletedUserIds.add(id);

    if (id === currentUserId.value) {
        window.location.reload();
        return;
    }

    for (const room of rooms.value) {
        if (room.peer?.id === id) room.peer.is_deleted = true;
        if (room.members?.some((member) => member.id === id)) {
            room.members = room.members.filter((member) => member.id !== id);
        }
    }

    memberListRevision.value++;
    if (pendingDirectUser.value?.id === id) pendingDirectUser.value.is_deleted = true;
    if (directPeerDeleted.value) {
        stopTyping();
        clearPeerTyping();
        clearReply();
        closeSendModal();
        isDragging.value = false;
    }
}

function handleUserRestored({ userId }) {
    const id = Number(userId);
    deletedUserIds.delete(id);

    const room = rooms.value.find((room) => room.peer?.id === id);
    if (room) room.peer.is_deleted = false;
    if (pendingDirectUser.value?.id === id) pendingDirectUser.value.is_deleted = false;

    memberListRevision.value++;
    void loadRooms().catch((error) => console.error('Не удалось обновить список чатов', error));
}

function handleProfileUpdated(payload) {
    const userId = Number(payload.id);

    if (!userId || deletedUserIds.has(userId)) {
        return;
    }

    const peer = {
        id: userId,
        display_name: payload.display_name,
        has_avatar: payload.has_avatar,
        avatar_url: payload.avatar_url ?? null,
        initial: payload.initial,
    };

    for (const room of rooms.value) {
        if (room.type === 'direct' && Number(room.peer?.id) === userId) {
            room.peer = peer;
            room.title = payload.display_name;
        }

        const memberIndex = room.members?.findIndex((member) => Number(member.id) === userId) ?? -1;
        if (memberIndex >= 0) room.members[memberIndex] = peer;

        if (Number(room.last_message?.user_id) === userId) {
            room.last_message = {
                ...room.last_message,
                user_name: payload.name,
            };
        }
    }

    for (const roomId of Object.keys(roomPresenceUsers.value)) {
        const users = roomPresenceUsers.value[roomId] ?? [];
        const index = users.findIndex((item) => Number(item.id) === userId);

        if (index !== -1) {
            const updated = [...users];
            updated[index] = { ...updated[index], name: payload.name };
            setRoomPresence(Number(roomId), updated);
        }
    }

    if (Number(pendingDirectUser.value?.id) === userId) {
        pendingDirectUser.value = { ...pendingDirectUser.value, ...peer };
    }

    if (Number(callPeerUser.value?.id) === userId) {
        callPeerUser.value = { ...callPeerUser.value, ...peer };
    }

    for (const message of messages.value) {
        if (Number(message.user_id) === userId) {
            message.user_name = payload.name;
            message.user_avatar_url = peer.avatar_url;
            message.user_initial = peer.initial;
        }
    }
}

function findPeerUser(userId) {
    const id = Number(userId);

    for (const room of rooms.value) {
        if (room.type === 'direct' && Number(room.peer?.id) === id) {
            return room.peer;
        }
    }

    return null;
}

/**
 * Restore a pending incoming call from sessionStorage after page reload.
 * Returns { offer, peer } or null if no pending call exists.
 */
function restorePendingCall() {
    try {
        const raw = sessionStorage.getItem('pending_call');
        if (!raw) return null;

        const parsed = JSON.parse(raw);
        if (!parsed?.offer?.caller_user_id || !parsed?.peer?.id || !(parsed.expiresAt > Date.now())) {
            sessionStorage.removeItem('pending_call');
            return null;
        }

        return parsed;
    } catch {
        return null;
    }
}

function handleIncomingCallSignal(data) {
    const callerId = Number(data.caller_user_id);
    if (!callerId) return;

    if (callActive.value) {
        if (callerId === Number(callPeerUser.value?.id)) {
            callSignals.value.push(data);
        } else if (data.type === 'offer' && !data.restart) {
            fetch('/api/call/signal', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    target_user_id: callerId,
                    type: 'hangup',
                    payload: { reason: 'busy', call_id: data.call_id },
                }),
            }).catch((error) => console.warn('[ChatApp] Failed to send busy signal:', error.name));
        }
        return;
    }

    if (data.type !== 'offer' || data.restart) return;

    const peer = findPeerUser(callerId) ?? {
        id: callerId,
        display_name: `User #${callerId}`,
        has_avatar: false,
        avatar_url: null,
        initial: '?',
    };
    callSignals.value = [];
    callPeerUser.value = peer;
    replaceIncomingOffer(data);
    callActive.value = true;
    history.pushState({ call: true }, '', '/call');

    incomingCallNotification.value = { peer };
    showToastInfo(`Входящий звонок от ${peer.display_name}`);
    browserNotify.show('Входящий звонок', {
        body: `${peer.display_name} звонит вам`,
        tag: 'incoming-call',
    });
}

function replaceIncomingOffer(offer) {
    incomingCallOffer.value = offer;
    callSignals.value = callSignals.value.filter((signal) => signal !== offer && signal.call_id === offer.call_id);
    callInstance.value++;
    try {
        sessionStorage.setItem('pending_call', JSON.stringify({
            offer,
            peer: callPeerUser.value,
            expiresAt: Date.now() + 45000,
        }));
    } catch {
        // The current call can continue without session storage.
    }
}

function clearPendingCall() {
    incomingCallNotification.value = null;
    try {
        sessionStorage.removeItem('pending_call');
    } catch {
        // The current call can continue without session storage.
    }
}

function acceptIncomingCall() {
    incomingCallNotification.value = null;
}

function dismissIncomingCall() {
    incomingCallNotification.value = null;
    endCall();
}

function handleChatRoomRemoved(payload) {
    const roomId = Number(payload.chat_room_id);
    if (activeRoomId.value === roomId) {
        closeActiveRoom();
        syncUrlWithRoom(null, { replace: true });
    }

    rooms.value = rooms.value.filter((room) => room.id !== roomId);
    cancelRoomLeave(roomId);
    window.Echo.leave(`chat.room.${roomId}`);
    roomChannels.delete(roomId);
    delete roomPresenceUsers.value[roomId];
}

function subscribeUserChannel() {
    if (!currentUserId.value) {
        return;
    }

    window.Echo.private(`chat.user.${currentUserId.value}`)
        .listen('.ChatRoomCreated', (payload) => {
            if (payload.room) {
                upsertRoom(payload.room);
            }
        })
        .listen('.ChatRoomRemoved', handleChatRoomRemoved)
        .listen('.UserAdminGranted', () => { isAdmin.value = true; })
        .listen('.MessageSent', handleMessageSent)
        .listen('.MessageDeleted', handleMessageDeleted)
        .listen('.MessageEdited', handleMessageEdited)
        .listen('.MessagesRead', handleMessagesRead)
        .listen('.GroupSettingsUpdated', applyGroupSettings)
        .listen('.MessageLinkPreviewReady', handleMessageLinkPreviewReady)
        .listen('.UnreadCountUpdated', handleUnreadCountUpdated)
        .listen('.CallSignal', handleIncomingCallSignal)
        .error((err) => {
            console.error('Echo user channel error', err);
        });
}

function leaveUserChannel() {
    if (!currentUserId.value) {
        return;
    }

    window.Echo.leave(`chat.user.${currentUserId.value}`);
}

function updateReadReceipts(messageId) {
    lastReadMessageIdByOthers.value = Math.max(lastReadMessageIdByOthers.value, Number(messageId ?? 0));
}

function handleMessagesRead(payload) {
    if (Number(payload.chat_room_id) === Number(activeRoomId.value)
        && Number(payload.user_id) !== Number(currentUserId.value)) {
        updateReadReceipts(payload.last_read_message_id);
        for (const id of payload.first_read_ids ?? []) {
            liveReadTimes.value.set(Number(id), payload.read_at);
        }
    }
}

function cancelRoomLeave(roomId) {
    window.clearTimeout(pendingRoomLeaves.get(roomId));
    pendingRoomLeaves.delete(roomId);
}

function subscribeRoomPresence(roomId) {
    if (!roomId || roomChannels.has(roomId)) {
        return;
    }

    const channel = window.Echo.join(`chat.room.${roomId}`);
    roomChannels.set(roomId, channel);
    channel
        .here((users) => {
            cancelRoomLeave(roomId);
            setRoomPresence(roomId, users);
        })
        .joining((user) => {
            const room = rooms.value.find((item) => item.id === roomId);
            if (room?.type === 'direct' && Number(room.peer?.id) === Number(user?.id)) {
                cancelRoomLeave(roomId);
            }
            upsertRoomPresenceUser(roomId, user);
        })
        .leaving((user) => {
            const room = rooms.value.find((item) => item.id === roomId);
            if (room?.type !== 'direct' || Number(room.peer?.id) !== Number(user?.id)) {
                removeRoomPresenceUser(roomId, user);
                return;
            }

            cancelRoomLeave(roomId);
            pendingRoomLeaves.set(roomId, window.setTimeout(() => {
                pendingRoomLeaves.delete(roomId);
                removeRoomPresenceUser(roomId, user);
                if (roomId === activeRoomId.value) clearPeerTyping();
            }, 1000));
        })
        .listenForWhisper('typing', (event) => handlePeerTyping(roomId, event))
        .listen('.MessageSent', handleMessageSent)
        .listen('.MessageDeleted', handleMessageDeleted)
        .listen('.MessageEdited', handleMessageEdited)
        .listen('.MessagesRead', handleMessagesRead)
        .listen('.GroupSettingsUpdated', applyGroupSettings)
        .listen('.MessageLinkPreviewReady', handleMessageLinkPreviewReady)
        .error((err) => {
            console.error('Echo presence error', err);
            notifyError('Ошибка подключения к чату');
        });
}

function syncRoomPresenceSubscriptions() {
    for (const room of rooms.value) {
        subscribeRoomPresence(room.id);
    }
}

function leaveAllRoomChannels() {
    for (const roomId of roomChannels.keys()) {
        cancelRoomLeave(roomId);
        window.Echo.leave(`chat.room.${roomId}`);
    }

    roomChannels.clear();
    roomPresenceUsers.value = {};
}

function closeActiveRoom() {
    if (callActive.value) {
        endCall();
    }

    void flushUnreadProgress();
    teardownReadObserver();
    activeRoomId.value = null;
    pendingDirectUser.value = null;
    messages.value = [];
    hasMoreOlder.value = true;
    initialLoadDone.value = true;
    lastReadMessageId.value = null;
    lastReadMessageIdByOthers.value = 0;
    liveReadTimes.value.clear();
    unreadSeparatorMessageId.value = null;
    resetUnreadSession(0);
    error.value = '';
    mobileChatOpen.value = false;
    clearReply();
}

function startCall(mode) {
    if (!activeRoom.value || activeRoom.value.type !== 'direct' || directPeerDeleted.value) {
        return;
    }

    callSignals.value = [];
    incomingCallOffer.value = null;
    callPeerUser.value = activeRoom.value.peer;
    outgoingCallMode.value = mode;
    callActive.value = true;
    history.pushState({ call: true }, '', '/call');
}

function endCall() {
    outgoingCallMode.value = null;
    callActive.value = false;
    callPeerUser.value = null;
    incomingCallOffer.value = null;
    callSignals.value = [];
    clearPendingCall();

    if (window.location.pathname === '/call') {
        if (activeRoomId.value) {
            history.replaceState({ roomId: activeRoomId.value }, '', `/chat/${activeRoomId.value}`);
        } else {
            history.replaceState({}, '', '/chat');
        }
    }
}

async function openRoom(roomId, { updateUrl = false, replaceUrl = false } = {}) {
    if (!roomId || !isKnownRoom(roomId)) {
        return false;
    }

    pendingDirectUser.value = null;
    const isSameRoom = roomId === activeRoomId.value;

    if (!isSameRoom) {
        await flushUnreadProgress();
        if (!isKnownRoom(roomId)) return false;

        teardownReadObserver();
        activeRoomId.value = roomId;
        messages.value = [];
        hasMoreOlder.value = true;
        initialLoadDone.value = false;
        lastReadMessageId.value = null;
        lastReadMessageIdByOthers.value = 0;
        liveReadTimes.value.clear();
        unreadSeparatorMessageId.value = null;
        resetUnreadSession(0);
        error.value = '';
        clearReply();

        await loadMessages(roomId);
        if (activeRoomId.value !== roomId) return false;
    }

    if (updateUrl) {
        syncUrlWithRoom(roomId, { replace: replaceUrl || getRoomIdFromUrl() !== null });
    }

    if (isMobile.value) {
        mobileChatOpen.value = true;
    }

    return true;
}

function goBackToMenu() {
    if (isMobile.value && mobileChatOpen.value) {
        closeActiveRoom();
        syncUrlWithRoom(null, { replace: true });
    }
}

function handlePopState() {
    if (callActive.value) {
        endCall();
        return;
    }

    const roomId = getRoomIdFromUrl();

    if (roomId && isKnownRoom(roomId)) {
        void openRoom(roomId);
        return;
    }

    closeActiveRoom();
}

async function selectRoom(roomId) {
    if (!roomId) {
        return;
    }

    const isSameRoom = roomId === activeRoomId.value;

    if (isSameRoom && (!isMobile.value || mobileChatOpen.value)) {
        if (!isMobile.value && activeRoom.value?.type === 'global') showGroupDetails.value = true;
        return;
    }

    const opened = await openRoom(roomId, { updateUrl: true });

    if (!opened) {
        syncUrlWithRoom(null, { replace: true });
    }
}

function mapSearchUserToPeer(user) {
    const name = user.name ?? '';

    return {
        id: user.id,
        display_name: name,
        has_avatar: false,
        avatar_url: null,
        initial: name ? name.charAt(0).toUpperCase() : '?',
    };
}

function openPendingDirectChat(user) {
    pendingDirectUser.value = mapSearchUserToPeer(user);
    activeRoomId.value = null;
    messages.value = [];
    hasMoreOlder.value = false;
    initialLoadDone.value = true;
    error.value = '';
    clearReply();
    syncUrlWithRoom(null, { replace: true });

    if (isMobile.value) {
        mobileChatOpen.value = true;
    }
}

function activateRoomFromSend(data) {
    if (!data.room) {
        return;
    }

    pendingDirectUser.value = null;
    upsertRoom(data.room);
    activeRoomId.value = data.room.id;
    syncUrlWithRoom(data.room.id, { replace: true });
}

async function startDirect(user) {
    error.value = '';
    const userId = Number(user.id);

    const existing = rooms.value.find(
        (room) => room.type === 'direct' && Number(room.peer?.id) === userId,
    );

    if (existing) {
        await selectRoom(existing.id);
        return;
    }

    try {
        const response = await fetch('/api/chat-rooms/direct', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            credentials: 'same-origin',
            body: JSON.stringify({ user_id: userId }),
        });

        if (response.ok) {
            const data = await response.json();
            upsertRoom(data.room);
            await selectRoom(data.room.id);
            return;
        }

        if (response.status === 404) {
            openPendingDirectChat(user);
            return;
        }

        const data = await response.json().catch(() => ({}));
        const validationError = data.errors
            ? Object.values(data.errors).flat().join(' ')
            : null;
        throw new Error(validationError ?? data.message ?? 'Не удалось открыть диалог');
    } catch (err) {
        notifyError(err.message, 'Не удалось открыть диалог');
    }
}

function openCreateGroupModal() {
    groupError.value = '';
    showCreateGroupModal.value = true;
}

function closeCreateGroupModal() {
    if (creatingGroup.value) {
        return;
    }

    showCreateGroupModal.value = false;
    groupError.value = '';
}

async function createGroup({ name, userIds }) {
    creatingGroup.value = true;
    groupError.value = '';

    try {
        const response = await fetch('/api/chat-rooms/group', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            credentials: 'same-origin',
            body: JSON.stringify({ name, user_ids: userIds }),
        });

        if (!response.ok) {
            const data = await response.json().catch(() => ({}));
            const validationError = data.errors
                ? Object.values(data.errors).flat().join(' ')
                : null;
            throw new Error(validationError ?? data.message ?? 'Не удалось создать группу');
        }

        const data = await response.json();
        upsertRoom(data.room);
        showCreateGroupModal.value = false;
        await selectRoom(data.room.id);
    } catch (err) {
        const message = err.message ?? 'Не удалось создать группу';
        groupError.value = message;
        notifyError(message, 'Не удалось создать группу');
    } finally {
        creatingGroup.value = false;
    }
}

async function loadOlderMessages() {
    if (loadingOlder.value || !hasMoreOlder.value || messages.value.length === 0) {
        return;
    }

    const container = getMessagesContainer();

    if (!container) {
        return;
    }

    loadingOlder.value = true;

    const distanceFromBottom = container.scrollHeight - container.scrollTop;

    try {
        const roomId = activeRoomId.value;
        const data = await fetchMessages(messages.value[0].id, roomId);
        if (roomId !== activeRoomId.value) return;

        updateReadReceipts(data.last_read_message_id_by_others);

        const existingIds = new Set(messages.value.map((item) => item.id));
        const olderMessages = data.messages
            .map(mapMessage)
            .filter((item) => !existingIds.has(item.id));

        if (olderMessages.length > 0) {
            messages.value = [...olderMessages, ...messages.value];

            await nextTick();

            container.scrollTop = container.scrollHeight - distanceFromBottom;
            setupReadObserver();
        }

        hasMoreOlder.value = data.has_more;
    } catch (err) {
        notifyError(err.message, 'Не удалось загрузить старые сообщения');
    } finally {
        loadingOlder.value = false;
    }
}

function handleMessagesScroll() {
    const container = getMessagesContainer();

    if (!container || loadingOlder.value || !hasMoreOlder.value) {
        return;
    }

    const distanceFromTop = container.scrollHeight - container.scrollTop - container.clientHeight;

    if (distanceFromTop < 120) {
        loadOlderMessages();
    }
}

async function sendMessage() {
    const body = newMessage.value.trim();

    if (!body || sending.value || !canCompose.value) {
        return;
    }

    stopTyping();
    sending.value = true;
    error.value = '';

    const payload = {
        body,
        reply_to_id: replyingTo.value?.id ?? null,
    };

    if (activeRoomId.value) {
        payload.room_id = activeRoomId.value;
    } else if (pendingDirectUser.value) {
        payload.user_id = pendingDirectUser.value.id;
    }

    try {
        const response = await fetch('/api/messages', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        if (!response.ok) {
            const data = await response.json().catch(() => ({}));
            throw new Error(parseApiError(data, 'Не удалось отправить сообщение'));
        }

        const data = await response.json();
        activateRoomFromSend(data);
        appendMessage(data.message);
        newMessage.value = '';
        clearReply();
    } catch (err) {
        notifyError(err.message, 'Ошибка отправки');
    } finally {
        sending.value = false;
    }
}

function openSendModal(files) {
    if (!canCompose.value || sending.value || files.length === 0) return;

    if (files.length > 10 || files.some((file) => file.size > 2 * 1024 ** 3)) {
        notifyError('Можно прикрепить до 10 файлов размером до 2 ГБ каждый.');
        return;
    }

    closeSendModal();
    pendingAttachments.value = files.map((file) => ({
        file,
        previewUrl: isChatImage({ mime_type: file.type }) ? URL.createObjectURL(file) : null,
        upload: null,
        offset: 0,
    }));
    modalText.value = newMessage.value;
    error.value = '';
}

function closeSendModal() {
    attachmentSendController?.abort();

    for (const item of pendingAttachments.value) {
        if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
    }

    pendingAttachments.value = [];
    modalText.value = '';
    uploadProgress.value = null;
}

function removePendingAttachment(index) {
    const [item] = pendingAttachments.value.splice(index, 1);
    if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
    if (pendingAttachments.value.length === 0) closeSendModal();
}

async function postChatData(url, body, signal, fallback = 'Не удалось отправить вложения.') {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken };
    if (!(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(body);
    }

    const response = await fetch(url, { method: 'POST', headers, body, signal });
    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        const error = new Error(parseApiError(data, fallback));
        error.status = response.status;
        throw error;
    }

    return data;
}

async function sendSystemMessage(body) {
    const roomId = activeRoomId.value;
    const data = await postChatData(`/api/chat-rooms/${roomId}/system-messages`, { body }, undefined,
        'Не удалось отправить системное сообщение');
    updateRoomPreview(data.message);

    if (activeRoomId.value === roomId) appendMessage(data.message);
}

async function uploadAttachment(item, updateProgress, signal) {
    const { file } = item;
    if (!item.upload) {
        item.upload = await postChatData('/api/chat/uploads', { name: file.name, size: file.size }, signal);
    }

    for (const { offset, blob } of fileChunks(file, item.upload.chunk_size, item.offset)) {
        const part = new FormData();
        part.append('offset', String(offset));
        part.append('chunk', blob, 'chunk');

        for (let attempt = 1; ; attempt += 1) {
            try {
                const data = await postChatData(`/api/chat/uploads/${item.upload.id}`, part, signal);
                item.offset = data.offset;
                updateProgress();
                break;
            } catch (error) {
                if ([404, 410].includes(error.status)) {
                    item.upload = null;
                    item.offset = 0;
                    updateProgress();
                }

                if (signal.aborted || attempt === 3 || (error.status && error.status < 500)) throw error;
            }
        }
    }

    return item.upload.id;
}

async function sendMessageWithAttachments() {
    if (pendingAttachments.value.length === 0 || sending.value || !canCompose.value) return;

    const controller = new AbortController();
    attachmentSendController = controller;
    const target = composeTarget.value;
    const items = [...pendingAttachments.value];
    const total = items.reduce((sum, item) => sum + item.file.size, 0);
    const payload = {
        body: modalText.value.trim(),
        reply_to_id: replyingTo.value?.id ?? null,
        ...(activeRoomId.value ? { room_id: activeRoomId.value } : { user_id: pendingDirectUser.value.id }),
    };
    const updateProgress = () => {
        if (controller.signal.aborted) return;

        const uploaded = items.reduce((sum, item) => sum + item.offset, 0);
        uploadProgress.value = total ? Math.floor(uploaded * 100 / total) : 0;
    };

    sending.value = true;
    error.value = '';
    updateProgress();

    try {
        const uploadIds = [];
        for (const item of items) {
            uploadIds.push(await uploadAttachment(item, updateProgress, controller.signal));
        }

        uploadProgress.value = 100;
        const data = await postChatData('/api/messages', { ...payload, upload_ids: uploadIds }, controller.signal);

        if (target === composeTarget.value) {
            activateRoomFromSend(data);
            appendMessage(data.message);
            newMessage.value = '';
            clearReply();
            closeSendModal();
        }
    } catch (error) {
        if (!controller.signal.aborted) {
            uploadProgress.value = null;
            notifyError(error.message, 'Ошибка отправки вложений');
        }
    } finally {
        attachmentSendController = null;
        sending.value = false;
    }
}

function handleFileSelect(event) {
    openSendModal(Array.from(event.target.files ?? []));
    event.target.value = '';
}

function handlePaste(event) {
    if (!canCompose.value || sending.value || pendingAttachments.value.length) return;

    const files = Array.from(event.clipboardData?.files ?? []);
    if (files.length === 0) return;

    event.preventDefault();
    openSendModal(files);
}

function handleDragOver(event) {
    if (canCompose.value && !sending.value && Array.from(event.dataTransfer?.types ?? []).includes('Files')) {
        event.preventDefault();
        isDragging.value = true;
    }
}

function handleDragLeave(event) {
    if (event.currentTarget === event.target) {
        isDragging.value = false;
    }
}

function handleDrop(event) {
    event.preventDefault();
    isDragging.value = false;
    openSendModal(Array.from(event.dataTransfer?.files ?? []));
}

function openViewer(attachment) {
    if (attachment.video_url) {
        closeViewer();
        if (chatAudio.playing.value) chatAudio.toggle();
        viewedVideo.value = attachment;
        return;
    }

    const index = allChatImages.value.findIndex((item) => item.id === attachment.id);

    if (index === -1) {
        return;
    }

    viewerIndex.value = index;
    viewerOpen.value = true;
}

function closeViewer() {
    viewerOpen.value = false;
}

function viewerGoNewer() {
    if (viewerIndex.value > 0) {
        viewerIndex.value -= 1;
    }
}

function viewerGoOlder() {
    if (viewerIndex.value < allChatImages.value.length - 1) {
        viewerIndex.value += 1;
    }
}

function handleViewerKeydown(event) {
    if (!viewerOpen.value) {
        return;
    }

    if (event.key === 'Escape') {
        closeViewer();
    }

    if (event.key === 'ArrowLeft') {
        viewerGoNewer();
    }

    if (event.key === 'ArrowRight') {
        viewerGoOlder();
    }
}

function showContextMenu(event, payload) {
    hideRoomContextMenu();

    const message = payload?.message ?? null;
    const isCall = isCallMessage(message);

    contextMenu.value = {
        x: event.clientX,
        y: event.clientY,
        image: isCall ? null : (payload?.image ?? null),
        messageId: message?.id ?? null,
        message,
        canDelete: Boolean(message && (isSystemMessage(message)
            ? canEditRoomSettings.value
            : message.is_mine)),
        canReply: Boolean(canCompose.value && message && !message.is_system && !isCall),
        canEdit: Boolean(message?.is_mine && !message.is_system && !isCall
            && Date.now() < Date.parse(message.created_at) + 60 * 60 * 1000),
    };
}

function showContextMenuFromViewer(event, image) {
    const message = messages.value.find((item) => item.id === image.message_id);

    showContextMenu(event, {
        message: message ?? {
            id: image.message_id,
            is_mine: image.message_is_mine,
            is_system: image.message_is_system,
            user_name: null,
            body: null,
            attachments: [{ url: image.url }],
        },
        image,
    });
}

function editMessage(message) {
    hideAllContextMenus();
    editingMessage.value = message;
}

async function saveMessageEdit(body) {
    const response = await fetch(`/api/messages/${editingMessage.value.id}`, {
        method: 'PATCH',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
        },
        credentials: 'same-origin',
        body: JSON.stringify({ body }),
    });
    const data = await response.json().catch(() => ({}));

    if (!response.ok || !data.message) {
        throw new Error(data.errors?.body?.[0] ?? data.message ?? 'Не удалось изменить сообщение');
    }

    handleMessageEdited(data.message);
}

function replyToMessage(message) {
    hideAllContextMenus();
    if (!canCompose.value) return;
    replyingTo.value = message;

    nextTick(() => {
        messageInputRef.value?.focusInput?.();
    });
}

async function ensureMessageLoaded(messageId) {
    const id = Number(messageId);
    let attempts = 0;

    while (!messages.value.some((item) => item.id === id) && hasMoreOlder.value && attempts < 50) {
        attempts += 1;
        await loadOlderMessages();
    }

    return messages.value.some((item) => item.id === id);
}

function highlightMessage(messageId) {
    highlightedMessageId.value = Number(messageId);

    if (highlightTimeout) {
        clearTimeout(highlightTimeout);
    }

    highlightTimeout = setTimeout(() => {
        highlightedMessageId.value = null;
        highlightTimeout = null;
    }, 2000);
}

async function scrollToMessage(messageId) {
    const id = Number(messageId);

    if (!id) {
        return;
    }

    const found = messages.value.some((item) => item.id === id)
        ? true
        : await ensureMessageLoaded(id);

    if (!found) {
        return;
    }

    await nextTick();

    const container = getMessagesContainer();
    const element = container?.querySelector(`[data-message-id="${id}"]`);

    if (!element) {
        return;
    }

    element.scrollIntoView({ behavior: 'smooth', block: 'center' });
    highlightMessage(id);
}

function hideContextMenu() {
    contextMenu.value = null;
}

function showRoomContextMenu(event, room) {
    if (room?.type !== 'direct') {
        return;
    }

    hideContextMenu();

    roomContextMenu.value = {
        x: event.clientX,
        y: event.clientY,
        roomId: room.id,
        canDelete: true,
    };
}

function hideRoomContextMenu() {
    roomContextMenu.value = null;
}

function hideAllContextMenus() {
    hideContextMenu();
    hideRoomContextMenu();
}

function removeMessage(messageId) {
    if (Number(chatAudio.track.value?.message_id) === Number(messageId)) chatAudio.close();

    messages.value = messages.value.filter((item) => item.id !== messageId);

    if (viewerOpen.value) {
        const remainingImages = allChatImages.value;

        if (remainingImages.length === 0) {
            closeViewer();
        } else if (viewerIndex.value >= remainingImages.length) {
            viewerIndex.value = remainingImages.length - 1;
        }
    }
}

function deleteMessage(messageId) {
    hideAllContextMenus();

    deleteConfirm.value = {
        show: true,
        messageId,
        deleting: false,
    };
}

function closeDeleteConfirm() {
    if (deleteConfirm.value.deleting) {
        return;
    }

    deleteConfirm.value = {
        show: false,
        messageId: null,
        deleting: false,
    };
}

async function confirmDeleteMessage() {
    const messageId = deleteConfirm.value.messageId;

    if (!messageId || deleteConfirm.value.deleting) {
        return;
    }

    deleteConfirm.value.deleting = true;

    try {
        const response = await fetch(`/api/messages/${messageId}`, {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            const data = await response.json().catch(() => ({}));
            throw new Error(data.message ?? 'Не удалось удалить сообщение');
        }

        const data = await response.json();
        removeMessage(messageId);
        updateRoomAfterDelete(data);
        deleteConfirm.value = {
            show: false,
            messageId: null,
            deleting: false,
        };
    } catch (err) {
        notifyError(err.message, 'Ошибка удаления');
        deleteConfirm.value.deleting = false;
    }
}

function saveImage(image) {
    hideAllContextMenus();

    const link = document.createElement('a');
    link.href = image.download_url ?? image.url;
    link.download = image.original_name ?? '';
    document.body.append(link);
    link.click();
    link.remove();
}

async function copyImageToClipboard(url) {
    hideAllContextMenus();

    try {
        const response = await fetch(url, { credentials: 'same-origin' });

        if (!response.ok) {
            throw new Error('Не удалось загрузить изображение');
        }

        const blob = await response.blob();

        await navigator.clipboard.write([
            new ClipboardItem({
                [blob.type]: blob,
            }),
        ]);
    } catch (err) {
        notifyError(err.message, 'Не удалось скопировать изображение');
    }
}

function deleteRoom(roomId) {
    hideAllContextMenus();

    roomDeleteConfirm.value = {
        show: true,
        roomId,
        deleting: false,
    };
}

function closeRoomDeleteConfirm() {
    if (roomDeleteConfirm.value.deleting) {
        return;
    }

    roomDeleteConfirm.value = {
        show: false,
        roomId: null,
        deleting: false,
    };
}

function removeRoomFromList(roomId) {
    rooms.value = rooms.value.filter((item) => item.id !== roomId);
}

async function confirmDeleteRoom() {
    const roomId = roomDeleteConfirm.value.roomId;

    if (!roomId || roomDeleteConfirm.value.deleting) {
        return;
    }

    roomDeleteConfirm.value.deleting = true;

    try {
        const response = await fetch(`/api/chat-rooms/${roomId}`, {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            const data = await response.json().catch(() => ({}));
            throw new Error(data.message ?? 'Не удалось удалить чат');
        }

        const data = await response.json();
        removeRoomFromList(data.id);

        if (activeRoomId.value === data.id) {
            closeActiveRoom();
            syncUrlWithRoom(null, { replace: true });
        }

        roomDeleteConfirm.value = {
            show: false,
            roomId: null,
            deleting: false,
        };
    } catch (err) {
        notifyError(err.message, 'Ошибка удаления');
        roomDeleteConfirm.value.deleting = false;
    }
}

watch(activeRoomId, () => { viewedVideo.value = null; });

watch([viewerOpen, viewedVideo], ([imageOpen, video]) => {
    document.body.style.overflow = imageOpen || video ? 'hidden' : '';
});

watch(isMobile, (mobile) => {
    if (mobile) {
        showGroupDetails.value = false;
        mobileChatOpen.value = Boolean(activeRoomId.value || pendingDirectUser.value);
        syncUrlWithRoom(activeRoomId.value, { replace: true });
    }
});

onMounted(async () => {
    document.addEventListener('click', hideAllContextMenus);
    document.addEventListener('click', dismissChatActions);
    document.addEventListener('keydown', handleViewerKeydown);
    document.addEventListener('paste', handlePaste);
    document.addEventListener('visibilitychange', setupReadObserver);
    window.addEventListener('popstate', handlePopState);

    // Request browser notification permission (non-blocking)
    browserNotify.requestPermission();

    try {
        subscribeUserChannel();
        window.Echo.private('chat.profiles')
            .listen('.ProfileUpdated', handleProfileUpdated)
            .listen('.UserDeleted', handleUserDeleted)
            .listen('.UserRestored', handleUserRestored)
            .error((err) => {
                console.error('Echo profiles channel error', err);
            });
        await loadRooms();

        // Check for a pending call that survived page reload
        const pendingCall = restorePendingCall();

        if (pendingCall && !callActive.value) {
            // Restore the incoming call UI
            incomingCallOffer.value = pendingCall.offer;
            callPeerUser.value = pendingCall.peer;
            callActive.value = true;
            incomingCallNotification.value = { peer: pendingCall.peer };
            history.replaceState({ call: true }, '', '/call');
        }

        const urlRoomId = getRoomIdFromUrl();

        if (urlRoomId) {
            const opened = await openRoom(urlRoomId, { updateUrl: true, replaceUrl: true });

            if (!opened) {
                syncUrlWithRoom(null, { replace: true });
                initialLoadDone.value = true;
            }
        } else {
            syncUrlWithRoom(null, { replace: true });
            initialLoadDone.value = true;
        }
    } catch (err) {
        notifyError(err.message, 'Ошибка инициализации чата');
    } finally {
        appReady.value = true;
    }
});

onUnmounted(() => {
    document.removeEventListener('click', hideAllContextMenus);
    document.removeEventListener('click', dismissChatActions);
    document.removeEventListener('keydown', handleViewerKeydown);
    document.removeEventListener('paste', handlePaste);
    document.removeEventListener('visibilitychange', setupReadObserver);
    window.removeEventListener('popstate', handlePopState);
    document.body.style.overflow = '';

    if (highlightTimeout) {
        clearTimeout(highlightTimeout);
    }

    teardownReadObserver();
    closeSendModal();
    stopTyping();
    clearPeerTyping();
    leaveUserChannel();
    window.Echo.leave('chat.profiles');
    leaveAllRoomChannels();
});
</script>

<template>
    <div
        v-if="!appReady"
        class="chat-workspace flex h-dvh items-center justify-center"
    >
        <ChatSpinner size="lg" />
    </div>

    <div
        v-else
        class="chat-workspace relative flex h-dvh text-ink dark:text-canvas md:gap-3 md:p-3"
    >
        <ChatSidebar
            v-show="!isMobile || !mobileChatOpen"
            class="min-h-0 min-w-0 flex-1 md:flex-none"
            :rooms="rooms"
            :is-admin="isAdmin"
            :active-room-id="activeRoomId"
            :room-online="roomOnline"
            :incoming-call="incomingCallNotification"
            @select-room="selectRoom"
            @start-direct="startDirect"
            @open-create-group="openCreateGroupModal"
            @show-room-context-menu="showRoomContextMenu"
            @accept-incoming-call="acceptIncomingCall"
            @dismiss-incoming-call="dismissIncomingCall"
            @user-deleted="handleUserDeleted({ userId: $event })"
            @user-restored="handleUserRestored({ userId: $event })"
        >
            <ChatAudioHeader v-if="isMobile && !mobileChatOpen" />
        </ChatSidebar>

        <main
            v-show="!isMobile || mobileChatOpen"
            class="chat-conversation relative flex min-h-0 min-w-0 flex-1 flex-col md:relative"
            :class="isMobile && mobileChatOpen
                ? 'fixed inset-0 z-10'
                : ''"
            @dragover="handleDragOver"
            @dragleave="handleDragLeave"
            @drop="handleDrop"
        >
            <ChatDragOverlay :visible="isDragging" />

            <header
                v-if="isChatOpen"
                class="z-20 mx-auto flex w-full max-w-[44rem] shrink-0 items-center gap-1 border-b border-line bg-card px-3 py-1.5 pt-[max(0.375rem,env(safe-area-inset-top))] dark:border-night-line dark:bg-night-panel md:rounded-2xl md:border-0 md:px-3 md:pt-1.5 md:shadow-sm"
            >
                <div class="flex min-w-0 flex-1 items-center gap-2">
                    <button
                        v-if="isMobile && mobileChatOpen"
                        type="button"
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-line bg-canvas text-ink transition hover:bg-pale dark:border-night-line dark:bg-primary dark:text-pale dark:hover:bg-night-hover"
                        aria-label="Назад к списку чатов"
                        @click="goBackToMenu"
                    >
                        <span class="app-icon fa-solid fa-arrow-left h-5 w-5 text-[1.25rem]" aria-hidden="true"></span>
                    </button>
                    <button v-if="hasRoomDetails" ref="groupDetailsToggle" type="button"
                        class="inline-flex shrink-0 rounded-full hover:ring-2 hover:ring-sage focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sage aria-expanded:ring-2 aria-expanded:ring-sage"
                        :aria-expanded="showGroupDetails" :aria-controls="showGroupDetails ? 'group-details' : undefined"
                        :aria-label="roomDetailsLabel" :title="roomDetailsLabel"
                        @click="showGroupDetails = !showGroupDetails">
                        <ChatUserAvatar :avatar-url="activeRoom.avatar_url ?? activeRoom.peer?.avatar_url"
                            :name="activeRoom.title" :initial="activeRoom.peer?.initial"
                            :online="activeRoom.type === 'direct' && activePeerOnline" size="sm" />
                    </button>
                    <ChatUserAvatar
                        v-else
                        :avatar-url="activeRoom?.peer?.avatar_url"
                        :name="activeRoom?.title"
                        :initial="activeRoom?.peer?.initial"
                        :online="activePeerOnline"
                        size="sm"
                    />
                    <div class="min-w-0">
                        <h1 class="truncate text-base font-bold">{{ activeRoom?.title }}</h1>
                        <p v-if="activeRoom?.type === 'group'" class="text-xs text-primary dark:text-pale">
                            Участники · {{ activeRoom.members?.length ?? 0 }}
                        </p>
                        <p v-else-if="!directPeerDeleted && (peerTyping || peerStatus)" class="truncate text-xs text-primary dark:text-pale">
                            {{ peerTyping ? 'Печатает…' : peerStatus }}
                        </p>
                    </div>
                </div>

                <div v-if="canEditRoomSettings || activeRoom?.can_send_system_message" ref="chatActions" class="relative shrink-0"
                    @keydown.esc.stop.prevent="closeChatActions">
                    <button ref="chatActionsToggle" type="button"
                        class="grid size-10 place-items-center rounded-xl text-dim hover:bg-pale aria-expanded:bg-pale dark:text-pale dark:hover:bg-night-hover dark:aria-expanded:bg-night-selected"
                        :aria-expanded="chatActionsOpen" :aria-controls="chatActionsOpen ? 'chat-actions' : undefined"
                        aria-label="Действия чата" title="Действия чата" @click="chatActionsOpen = !chatActionsOpen">
                        <span class="app-icon fa-solid fa-ellipsis-vertical size-5 text-[1.25rem]" aria-hidden="true"></span>
                    </button>
                    <div v-if="chatActionsOpen" id="chat-actions"
                        class="absolute right-0 top-full z-10 mt-2 w-max rounded-xl border border-line bg-card p-1 shadow-lg dark:border-night-line dark:bg-night-raised dark:shadow-night-raised">
                        <button v-if="canEditRoomSettings" type="button"
                            class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm hover:bg-pale dark:hover:bg-night-hover"
                            @click="openGroupSettings">
                            <span class="app-icon fa-solid fa-sliders size-4 shrink-0 text-[1rem]" aria-hidden="true"></span>
                            {{ activeRoom.type === 'global' ? 'Настройки чата' : 'Настройки группы' }}
                        </button>
                        <button v-if="activeRoom?.can_send_system_message" type="button"
                            class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm hover:bg-pale dark:hover:bg-night-hover"
                            @click="openSystemMessage">
                            <span class="app-icon fa-solid fa-bullhorn size-4 shrink-0 text-[1rem]" aria-hidden="true"></span>
                            Системное сообщение
                        </button>
                    </div>
                </div>

                <!-- Call button -->
                <button
                    v-if="activeRoom?.type === 'direct' && !directPeerDeleted"
                    type="button"
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-primary transition hover:bg-pale dark:text-soft-sage dark:hover:bg-night-hover"
                    aria-label="Аудиозвонок"
                    title="Аудиозвонок"
                    @click="startCall('audio')"
                >
                    <span class="app-icon fa-solid fa-phone h-5 w-5 text-[1.25rem]" aria-hidden="true"></span>
                </button>
                <button v-if="activeRoom?.type === 'direct' && !directPeerDeleted" type="button"
                    class="grid size-9 shrink-0 place-items-center rounded-full text-primary hover:bg-pale dark:text-soft-sage dark:hover:bg-night-hover"
                    aria-label="Видеозвонок" title="Видеозвонок" @click="startCall('video')">
                    <span class="app-icon fa-solid fa-video size-5 text-[1.25rem]" aria-hidden="true"></span>
                </button>
            </header>

            <ChatAudioHeader v-if="!isMobile || mobileChatOpen" />

            <div
                v-if="!isChatOpen"
                class="flex flex-1 items-center justify-center px-4"
            >
                <p class="chat-wallpaper-hint">Выберите чат из списка{{ isMobile ? '' : ' слева' }}</p>
            </div>

            <div v-else class="relative flex min-h-0 flex-1 w-full flex-col md:items-center">
                <div
                    v-if="!initialLoadDone"
                    class="absolute inset-0 z-10 flex items-center justify-center"
                >
                    <ChatSpinner size="md" />
                </div>

                <div class="flex min-h-0 flex-1 w-full flex-col md:h-full md:max-w-[44rem]">
                    <ChatMessageList
                        ref="messageListRef"
                        :messages="messages"
                        :last-read-message-id-by-others="lastReadMessageIdByOthers"
                        :live-read-times="liveReadTimes"
                        :show-avatars="activeRoom?.type !== 'direct'"
                        :can-delete-system-messages="canEditRoomSettings"
                        :loading-older="loadingOlder"
                        :loading="!initialLoadDone"
                        :highlighted-message-id="highlightedMessageId"
                        :first-unread-message-id="unreadSeparatorMessageId"
                        @scroll="handleMessagesScroll"
                        @open-viewer="openViewer"
                        @show-context-menu="showContextMenu"
                        @scroll-to-message="scrollToMessage"
                        @start-direct-from-avatar="startDirect"
                    />
                </div>

                <div class="w-full shrink-0 md:max-w-[44rem]">
                    <p v-if="directPeerDeleted" class="rounded-xl bg-card px-4 py-3 text-center text-sm text-dim dark:bg-night-panel dark:text-soft-sage" role="status">
                        Пользователь удалён. Отправка сообщений недоступна.
                    </p>
                    <ChatMessageInput v-else
                        ref="messageInputRef"
                        :model-value="newMessage"
                        :sending="sending"
                        :error="error"
                        :pinned="isMobile && mobileChatOpen"
                        :replying-to="replyingTo"
                        @update:model-value="updateMessageDraft"
                        @send="sendMessage"
                        @file-select="handleFileSelect"
                        @cancel-reply="cancelReply"
                    />
                </div>
            </div>
        </main>

        <button v-if="showGroupDetails && hasRoomDetails && (!isMobile || mobileChatOpen)"
            type="button" class="absolute inset-0 z-30 bg-ink/30 xl:hidden"
            aria-label="Закрыть сведения о чате" tabindex="-1" @click="closeGroupDetails" />
        <ChatGroupDetails
            v-if="showGroupDetails && hasRoomDetails && (!isMobile || mobileChatOpen)"
            :key="`${activeRoomId}:${memberListRevision}`"
            :room="activeRoom"
            :current-user-id="currentUserId"
            :online-users="roomPresenceUsers[activeRoomId] ?? []"
            @close="closeGroupDetails"
            @settings="openGroupSettings"
        />

        <!-- Call overlay -->
        <div
            v-if="callActive && callPeerUser"
            class="fixed inset-0 z-50"
        >
            <ChatCall
                :key="callInstance"
                :room-id="callRoomId"
                :peer-user="callPeerUser"
                :current-user-id="currentUserId"
                :incoming-offer="incomingCallOffer"
                :outgoing-mode="outgoingCallMode"
                :signals="callSignals"
                :online="roomOnline[activeRoomId] ?? false"
                @end-call="endCall"
                @clear-pending="clearPendingCall"
                @replace-offer="replaceIncomingOffer"
            />
        </div>

        <Teleport to="body">
            <ChatToast
                :message="toastMessage"
                :visible="toastVisible"
                :type="toastType"
                @close="hideToast"
            />

            <ChatGroupSettingsModal
                v-if="showGroupSettings && canEditRoomSettings"
                :key="activeRoomId"
                :room="activeRoom"
                @close="showGroupSettings = false"
                @saved="applyGroupSettings"
            />

            <ChatEditMessageModal
                v-if="editingMessage"
                :message="editingMessage"
                :save="saveMessageEdit"
                @close="editingMessage = null"
            />

            <ChatSystemMessageModal
                v-if="showSystemMessage && activeRoom?.can_send_system_message"
                :key="activeRoomId"
                :send="sendSystemMessage"
                @close="showSystemMessage = false"
            />

            <ChatCreateGroupModal
                :show="showCreateGroupModal"
                :creating="creatingGroup"
                :error="groupError"
                @close="closeCreateGroupModal"
                @create="createGroup"
            />

            <ChatConfirmModal
                :show="deleteConfirm.show"
                title="Удалить сообщение"
                message="Вы уверены, что хотите удалить это сообщение? Это действие нельзя отменить."
                confirm-label="Удалить"
                :loading="deleteConfirm.deleting"
                @close="closeDeleteConfirm"
                @confirm="confirmDeleteMessage"
            />

            <ChatConfirmModal
                :show="roomDeleteConfirm.show"
                title="Удалить чат"
                message="Чат будет удалён только у вас. Собеседник по-прежнему увидит переписку. История сообщений до удаления не будет показана, если вы снова начнёте беседу."
                confirm-label="Удалить"
                :loading="roomDeleteConfirm.deleting"
                @close="closeRoomDeleteConfirm"
                @confirm="confirmDeleteRoom"
            />

            <ChatSendAttachmentsModal
                v-if="pendingAttachments.length"
                :items="pendingAttachments"
                :text="modalText"
                :sending="sending"
                :progress="uploadProgress"
                :publishing="uploadProgress === 100"
                :error="error"
                @close="closeSendModal"
                @remove="removePendingAttachment"
                @send="sendMessageWithAttachments"
                @update:text="modalText = $event"
            />

            <ChatImageContextMenu
                :context-menu="contextMenu"
                @copy="copyImageToClipboard"
                @save="saveImage"
                @delete="deleteMessage"
                @edit="editMessage"
                @reply="replyToMessage"
            />

            <ChatRoomContextMenu
                :context-menu="roomContextMenu"
                @delete="deleteRoom"
            />

            <ChatImageViewer
                :open="viewerOpen"
                :images="allChatImages"
                :index="viewerIndex"
                @close="closeViewer"
                @go-newer="viewerGoNewer"
                @go-older="viewerGoOlder"
                @show-context-menu="showContextMenuFromViewer"
            />
            <ChatVideoViewer
                v-if="viewedVideo"
                :attachment="viewedVideo"
                @close="viewedVideo = null"
            />
        </Teleport>
    </div>
</template>
