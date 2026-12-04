<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps({
    roomId: {
        type: Number,
        default: null,
    },
    peerUser: {
        type: Object,
        default: null,
    },
    currentUserId: {
        type: Number,
        required: true,
    },
    incomingOffer: {
        type: Object,
        default: null,
    },
    outgoingMode: {
        type: String,
        default: null,
    },
    signals: {
        type: Array,
        required: true,
    },
    online: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['end-call', 'clear-pending', 'replace-offer']);

const DEFAULT_ICE = [{ urls: 'stun:stun.l.google.com:19302' }];
const RING_TIMEOUT = 45_000;
const CONNECTION_TIMEOUT = 25_000;
const RECOVERY_TIMEOUT = 20_000;

const callPhase = ref('idle'); // idle | pre-call | calling | ringing | connected | ended
const localStream = ref(null);
const remoteStream = ref(null);
const peerConnection = ref(null);
const isMuted = ref(false);
const isSpeakerOn = ref(true);
const isCameraOn = ref(true);
const isVideoCall = ref(false);
const callDuration = ref(0);
const endReason = ref(null); // 'rejected' | 'busy' | 'ended' | null
const isConnecting = ref(false);
const isReconnecting = ref(false);
const audioBlocked = ref(false);
const cameraUnavailable = ref(false);
const peerVideoLive = ref(false);
const peerVideoEnabled = ref(true);
const isPeerCameraOn = computed(() => peerVideoLive.value && peerVideoEnabled.value);
let callId = props.incomingOffer?.call_id;
let isCaller = !props.incomingOffer;
let startedAt = 0;
let phaseTimer;
let restartTimer;
let recoveryTimer;
let restartAttempted = false;
let restartPending = false;
let closed = false;
let inviteSent = !isCaller;
let localCandidates = [];
let descriptionPublished = false;
let signalCursor = 0;
let durationInterval = null;
let remoteAudio = null;
/** @type {RTCIceCandidateInit[]} */
let pendingIceCandidates = [];
/** @type {{ stop: () => void }|null} */
let ringbackTone = null;

const peerName = computed(() => props.peerUser?.display_name ?? 'Собеседник');
const peerInitial = computed(() => props.peerUser?.initial ?? '?');

const isPreCall = computed(() => callPhase.value === 'pre-call');
const isIncoming = computed(() => callPhase.value === 'ringing');
const isCalling = computed(() => callPhase.value === 'calling');
const isConnected = computed(() => callPhase.value === 'connected');
const isEnded = computed(() => callPhase.value === 'ended');
const isCallActive = computed(() => callPhase.value === 'calling' || callPhase.value === 'connected');

const statusText = computed(() => {
    switch (callPhase.value) {
        case 'pre-call': return 'Готов к звонку';
        case 'calling': return isConnecting.value ? 'Подключение…' : 'Ожидание ответа…';
        case 'ringing': return isVideoCall.value ? 'Входящий видеозвонок' : 'Входящий аудиозвонок';
        case 'connected': return isReconnecting.value ? 'Восстанавливаем связь…' : formatDuration(callDuration.value);
        case 'ended': {
            switch (endReason.value) {
                case 'rejected': return `${peerName.value} отклонил(а) вызов`;
                case 'busy': return `${peerName.value} сейчас разговаривает`;
                case 'media': return 'Нет доступа к микрофону';
                case 'unsupported': return 'Звонки недоступны в этом браузере или без HTTPS';
                case 'connection': return 'Не удалось установить или восстановить связь';
                case 'signal': return 'Сервер звонков недоступен. Попробуйте ещё раз';
                case 'timeout': return 'Время ожидания ответа истекло';
                case 'ended': return 'Звонок завершён';
                default: return 'Звонок завершён';
            }
        }
        default: return '';
    }
});

function formatDuration(seconds) {
    const m = Math.floor(seconds / 60);
    const s = seconds % 60;
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
}

function startDurationTimer() {
    startedAt = Date.now();
    durationInterval = setInterval(() => {
        callDuration.value = Math.floor((Date.now() - startedAt) / 1000);
    }, 1000);
}

function stopDurationTimer() {
    if (durationInterval) {
        clearInterval(durationInterval);
        durationInterval = null;
    }
}

/**
 * Start a ringback tone (audible ringing) for the caller while waiting
 * for the callee to answer. Uses the Web Audio API to generate a
 * European-style double-ring pattern (0.4s tone, 0.2s pause, 0.4s tone, 2s pause).
 * The tone is played through the local audio output (not sent to the peer).
 */
function startRingbackTone() {
    stopRingbackTone();

    try {
        const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        let timeoutId = null;
        let stopped = false;

        function playRing() {
            if (stopped) return;

            // Create oscillator for the ring tone (440Hz sine wave)
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            osc.type = 'sine';
            osc.frequency.value = 440;
            gain.gain.value = 0.3;
            osc.connect(gain);
            gain.connect(audioCtx.destination);

            const now = audioCtx.currentTime;
            // First pulse: 0.4s
            osc.start(now);
            gain.gain.setValueAtTime(0.3, now);
            gain.gain.setValueAtTime(0, now + 0.4);
            // Second pulse: 0.2s pause, then 0.4s
            gain.gain.setValueAtTime(0.3, now + 0.6);
            gain.gain.setValueAtTime(0, now + 1.0);
            osc.stop(now + 1.0);

            osc.onended = () => {
                osc.disconnect();
                gain.disconnect();
            };

            // Schedule next ring cycle after 2s pause (total cycle: ~3s)
            if (!stopped) {
                timeoutId = setTimeout(playRing, 3000);
            }
        }

        // Resume AudioContext if suspended (autoplay policy)
        if (audioCtx.state === 'suspended') {
            audioCtx.resume().then(playRing).catch(() => {});
        } else {
            playRing();
        }

        ringbackTone = {
            stop: () => {
                stopped = true;
                if (timeoutId) {
                    clearTimeout(timeoutId);
                    timeoutId = null;
                }
                audioCtx.close().catch(() => {});
            },
        };
    } catch (err) {
        console.warn('[ChatCall] Failed to start ringback tone:', err);
    }
}

/**
 * Start an incoming ringtone for the callee to indicate an incoming call.
 * Plays a melodic "Динь-дилинь-дилинь... Динь-дилинь-дилинь" pattern:
 * - "Динь": 880Hz (A5), 0.15s
 * - "дилинь": 660Hz (E5), 0.15s
 * - "дилинь": 660Hz (E5), 0.15s
 * - Pause ~1.5s, then repeat
 * Uses the Web Audio API — no external files needed.
 */
function startIncomingRingtone() {
    stopRingbackTone();

    try {
        const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        let timeoutId = null;
        let stopped = false;

        function playRingCycle() {
            if (stopped) return;

            const now = audioCtx.currentTime;
            const vol = 0.2;

            // Helper to play a single tone at a given time offset
            function playTone(freq, startOffset, duration) {
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.type = 'sine';
                osc.frequency.value = freq;
                gain.gain.setValueAtTime(vol, now + startOffset);
                gain.gain.exponentialRampToValueAtTime(0.001, now + startOffset + duration);
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start(now + startOffset);
                osc.stop(now + startOffset + duration);
                osc.onended = () => {
                    osc.disconnect();
                    gain.disconnect();
                };
            }

            // "Динь" — 880Hz, 0.15s
            playTone(880, 0, 0.15);
            // "дилинь" — 660Hz, 0.15s (starts 0.2s after first)
            playTone(660, 0.2, 0.15);
            // "дилинь" — 660Hz, 0.15s (starts 0.4s after first)
            playTone(660, 0.4, 0.15);

            // Schedule next cycle after ~1.6s pause (total cycle: ~2s)
            if (!stopped) {
                timeoutId = setTimeout(playRingCycle, 2000);
            }
        }

        // Resume AudioContext if suspended (autoplay policy)
        if (audioCtx.state === 'suspended') {
            audioCtx.resume().then(playRingCycle).catch(() => {});
        } else {
            playRingCycle();
        }

        ringbackTone = {
            stop: () => {
                stopped = true;
                if (timeoutId) {
                    clearTimeout(timeoutId);
                    timeoutId = null;
                }
                audioCtx.close().catch(() => {});
            },
        };
    } catch (err) {
        console.warn('[ChatCall] Failed to start incoming ringtone:', err);
    }
}

function stopRingbackTone() {
    if (ringbackTone) {
        ringbackTone.stop();
        ringbackTone = null;
    }
}

/**
 * Play a short ascending two-tone chime ("ding-dong") to signal
 * that the call has been connected (callee answered).
 * Uses the Web Audio API — no external files needed.
 */
function playConnectedChime() {
    try {
        const audioCtx = new (window.AudioContext || window.webkitAudioContext)();

        // First tone: 523Hz (C5) — "ding" (0.15s)
        const osc1 = audioCtx.createOscillator();
        const gain1 = audioCtx.createGain();
        osc1.type = 'sine';
        osc1.frequency.value = 523;
        gain1.gain.setValueAtTime(0.25, audioCtx.currentTime);
        gain1.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + 0.15);
        osc1.connect(gain1);
        gain1.connect(audioCtx.destination);
        osc1.start(audioCtx.currentTime);
        osc1.stop(audioCtx.currentTime + 0.15);

        // Second tone: 659Hz (E5) — "dong" (0.25s), starts 0.15s after first
        const osc2 = audioCtx.createOscillator();
        const gain2 = audioCtx.createGain();
        osc2.type = 'sine';
        osc2.frequency.value = 659;
        gain2.gain.setValueAtTime(0.25, audioCtx.currentTime + 0.15);
        gain2.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + 0.4);
        osc2.connect(gain2);
        gain2.connect(audioCtx.destination);
        osc2.start(audioCtx.currentTime + 0.15);
        osc2.stop(audioCtx.currentTime + 0.4);

        // Cleanup: close context after both tones finish
        setTimeout(() => {
            audioCtx.close().catch(() => {});
        }, 500);
    } catch (err) {
        // AudioContext may not be available — non-critical
        console.warn('[ChatCall] Failed to play connected chime:', err);
    }
}

