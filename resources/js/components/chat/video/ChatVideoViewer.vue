<script setup>
import { computed, onBeforeUnmount, onMounted, ref, useId, useTemplateRef, watch } from 'vue';
import { formatAudioTime } from '../../../composables/useChatAudio';

defineProps({
    attachment: { type: Object, required: true },
});

const emit = defineEmits(['close']);
const dialog = useTemplateRef('dialog');
const player = useTemplateRef('player');
const video = useTemplateRef('video');
const titleId = useId();
const playing = ref(false);
const duration = ref(0);
const currentTime = ref(0);
const muted = ref(false);
const volume = ref(1);
const failed = ref(false);
const fullscreen = ref(false);
const expanded = ref(false);
const fullView = computed(() => fullscreen.value || expanded.value);
const controlsVisible = ref(true);
let hideControlsTimer;
let videoClickTimer;

const controlClass = 'grid size-9 shrink-0 cursor-pointer place-items-center rounded-full hover:bg-card/15 focus-visible:outline-soft-sage';

async function play() {
    try {
        await video.value.play();
    } catch (error) {
        if (error.name !== 'NotAllowedError' && error.name !== 'AbortError') failed.value = true;
    }
}

function togglePlayback() {
    if (video.value.paused) play();
    else video.value.pause();
}

function handleVideoClick(event) {
    clearTimeout(videoClickTimer);
    if (event.detail <= 1) {
        videoClickTimer = setTimeout(togglePlayback, 300);
    }
}

function handleVideoDoubleClick() {
    clearTimeout(videoClickTimer);
    toggleFullscreen();
}

function updateDuration() {
    duration.value = Number.isFinite(video.value.duration) ? video.value.duration : 0;
}

function updateVolume() {
    muted.value = video.value.muted;
    volume.value = video.value.volume;
}

function setVolume(value) {
    const level = Number(value);
    video.value.volume = level;
    video.value.muted = level === 0;
}

function toggleMute() {
    const silent = video.value.muted || video.value.volume === 0;
    if (video.value.volume === 0) video.value.volume = 1;
    video.value.muted = !silent;
}

async function toggleFullscreen() {
    if (fullscreen.value) {
        await document.exitFullscreen();
    } else if (expanded.value) {
        expanded.value = false;
    } else {
        try {
            await player.value.requestFullscreen();
        } catch {
            if (player.value) expanded.value = true;
        }
    }
}

function updateFullscreen() {
    fullscreen.value = document.fullscreenElement === player.value;
}

function showControls() {
    clearTimeout(hideControlsTimer);
    controlsVisible.value = true;
    if (fullView.value) {
        hideControlsTimer = setTimeout(() => { controlsVisible.value = false; }, 3000);
    }
}

watch(fullView, showControls);

function handleCancel() {
    if (expanded.value) expanded.value = false;
    else emit('close');
}

onMounted(() => {
    dialog.value.showModal();
    document.addEventListener('fullscreenchange', updateFullscreen);
    play();
});

onBeforeUnmount(() => {
    clearTimeout(hideControlsTimer);
    clearTimeout(videoClickTimer);
    document.removeEventListener('fullscreenchange', updateFullscreen);
    video.value.pause();
    video.value.removeAttribute('src');
    video.value.load();
    dialog.value.close();
});
</script>

