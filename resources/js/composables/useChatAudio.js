import { computed, onUnmounted, reactive, ref, watch } from 'vue';

export const chatAudioKey = Symbol('chatAudio');

export function formatAudioTime(seconds) {
    if (!Number.isFinite(seconds)) return '–:––';

    const total = Math.floor(seconds);
    return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
}

export function useChatAudio(roomId, messages) {
    const media = new Audio();
    const track = ref(null);
    const playing = ref(false);
    const currentTime = ref(0);
    const durations = reactive(new Map());
    const failed = ref(false);
    const muted = ref(false);
    const volume = ref(media.volume);
    const repeat = ref(false);
    const rate = ref(1);
    const neighbors = ref({});
    const trackInCurrentChat = computed(() => track.value && track.value.roomId === roomId.value);
    const previous = computed(() => trackInCurrentChat.value ? neighbors.value.previous : null);
    const next = computed(() => trackInCurrentChat.value ? neighbors.value.next : null);

    function rememberDuration(id, duration) {
        if (Number.isFinite(duration) && duration > 0) durations.set(id, duration);
    }

    function updateDuration() {
        if (track.value) rememberDuration(track.value.id, media.duration);
    }

    media.addEventListener('durationchange', updateDuration);
    media.addEventListener('timeupdate', () => { currentTime.value = media.currentTime; });
    media.addEventListener('play', () => { playing.value = true; });
    media.addEventListener('pause', () => { playing.value = false; });
    media.addEventListener('error', () => { if (track.value) failed.value = true; });

    async function play() {
        const requestedTrack = track.value;
        failed.value = false;
        try {
            await media.play();
        } catch (error) {
            if (track.value === requestedTrack && error.name !== 'AbortError') failed.value = true;
        }
    }

    function toggle(file = track.value) {
        if (!file) return;

        if (track.value?.id === file.id) {
            if (!media.paused) media.pause();
            else play();
            return;
        }

        track.value = { ...file, roomId: roomId.value };
        currentTime.value = 0;
        playing.value = false;
        media.src = file.audio_url;
        media.playbackRate = rate.value;
        play();
    }

    function seek(value) {
        if (Number.isFinite(media.duration)) media.currentTime = Number(value);
    }

    function close() {
        track.value = null;
        playing.value = false;
        currentTime.value = 0;
        media.pause();
        media.removeAttribute('src');
        media.load();
    }

    function toggleMute() {
        muted.value = media.muted = !muted.value;
    }

    function setVolume(value) {
        const level = Number(value);
        if (level > 0) volume.value = media.volume = level;
        muted.value = media.muted = level === 0;
    }

    function toggleRepeat() {
        repeat.value = media.loop = !repeat.value;
    }

    function changeRate() {
        rate.value = media.playbackRate = rate.value === 2 ? 1 : rate.value + 0.25;
    }

    watch([track, roomId, () => messages.value.length], async ([file], _, onCleanup) => {
        neighbors.value = {};
        if (!file || !trackInCurrentChat.value) return;

        const controller = new AbortController();
        onCleanup(() => controller.abort());
        try {
            const response = await fetch(`${file.audio_url}/neighbors`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            if (!response.ok) return;
            const data = await response.json();
            if (!controller.signal.aborted) neighbors.value = data;
        } catch {
            // Playback works independently of the adjacent tracks request.
        }
    }, { flush: 'sync' });

    onUnmounted(close);

    return {
        track, playing, currentTime, durations, failed, muted, volume, repeat, rate, previous, next,
        rememberDuration, toggle, seek, close, toggleMute, setVolume, toggleRepeat, changeRate,
    };
}