/**
 * Play a short descending two-tone chime ("dong-ding") to signal
 * that the call has ended. This is the reverse of the connected chime.
 * Uses the Web Audio API — no external files needed.
 */
function playDisconnectedChime() {
    try {
        const audioCtx = new (window.AudioContext || window.webkitAudioContext)();

        // First tone: 659Hz (E5) — "dong" (0.25s)
        const osc1 = audioCtx.createOscillator();
        const gain1 = audioCtx.createGain();
        osc1.type = 'sine';
        osc1.frequency.value = 659;
        gain1.gain.setValueAtTime(0.25, audioCtx.currentTime);
        gain1.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + 0.25);
        osc1.connect(gain1);
        gain1.connect(audioCtx.destination);
        osc1.start(audioCtx.currentTime);
        osc1.stop(audioCtx.currentTime + 0.25);

        // Second tone: 523Hz (C5) — "ding" (0.15s), starts 0.25s after first
        const osc2 = audioCtx.createOscillator();
        const gain2 = audioCtx.createGain();
        osc2.type = 'sine';
        osc2.frequency.value = 523;
        gain2.gain.setValueAtTime(0.25, audioCtx.currentTime + 0.25);
        gain2.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + 0.4);
        osc2.connect(gain2);
        gain2.connect(audioCtx.destination);
        osc2.start(audioCtx.currentTime + 0.25);
        osc2.stop(audioCtx.currentTime + 0.4);

        // Cleanup: close context after both tones finish
        setTimeout(() => {
            audioCtx.close().catch(() => {});
        }, 500);
    } catch (err) {
        // AudioContext may not be available — non-critical
        console.warn('[ChatCall] Failed to play disconnected chime:', err);
    }
}

