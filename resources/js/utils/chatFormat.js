import { isChatImage } from './chatAttachments';

export function formatTime(isoString) {
    if (!isoString) {
        return '';
    }

    return new Date(isoString).toLocaleTimeString([], {
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function formatDateTime(isoString) {
    if (!isoString) {
        return '';
    }

    return new Date(isoString).toLocaleString([], {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function formatDate(isoString) {
    if (!isoString) {
        return '';
    }

    const date = new Date(isoString);
    const now = new Date();
    const messageDay = calendarDayKey(isoString);
    const todayDay = localDayKey(now);
    const yesterday = new Date(now);
    yesterday.setDate(yesterday.getDate() - 1);
    const yesterdayDay = localDayKey(yesterday);

    if (messageDay === todayDay) {
        return 'Сегодня';
    }

    if (messageDay === yesterdayDay) {
        return 'Вчера';
    }

    const options = date.getFullYear() === now.getFullYear()
        ? { day: 'numeric', month: 'long' }
        : { day: 'numeric', month: 'long', year: 'numeric' };

    return date.toLocaleDateString([], options);
}

function localDayKey(date) {
    return `${date.getFullYear()}-${date.getMonth()}-${date.getDate()}`;
}

function calendarDayKey(isoString) {
    if (!isoString) {
        return '';
    }

    return localDayKey(new Date(isoString));
}

export function shouldShowDateSeparator(messages, index) {
    const message = messages[index];

    if (!message || isSystemMessage(message)) {
        return false;
    }

    const messageDay = calendarDayKey(message.created_at);

    for (let i = index - 1; i >= 0; i -= 1) {
        if (isSystemMessage(messages[i])) {
            continue;
        }

        return calendarDayKey(messages[i].created_at) !== messageDay;
    }

    return true;
}

export function isSystemMessage(message) {
    if (typeof message.is_system === 'boolean') {
        return message.is_system;
    }

    return !message.user_name;
}

const CALL_BODY_PREFIX = '\u{1F4DE}';
const VIDEO_CALL_BODY_PREFIX = '\u{1F4F9}';

/**
 * Check if a message is a call history message.
 * The body starts with 📞 for audio or 📹 for video.
 */
export function isCallMessage(message) {
    return [CALL_BODY_PREFIX, VIDEO_CALL_BODY_PREFIX].some((prefix) => message?.body?.startsWith(prefix));
}

/**
 * Parse a call message body and return display info.
 *
 * @param {object} message
 * @param {boolean} message.is_mine - Whether the message belongs to the current user
 * @param {string} message.body - The message body (e.g. "📞 02:34" or "📞 Звонок был отклонен")
 * @returns {{ label: string, duration: string|null, isVideo: boolean }|null}
 */
export function parseCallMessage(message) {
    if (!isCallMessage(message)) return null;

    const isVideo = message.body.startsWith(VIDEO_CALL_BODY_PREFIX);
    const prefix = isVideo ? VIDEO_CALL_BODY_PREFIX : CALL_BODY_PREFIX;
    const body = message.body.slice(prefix.length).trim();
    const isOutgoing = message.is_mine;

    // Check if it's a rejected call (body contains "Звонок был отклонен")
    if (body.includes('Звонок был отклонен')) {
        return {
            label: 'Звонок был отклонен',
            duration: null,
            isVideo,
        };
    }

    // Check if it's a cancelled call (caller hung up before answer)
    if (body.includes('Звонок был отменен')) {
        return {
            label: 'Звонок был отменен',
            duration: null,
            isVideo,
        };
    }

    // Answered call — body contains the duration (e.g. "02:34")
    return {
        label: isOutgoing ? 'Исходящий звонок' : 'Входящий звонок',
        duration: body,
        isVideo,
    };
}

/**
 * Parse a registration system message body and extract the user info.
 * Format: "Новый пользователь [[Name|id]] зарегистрировался."
 *
 * @param {string} body
 * @returns {{ name: string, id: number }|null}
 */
export function parseRegistrationMessage(body) {
    if (!body) return null;

    const match = body.match(/Новый пользователь \[\[(.+?)\|(\d+)\]\] зарегистрировался\./);
    if (!match) return null;

    return {
        name: match[1],
        id: Number(match[2]),
    };
}

export function buildMessagePreview(message) {
    let body = message?.body;
    const attachments = message?.attachments ?? [];

    if (body) {
        if (isSystemMessage(message)) {
            body = body.replace(/\[\[((?:(?!\]\]).)+?)\|[0-9]+\]\]/gs, '$1');
        }

        return body.length > 80 ? `${body.slice(0, 80)}…` : body;
    }

    if (attachments.length === 1) {
        const [attachment] = attachments;
        return isChatImage(attachment) ? 'Фото' : attachment.original_name ?? 'Вложение';
    }

    if (attachments.length > 1) {
        const label = attachments.every(isChatImage) ? 'Фото' : 'Вложения';
        return `${label} · ${attachments.length}`;
    }

    return '';
}