<template>
    <dialog ref="dialog" :aria-labelledby="titleId"
        class="fixed inset-0 m-0 h-dvh max-h-none w-screen max-w-none overflow-hidden bg-transparent p-0 text-card backdrop:bg-black/90"
        @cancel.prevent="handleCancel" @keydown.capture="showControls" @keyup.capture="showControls"
        @focusin="showControls">
        <div ref="player" class="relative flex h-full flex-col"
            :class="{ 'bg-black': fullView, 'cursor-none': !controlsVisible }"
            @pointermove="showControls" @pointerdown="showControls"
            @click.self="emit('close')">
            <div class="flex items-center justify-between gap-3 px-4 py-3 transition-opacity"
                :class="{
                    'absolute inset-x-0 top-0 z-10 bg-gradient-to-b from-black/70 to-transparent': fullView,
                    'pointer-events-none opacity-0': !controlsVisible,
                }" @click.self="emit('close')">
                <p :id="titleId" class="truncate text-sm text-card/80" :title="attachment.original_name">
                    {{ attachment.original_name }}
                </p>
                <button type="button" autofocus :class="controlClass" title="Закрыть" aria-label="Закрыть"
                    @click="emit('close')">
                    <span class="app-icon fa-solid fa-xmark text-2xl" aria-hidden="true"></span>
                </button>
            </div>

            <div class="flex min-h-0 flex-1 items-center justify-center" :class="{ 'px-4': !fullView }"
                @click.self="emit('close')">
                <div class="relative flex h-full w-full items-center justify-center"
                    :class="{ 'max-w-6xl': !fullView }" @click.self="emit('close')">
                    <video ref="video" :src="attachment.video_url" playsinline disablepictureinpicture
                        class="block max-h-full max-w-full object-contain"
                        :class="{ 'h-full w-full': fullView }"
                        @click="handleVideoClick" @dblclick.prevent="handleVideoDoubleClick"
                        @play="playing = true" @pause="playing = false" @ended="playing = false"
                        @durationchange="updateDuration" @timeupdate="currentTime = $event.target.currentTime"
                        @volumechange="updateVolume" @error="failed = true" />
                    <p v-if="failed" role="status"
                        class="absolute mx-4 rounded-xl bg-night-raised px-4 py-3 text-center text-sm">
                        Не удалось воспроизвести видео
                    </p>
                </div>
            </div>

            <div class="mx-auto w-full px-4 pb-[max(0.75rem,env(safe-area-inset-bottom))] pt-3 transition-opacity"
                :class="{
                    'absolute inset-x-0 bottom-0': fullView,
                    'max-w-6xl': !fullView,
                    'pointer-events-none opacity-0': !controlsVisible,
                }" @click.self="emit('close')">
                <div class="rounded-xl border border-card/15 bg-night-raised px-3 py-2">
                    <input type="range" min="0" :max="duration" step="any" :value="currentTime"
                        :disabled="!duration || failed" aria-label="Перемотка видео"
                        class="block h-4 w-full cursor-pointer accent-soft-sage disabled:cursor-default"
                        @input="video.currentTime = Number($event.target.value)" />
                    <div class="flex items-center gap-1">
                        <button type="button" :class="controlClass" :disabled="failed"
                            :aria-label="playing ? 'Пауза' : 'Воспроизвести'"
                            :title="playing ? 'Пауза' : 'Воспроизвести'" @click="togglePlayback">
                            <span class="app-icon fa-solid" :class="playing ? 'fa-pause' : 'fa-play'" aria-hidden="true"></span>
                        </button>
                        <span class="shrink-0 text-xs tabular-nums text-card/80 sm:text-sm">
                            {{ formatAudioTime(currentTime) }} / {{ duration ? formatAudioTime(duration) : '–:––' }}
                        </span>
                        <div class="ml-auto flex items-center gap-1">
                            <button type="button" :class="controlClass" :aria-label="muted ? 'Включить звук' : 'Выключить звук'"
                                :title="muted ? 'Включить звук' : 'Выключить звук'" @click="toggleMute">
                                <span class="app-icon fa-solid" :class="muted ? 'fa-volume-xmark' : 'fa-volume-high'" aria-hidden="true"></span>
                            </button>
                            <input type="range" min="0" max="1" step="0.05" :value="muted ? 0 : volume"
                                aria-label="Громкость" class="hidden w-20 cursor-pointer accent-soft-sage sm:block"
                                @input="setVolume($event.target.value)" />
                            <button type="button" :class="controlClass"
                                :aria-label="fullView ? 'Выйти из полноэкранного режима' : 'На весь экран'"
                                :title="fullView ? 'Выйти из полноэкранного режима' : 'На весь экран'"
                                @click="toggleFullscreen">
                                <span class="app-icon fa-solid" :class="fullView ? 'fa-compress' : 'fa-expand'" aria-hidden="true"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </dialog>
</template>