async function getLocalStream() {
    const devices = navigator.mediaDevices;
    if (!devices?.getUserMedia || !window.RTCPeerConnection) {
        endCall('unsupported');
        return null;
    }

    let stream;
    try {
        try {
            stream = await devices.getUserMedia({ audio: true, video: isVideoCall.value });
        } catch (error) {
            if (closed) return null;
            if (!isVideoCall.value) throw error;
            stream = await devices.getUserMedia({ audio: true });
            cameraUnavailable.value = true;
            isCameraOn.value = false;
        }
    } catch {
        endCall('media');
        return null;
    }

    if (closed) {
        stream.getTracks().forEach((track) => track.stop());
        return null;
    }
    for (const track of stream.getTracks()) {
        track.enabled = track.kind === 'audio' ? !isMuted.value : isCameraOn.value;
        if (track.kind === 'video') {
            track.onended = () => {
                if (closed) return;
                cameraUnavailable.value = true;
                isCameraOn.value = false;
                if (isConnected.value) notifyCameraState();
            };
        }
    }
    localStream.value = stream;
    return stream;
}

function toggleCamera() {
    isCameraOn.value = !isCameraOn.value;
    localStream.value?.getVideoTracks().forEach((track) => {
        track.enabled = isCameraOn.value;
    });
    if (isConnected.value) notifyCameraState();
}

function notifyCameraState() {
    if (isVideoCall.value) {
        sendAuxiliarySignal('camera-state', { enabled: isCameraOn.value });
    }
}

async function playRemoteAudio() {
    const audio = remoteAudio;
    if (!audio?.srcObject || !isSpeakerOn.value) return;
    try {
        await audio.play();
        if (remoteAudio === audio) audioBlocked.value = false;
    } catch {
        if (remoteAudio === audio && isSpeakerOn.value) audioBlocked.value = true;
    }
}

