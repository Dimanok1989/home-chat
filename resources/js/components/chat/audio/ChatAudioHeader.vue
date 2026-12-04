<script setup>
import { computed, inject } from 'vue';
import { chatAudioKey, formatAudioTime } from '../../../composables/useChatAudio';

const {
    track, playing, currentTime, durations, failed, muted, volume, repeat, rate, previous, next,
    toggle, seek, close, toggleMute, setVolume, toggleRepeat, changeRate,
} = inject(chatAudioKey);

const duration = computed(() => durations.get(track.value?.id));
const buttonClass = 'grid size-7 shrink-0 place-items-center rounded-full hover:bg-pale disabled:opacity-30 disabled:hover:bg-transparent dark:hover:bg-night-hover sm:size-8';
</script>

<template>
    <section v-if="track" aria-label="Аудиоплеер"
        class="mx-auto w-full max-w-[44rem] shrink-0 bg-card dark:bg-night-panel md:my-1 md:rounded-2xl md:shadow-sm">
        <div class="flex items-center gap-0.5 px-1.5 py-1 text-ink dark:text-canvas sm:gap-1">
            <button type="button" :class="buttonClass" aria-label="Предыдущий трек" title="Предыдущий трек"
                :disabled="!previous" @click="toggle(previous)">
                <span class="app-icon fa-solid fa-backward-step size-4 text-[1rem]" aria-hidden="true"></span>
            </button>
            <button type="button" :class="buttonClass" :aria-label="playing ? 'Пауза' : 'Воспроизвести'" @click="toggle()">
                <span class="app-icon fa-solid size-5 text-[1.25rem]" :class="playing ? 'fa-pause' : 'fa-play'" aria-hidden="true"></span>
            </button>
            <button type="button" :class="buttonClass" aria-label="Следующий трек" title="Следующий трек"
                :disabled="!next" @click="toggle(next)">
                <span class="app-icon fa-solid fa-forward-step size-4 text-[1rem]" aria-hidden="true"></span>
            </button>

            <div class="min-w-0 flex-1 pl-1">
                <p class="truncate text-sm font-semibold" :title="track.original_name">{{ track.original_name }}</p>
                <p v-if="failed" role="status" class="truncate text-xs text-primary dark:text-soft-sage">Не удалось воспроизвести аудио</p>
                <p v-else class="text-xs tabular-nums text-dim dark:text-soft-sage">
                    {{ formatAudioTime(currentTime) }} / {{ formatAudioTime(duration) }}
                </p>
            </div>

            <div class="group/volume relative shrink-0">
                <button type="button" :class="buttonClass" aria-label="Отключение звука"
                    :aria-pressed="muted" @click="toggleMute">
                    <span class="app-icon fa-solid size-4 text-[1rem]" :class="muted ? 'fa-volume-xmark' : 'fa-volume-high'" aria-hidden="true"></span>
                </button>
                <div class="absolute top-full left-1/2 z-10 hidden -translate-x-1/2 pt-2 group-hover/volume:block group-focus-within/volume:block">
                    <div class="rounded-full bg-card px-2 py-3 shadow-md dark:bg-night-panel">
                        <input type="range" min="0" max="1" step="0.01" :value="muted ? 0 : volume"
                            aria-label="Громкость" class="block h-24 w-4 accent-primary [direction:rtl] [writing-mode:vertical-lr] dark:accent-soft-sage"
                            @input="setVolume($event.target.value)" />
                    </div>
                </div>
            </div>
            <button type="button" :class="buttonClass" class="min-w-9 text-xs font-medium"
                :aria-label="`Скорость ${rate}×. Изменить скорость`" @click="changeRate">{{ rate }}×</button>
            <button type="button" :class="[buttonClass, repeat && 'bg-pale text-primary ring-1 ring-inset ring-primary dark:bg-night-hover dark:text-soft-sage dark:ring-soft-sage']"
                aria-label="Повтор трека" :aria-pressed="repeat" title="Повтор трека" @click="toggleRepeat">
                <span class="app-icon fa-solid fa-repeat size-4 text-[1rem]" aria-hidden="true"></span>
            </button>
            <button type="button" :class="buttonClass" aria-label="Закрыть аудиоплеер" @click="close">
                <span class="app-icon fa-solid fa-xmark size-4 text-[1rem]" aria-hidden="true"></span>
            </button>
        </div>

        <input type="range" min="0" :max="duration ?? 0" step="any" :value="currentTime" :disabled="!duration"
            aria-label="Позиция воспроизведения" class="mx-2 mb-1 block h-3 w-[calc(100%-1rem)] accent-primary dark:accent-soft-sage"
            @input="seek($event.target.value)" />
    </section>
</template>
