<script setup>
import { computed, inject } from 'vue';
import { chatAudioKey, formatAudioTime } from '../../../composables/useChatAudio';

const {
    track, playing, currentTime, durations, failed, muted, repeat, rate, previous, next,
    toggle, seek, close, toggleMute, toggleRepeat, changeRate,
} = inject(chatAudioKey);

const duration = computed(() => durations.get(track.value?.id));
const buttonClass = 'grid size-7 shrink-0 place-items-center rounded-full hover:bg-slate-100 disabled:opacity-30 disabled:hover:bg-transparent dark:hover:bg-slate-700 sm:size-8';
</script>

<template>
    <section v-if="track" aria-label="Аудиоплеер"
        class="mx-auto w-full max-w-[44rem] shrink-0 bg-white dark:bg-gray-900 md:my-1 md:rounded-2xl md:shadow-sm">
        <div class="flex items-center gap-0.5 px-1.5 py-1 text-slate-900 dark:text-slate-100 sm:gap-1">
            <button type="button" :class="buttonClass" aria-label="Предыдущий трек" title="Предыдущий трек"
                :disabled="!previous" @click="toggle(previous)">
                <svg viewBox="0 0 24 24" class="size-4" fill="currentColor" aria-hidden="true">
                    <path d="M3 5h2v14H3zM20 5 7 12l13 7z" />
                </svg>
            </button>
            <button type="button" :class="buttonClass" :aria-label="playing ? 'Пауза' : 'Воспроизвести'" @click="toggle()">
                <svg viewBox="0 0 24 24" class="size-5" fill="currentColor" aria-hidden="true">
                    <path :d="playing ? 'M6 4h4v16H6zM14 4h4v16h-4z' : 'M7 4v16l13-8z'" />
                </svg>
            </button>
            <button type="button" :class="buttonClass" aria-label="Следующий трек" title="Следующий трек"
                :disabled="!next" @click="toggle(next)">
                <svg viewBox="0 0 24 24" class="size-4" fill="currentColor" aria-hidden="true">
                    <path d="M19 5h2v14h-2zM4 5l13 7-13 7z" />
                </svg>
            </button>

            <div class="min-w-0 flex-1 pl-1">
                <p class="truncate text-sm font-semibold" :title="track.original_name">{{ track.original_name }}</p>
                <p v-if="failed" role="status" class="truncate text-xs text-red-600 dark:text-red-400">Не удалось воспроизвести аудио</p>
                <p v-else class="text-xs tabular-nums text-slate-500 dark:text-slate-400">
                    {{ formatAudioTime(currentTime) }} / {{ formatAudioTime(duration) }}
                </p>
            </div>

            <button type="button" :class="buttonClass" :aria-label="muted ? 'Включить звук' : 'Выключить звук'"
                :aria-pressed="muted" @click="toggleMute">
                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2"
                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 9h4l5-4v14l-5-4H3z" />
                    <path :d="muted ? 'm16 9 5 6m0-6-5 6' : 'M16 9a4 4 0 0 1 0 6m3-9a8 8 0 0 1 0 12'" />
                </svg>
            </button>
            <button type="button" :class="buttonClass" class="min-w-9 text-xs font-medium"
                :aria-label="`Скорость ${rate}×. Изменить скорость`" @click="changeRate">{{ rate }}×</button>
            <button type="button" :class="[buttonClass, repeat && 'text-teal-700 dark:text-teal-300']"
                aria-label="Повтор трека" :aria-pressed="repeat" @click="toggleRepeat">
                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2"
                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m16 2 4 4-4 4M20 6H7a4 4 0 0 0-4 4m5 12-4-4 4-4m-4 4h13a4 4 0 0 0 4-4" />
                </svg>
            </button>
            <button type="button" :class="buttonClass" aria-label="Закрыть аудиоплеер" @click="close">
                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2"
                    stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" /></svg>
            </button>
        </div>

        <input type="range" min="0" :max="duration ?? 0" step="any" :value="currentTime" :disabled="!duration"
            aria-label="Позиция воспроизведения" class="mx-2 mb-1 block h-3 w-[calc(100%-1rem)] accent-teal-700 dark:accent-teal-400"
            @input="seek($event.target.value)" />
    </section>
</template>