async function getIceServers() {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 3000);
    try {
        const response = await fetch('/api/call/ice', {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });
        if (response.ok) return (await response.json()).iceServers ?? DEFAULT_ICE;
    } catch {
        // Direct connections can still work when the configuration endpoint is unavailable.
    } finally {
        clearTimeout(timeout);
    }
    return DEFAULT_ICE;
}

function createPeerConnection(iceServers) {
    const pc = new RTCPeerConnection({ iceServers });
    peerConnection.value = pc;

    pc.onicecandidate = ({ candidate }) => {
        if (closed || !candidate?.candidate) return;
        const payload = { candidate: candidate.toJSON() };
        if (descriptionPublished) sendAuxiliarySignal('ice-candidate', payload);
        else localCandidates.push(payload);
    };

    const stream = new MediaStream();
    pc.ontrack = ({ track }) => {
        if (closed) return;
        stream.addTrack(track);
        remoteStream.value = stream;
        if (track.kind === 'video') {
            const updateVideo = () => {
                peerVideoLive.value = track.readyState === 'live' && !track.muted;
            };
            track.onmute = updateVideo;
            track.onunmute = updateVideo;
            track.onended = updateVideo;
            updateVideo();
        } else {
            remoteAudio ??= new Audio();
            remoteAudio.srcObject = stream;
            remoteAudio.muted = !isSpeakerOn.value;
            void playRemoteAudio();
        }
    };

    pc.onconnectionstatechange = () => updateConnectionState(pc);
    pc.oniceconnectionstatechange = () => updateConnectionState(pc);
    return pc;
}

function updateConnectionState(pc) {
    if (closed) return;
    if (pc.connectionState === 'connected') {
        clearTimeout(phaseTimer);
        clearTimeout(restartTimer);
        clearTimeout(recoveryTimer);
        restartAttempted = false;
        isReconnecting.value = false;
        if (!isConnected.value) {
            callPhase.value = 'connected';
            stopRingbackTone();
            playConnectedChime();
            startDurationTimer();
        }
        notifyCameraState();
        return;
    }

    const failed = pc.connectionState === 'failed' || pc.iceConnectionState === 'failed';
    const disconnected = pc.connectionState === 'disconnected' || pc.iceConnectionState === 'disconnected';
    if (!isConnected.value || (!failed && !disconnected)) return;

    if (!isReconnecting.value) {
        isReconnecting.value = true;
        recoveryTimer = setTimeout(() => endCall('connection'), RECOVERY_TIMEOUT);
    }
    if (!isCaller || restartAttempted) return;
    clearTimeout(restartTimer);
    restartTimer = setTimeout(() => restartIce(pc), failed ? 0 : 3500);
}

async function restartIce(pc) {
    if (closed || !isReconnecting.value || pc.signalingState !== 'stable') return;
    restartAttempted = true;
    restartPending = true;
    try {
        await publishDescription(pc, await pc.createOffer({ iceRestart: true }), { restart: true });
    } catch (error) {
        if (!closed) console.warn('[ChatCall] ICE restart signal failed:', error);
    }
}

function applyIceCandidate(pc, candidate) {
    pc.addIceCandidate(candidate).catch((error) => {
        if (!closed) console.warn('[ChatCall] ICE candidate rejected:', error.name);
    });
}

async function setRemoteDescription(pc, type, sdp) {
    const description = sdp.endsWith('\n') ? sdp : `${sdp}\r\n`;
    await pc.setRemoteDescription({ type, sdp: description });
    if (closed) return;
    const candidates = pendingIceCandidates;
    pendingIceCandidates = [];
    for (const candidate of candidates) applyIceCandidate(pc, candidate);
}

async function publishDescription(pc, description, payload = {}) {
    descriptionPublished = false;
    await pc.setLocalDescription(description);
    if (closed) return;
    await sendSignal(description.type, { ...payload, sdp: description.sdp });
    if (closed) {
        if (description.type === 'offer' && !payload.restart) {
            sendAuxiliarySignal('hangup', { reason: endReason.value }, { keepalive: true });
        }
        return;
    }
    descriptionPublished = true;
    for (const candidate of localCandidates) sendAuxiliarySignal('ice-candidate', candidate);
    localCandidates = [];
}

function schedulePhaseTimeout(reason, timeout) {
    clearTimeout(phaseTimer);
    phaseTimer = setTimeout(() => endCall(reason), timeout);
}

async function startCall(video = false) {
    if (!isPreCall.value) return;
    isVideoCall.value = video;
    callId = globalThis.crypto?.randomUUID?.();
    await setupCall();
}

async function acceptCall() {
    if (!isIncoming.value) return;
    emit('clear-pending');
    stopRingbackTone();
    await setupCall();
}

async function setupCall() {
    callPhase.value = 'calling';
    isConnecting.value = true;
    schedulePhaseTimeout('connection', RING_TIMEOUT);

    const configuration = getIceServers();
    const stream = await getLocalStream();
    if (!stream || closed) return;
    try {
        const iceServers = await configuration;
        if (closed) return;
        const pc = createPeerConnection(iceServers);
        for (const track of stream.getTracks()) pc.addTrack(track, stream);

        if (isCaller) {
            if (isVideoCall.value && !stream.getVideoTracks().length) {
                pc.addTransceiver('video', { direction: 'recvonly' });
            }
            const offer = await pc.createOffer();
            if (closed) return;
            inviteSent = true;
            isConnecting.value = false;
            schedulePhaseTimeout('timeout', RING_TIMEOUT);
            await publishDescription(pc, offer, { video: isVideoCall.value });
            if (!closed && !isConnecting.value && !isConnected.value) startRingbackTone();
        } else {
            await setRemoteDescription(pc, 'offer', pendingOffer.sdp);
            if (closed) return;
            await publishDescription(pc, await pc.createAnswer());
        }
    } catch (error) {
        if (closed) return;
        console.error('[ChatCall] Call setup failed:', error.name);
        endCall(error.name === 'CallSignalError' ? 'signal' : 'connection');
    }
}

function rejectCall() {
    endCall('rejected');
}

function endCall(reason = 'ended', received = false, unmounting = false) {
    if (closed) return;
    closed = true;
    const wasAnswered = startedAt > 0;
    const duration = wasAnswered ? Math.floor((Date.now() - startedAt) / 1000) : 0;
    endReason.value = reason;
    if (received && isCaller && reason === 'timeout') saveCallHistory(wasAnswered, duration);
    if (inviteSent && !received) {
        sendAuxiliarySignal('hangup', { reason }, { keepalive: true });
        if (isCaller || reason === 'rejected' || wasAnswered) saveCallHistory(wasAnswered, duration);
    }

    cleanupMedia();
    if (unmounting) return;
    emit('clear-pending');
    if (wasAnswered) playDisconnectedChime();
    if (reason === 'ended' || (reason === 'rejected' && !received)) {
        emit('end-call');
    } else {
        callPhase.value = 'ended';
    }
}

function cleanupMedia() {
    clearTimeout(phaseTimer);
    clearTimeout(restartTimer);
    clearTimeout(recoveryTimer);
    peerConnection.value?.close();
    peerConnection.value = null;
    localStream.value?.getTracks().forEach((track) => track.stop());
    localStream.value = null;
    if (remoteAudio) {
        remoteAudio.pause();
        remoteAudio.srcObject = null;
        remoteAudio = null;
    }
    remoteStream.value = null;
    localCandidates = [];
    pendingIceCandidates = [];
    stopDurationTimer();
    stopRingbackTone();
}

function saveCallHistory(wasAnswered, duration) {
    const roomId = props.roomId;
    if (!roomId) return;

    const callerUserId = Number(isCaller ? props.currentUserId : props.peerUser.id);

    fetch('/api/call/history', {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
        },
        credentials: 'same-origin',
        body: JSON.stringify({
            room_id: roomId,
            caller_user_id: callerUserId,
            duration: duration,
            was_answered: wasAnswered,
            video: isVideoCall.value,
        }),
    }).then((response) => {
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
    }).catch((err) => {
        console.error('[ChatCall] Failed to save call history:', err);
    });
}

function toggleMute() {
    const newMuted = !isMuted.value;
    isMuted.value = newMuted;

    if (localStream.value) {
        localStream.value.getAudioTracks().forEach((track) => {
            track.enabled = !newMuted;
        });
    }
}

function toggleSpeaker() {
    isSpeakerOn.value = !isSpeakerOn.value;
    if (remoteAudio) {
        remoteAudio.muted = !isSpeakerOn.value;
    }
    if (isSpeakerOn.value) void playRemoteAudio();
}

function goBack() {
    if (closed) emit('end-call');
    else endCall();
}

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
let pendingOffer = props.incomingOffer;

async function sendSignal(type, payload, { keepalive = false } = {}) {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 8000);
    try {
        const response = await fetch('/api/call/signal', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            credentials: 'same-origin',
            keepalive,
            signal: controller.signal,
            body: JSON.stringify({
                target_user_id: props.peerUser.id,
                type,
                payload: { call_id: callId, ...payload },
            }),
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
    } catch (cause) {
        const error = new Error(`Could not send ${type}`, { cause });
        error.name = 'CallSignalError';
        throw error;
    } finally {
        clearTimeout(timeout);
    }
}

function sendAuxiliarySignal(type, payload, options) {
    sendSignal(type, payload, options).catch((error) => {
        console.warn('[ChatCall]', error.message);
    });
}

async function handleCallSignal(data) {
    if (closed || Number(data.caller_user_id) !== Number(props.peerUser.id)) return;

    if (data.type === 'offer' && !data.restart) {
        if (data.call_id === callId && pendingOffer) return;
        if (isPreCall.value || (isCaller && isCalling.value && Number(props.currentUserId) > Number(props.peerUser.id))) {
            if (isCalling.value) endCall('ended', true, true);
            emit('replace-offer', data);
        } else if (isConnected.value && data.call_id !== callId) {
            sendAuxiliarySignal('hangup', { reason: 'busy', call_id: data.call_id });
        }
        return;
    }
    if (data.call_id !== callId) return;

    const pc = peerConnection.value;
    switch (data.type) {
        case 'offer':
            if (!pc || isCaller || !isConnected.value || pc.signalingState !== 'stable') return;
            await setRemoteDescription(pc, 'offer', data.sdp);
            if (!closed) await publishDescription(pc, await pc.createAnswer(), { restart: true });
            break;
        case 'answer':
            if (!pc || pc.signalingState !== 'have-local-offer' || Boolean(data.restart) !== restartPending) return;
            if (!data.restart) {
                isConnecting.value = true;
                stopRingbackTone();
                schedulePhaseTimeout('connection', CONNECTION_TIMEOUT);
            }
            await setRemoteDescription(pc, 'answer', data.sdp);
            restartPending = false;
            break;
        case 'ice-candidate':
            if (!data.candidate?.candidate) return;
            if (pc?.remoteDescription && !restartPending) applyIceCandidate(pc, data.candidate);
            else if (pendingIceCandidates.length < 128) pendingIceCandidates.push(data.candidate);
            break;
        case 'hangup':
            endCall(data.reason || 'ended', true);
            break;
        case 'camera-state':
            peerVideoEnabled.value = data.enabled === true;
            break;
    }
}

function receiveOffer(offer) {
    callId = offer.call_id;
    inviteSent = true;
    isCaller = false;
    pendingOffer = offer;
    isVideoCall.value = Boolean(offer.video);
    callPhase.value = 'ringing';
    schedulePhaseTimeout('timeout', RING_TIMEOUT);
    startIncomingRingtone();
}

let signalChain = Promise.resolve();
watch(() => props.signals.length, () => {
    while (signalCursor < props.signals.length) {
        const signal = props.signals[signalCursor++];
        signalChain = signalChain.then(() => handleCallSignal(signal)).catch((error) => {
            if (closed) return;
            console.warn('[ChatCall] Failed to apply signal:', signal.type, error.name);
            if (!signal.restart) endCall('connection');
        });
    }
}, { immediate: true });

onMounted(() => {
    if (pendingOffer) {
        receiveOffer(pendingOffer);
        return;
    }

    callPhase.value = 'pre-call';
    if (props.outgoingMode) void startCall(props.outgoingMode === 'video');
});

onUnmounted(() => endCall('ended', false, true));
</script>

<template>
    <section
        aria-label="Звонок"
        class="relative isolate flex h-full flex-col items-center justify-center overflow-hidden bg-slate-950 px-4 text-slate-100"
        :class="isVideoCall && isCallActive
            ? 'bg-[radial-gradient(ellipse_at_top,#19344a,transparent_70%)]'
            : 'bg-[radial-gradient(ellipse_at_top,#154b49,transparent_68%)]'"
    >
        <video
            v-if="isVideoCall && remoteStream && isCallActive"
            v-show="isPeerCameraOn"
            autoplay
            playsinline
            muted
            class="absolute inset-0 h-full w-full object-contain"
            :srcObject="remoteStream"
        ></video>

        <div
            class="z-10 flex max-w-full items-center gap-3 text-center"
            :class="isVideoCall && isCallActive && isPeerCameraOn
                ? 'absolute top-4 rounded-2xl bg-slate-950/85 px-4 py-2 shadow-lg backdrop-blur-md'
                : 'mb-7 flex-col px-2'"
        >
            <div
                v-if="!isVideoCall || !isCallActive || !isPeerCameraOn"
                class="mb-2 flex size-24 items-center justify-center overflow-hidden rounded-full bg-primary text-4xl font-semibold text-card ring-4 ring-line/20"
            >
                <img v-if="peerUser?.avatar_url" :src="peerUser.avatar_url" alt="" class="h-full w-full object-cover" />
                <span v-else>{{ peerInitial }}</span>
            </div>
            <div class="min-w-0">
                <h2 class="truncate text-xl font-semibold">{{ peerName }}</h2>
                <p class="mt-1 text-sm tabular-nums text-pale" role="status">{{ statusText }}</p>
                <p v-if="isVideoCall && isConnected && !isReconnecting && !isPeerCameraOn" class="mt-1 text-xs text-pale">
                    {{ peerVideoEnabled ? 'Видео собеседника недоступно' : 'Камера собеседника выключена' }}
                </p>
            </div>
        </div>

        <!-- Pre-call screen (outgoing, waiting for user to start) -->
        <div v-if="isPreCall" class="flex flex-col items-center gap-6">
            <template v-if="online">
                <div class="flex items-center gap-8">
                    <!-- Audio call button -->
                    <div class="flex flex-col items-center gap-3">
                        <button
                            type="button"
                            class="flex h-20 w-20 items-center justify-center rounded-full bg-sage text-card shadow-lg transition hover:bg-primary hover:scale-105 active:scale-95"
                            aria-label="Начать звонок"
                            @click="startCall()"
                        >
                            <span class="app-icon fa-solid fa-phone h-9 w-9 text-[2.25rem]" aria-hidden="true"></span>
                        </button>
                        <span class="text-sm font-medium text-pale">
                            Аудиозвонок
                        </span>
                    </div>

                    <!-- Video call button -->
                    <div class="flex flex-col items-center gap-3">
                        <button
                            type="button"
                            class="flex h-20 w-20 items-center justify-center rounded-full bg-sage text-card shadow-lg transition hover:bg-primary hover:scale-105 active:scale-95"
                            aria-label="Начать видео звонок"
                            @click="startCall(true)"
                        >
                            <span class="app-icon fa-solid fa-video h-9 w-9 text-[2.25rem]" aria-hidden="true"></span>
                        </button>
                        <span class="text-sm font-medium text-pale">
                            Видеозвонок
                        </span>
                    </div>
                </div>
            </template>
            <template v-else>
                <p class="text-center text-lg font-medium text-pale">
                    Пользователь не в сети
                </p>
            </template>

            <button
                type="button"
                class="mt-2 rounded-lg bg-card px-6 py-2 text-sm font-medium text-ink shadow transition hover:bg-pale dark:bg-primary dark:text-pale dark:hover:bg-ink"
                @click="goBack"
            >
                Отмена
            </button>
        </div>

        <!-- Local video (picture-in-picture, bottom-right corner) -->
        <div
            v-if="isVideoCall && localStream?.getVideoTracks().length && !cameraUnavailable && isCallActive"
            class="absolute bottom-28 right-4 z-10 h-28 w-20 overflow-hidden rounded-2xl border border-white/30 bg-slate-900 shadow-xl sm:h-40 sm:w-32"
        >
            <video
                autoplay
                playsinline
                muted
                class="h-full w-full -scale-x-100 object-cover"
                :class="isCameraOn ? '' : 'hidden'"
                :srcObject="localStream"
            ></video>
            <div
                v-if="!isCameraOn"
                class="flex h-full w-full items-center justify-center bg-gray-800"
            >
                <span class="app-icon fa-solid fa-video-slash h-8 w-8 text-dim text-[2rem]" aria-hidden="true"></span>
            </div>
        </div>

        <div v-if="isCallActive && (cameraUnavailable || (audioBlocked && isSpeakerOn))"
            class="z-20 mx-4 flex max-w-full flex-wrap items-center justify-center gap-2 rounded-xl bg-slate-900/90 px-3 py-2 text-center text-sm text-slate-100">
            <span v-if="cameraUnavailable" role="status">Камера недоступна. Микрофон подключён.</span>
            <button v-if="audioBlocked && isSpeakerOn" type="button"
                class="rounded-lg bg-primary px-3 py-1.5 font-semibold hover:bg-primary"
                @click="playRemoteAudio">
                Воспроизвести звук
            </button>
        </div>

        <!-- Call controls -->
        <div
            v-if="!isPreCall && !isEnded"
            class="absolute bottom-4 left-1/2 z-10 flex max-w-[calc(100%-1rem)] -translate-x-1/2 items-center justify-center gap-2 rounded-3xl border border-white/10 bg-slate-900/90 p-2 shadow-xl backdrop-blur-md sm:gap-4 sm:p-3"
        >
            <!-- Mute button -->
            <button
                type="button"
                class="flex size-11 shrink-0 items-center justify-center rounded-full transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-soft-sage disabled:opacity-50 sm:size-14"
                :class="isMuted
                    ? 'bg-primary text-card shadow-lg hover:bg-primary'
                    : 'bg-card text-ink shadow hover:bg-pale dark:bg-primary dark:text-pale dark:hover:bg-ink'"
                aria-label="Микрофон"
                :aria-pressed="!isMuted"
                :title="isMuted ? 'Включить микрофон' : 'Выключить микрофон'"
                @click="toggleMute"
            >
                <span v-if="!isMuted" class="app-icon fa-solid fa-microphone h-6 w-6 text-[1.5rem]" aria-hidden="true"></span>
                <span v-else class="app-icon fa-solid fa-microphone-slash h-6 w-6 text-[1.5rem]" aria-hidden="true"></span>
            </button>

            <!-- Camera toggle button (during ringing and active call) -->
            <button
                v-if="isVideoCall"
                type="button"
                class="flex size-11 shrink-0 items-center justify-center rounded-full transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-soft-sage disabled:opacity-50 sm:size-14"
                :class="isCameraOn
                    ? 'bg-card text-ink shadow hover:bg-pale dark:bg-primary dark:text-pale dark:hover:bg-ink'
                    : 'bg-primary text-card shadow-lg hover:bg-primary'"
                aria-label="Камера"
                :aria-pressed="isCameraOn"
                :disabled="cameraUnavailable"
                :title="isCameraOn ? 'Выключить камеру' : 'Включить камеру'"
                @click="toggleCamera"
            >
                <span v-if="isCameraOn" class="app-icon fa-solid fa-video h-6 w-6 text-[1.5rem]" aria-hidden="true"></span>
                <span v-else class="app-icon fa-solid fa-video-slash h-6 w-6 text-[1.5rem]" aria-hidden="true"></span>
            </button>

            <!-- End / Reject call button -->
            <button
                type="button"
                class="flex h-16 w-16 items-center justify-center rounded-full bg-red-500 text-white shadow-lg transition hover:bg-red-600 active:bg-red-700 focus-visible:outline-white"
                :class="isIncoming ? 'animate-pulse' : ''"
                :aria-label="isIncoming ? 'Отклонить звонок' : 'Завершить звонок'"
                @click="isIncoming ? rejectCall() : endCall()"
            >
                <span class="app-icon fa-solid fa-phone-slash h-7 w-7 text-[1.75rem]" aria-hidden="true"></span>
            </button>

            <!-- Accept call button (incoming) -->
            <button
                v-if="isIncoming"
                type="button"
                class="flex h-16 w-16 items-center justify-center rounded-full bg-green-600 text-white shadow-lg transition hover:bg-green-700 active:bg-green-800 animate-pulse"
                aria-label="Принять звонок"
                @click="acceptCall"
            >
                <span class="app-icon fa-solid fa-phone h-7 w-7 text-[1.75rem]" aria-hidden="true"></span>
            </button>

            <!-- Speaker button -->
            <button
                type="button"
                class="flex size-11 shrink-0 items-center justify-center rounded-full transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-soft-sage disabled:opacity-50 sm:size-14"
                :class="!isSpeakerOn
                    ? 'bg-primary text-card shadow-lg hover:bg-primary'
                    : 'bg-card text-ink shadow hover:bg-pale dark:bg-primary dark:text-pale dark:hover:bg-ink'"
                aria-label="Звук собеседника"
                :aria-pressed="isSpeakerOn"
                :title="isSpeakerOn ? 'Выключить звук' : 'Включить звук'"
                @click="toggleSpeaker"
            >
                <span v-if="isSpeakerOn" class="app-icon fa-solid fa-volume-high h-6 w-6 text-[1.5rem]" aria-hidden="true"></span>
                <span v-else class="app-icon fa-solid fa-volume-xmark h-6 w-6 text-[1.5rem]" aria-hidden="true"></span>
            </button>
        </div>

        <!-- Back button (after call ended) -->
        <button
            v-if="isEnded"
            type="button"
            class="mt-8 rounded-lg bg-card px-6 py-2 text-sm font-medium text-ink shadow transition hover:bg-pale dark:bg-primary dark:text-pale dark:hover:bg-ink"
            @click="goBack"
        >
            Вернуться в чат
        </button>
    </section>
</template>
