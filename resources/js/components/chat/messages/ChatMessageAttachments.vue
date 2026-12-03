<script setup>
import { computed, inject } from 'vue';
import { chatAudioKey, formatAudioTime } from '../../../composables/useChatAudio';
import { formatFileSize, isChatImage } from '../../../utils/chatAttachments';
import ChatFileIcon from './ChatFileIcon.vue';

const props = defineProps({
    attachments: { type: Array, required: true },
});

const emit = defineEmits(['openViewer', 'imageContextMenu']);
const images = computed(() => props.attachments.filter(isChatImage));
const files = computed(() => props.attachments.filter((item) => !isChatImage(item)));
const { track, playing, currentTime, durations, failed, rememberDuration, toggle, seek } = inject(chatAudioKey);

const metadataObservers = new WeakMap();
const vAudioMetadata = {
    mounted(element, { value }) {
        const load = () => { element.src = value; };
        if (typeof IntersectionObserver === 'undefined') {
            load();
            return;
        }

        const observer = new IntersectionObserver(([entry]) => {
            if (entry.isIntersecting) {
                load();
                observer.disconnect();
            }
        });
        observer.observe(element.parentElement);
        metadataObservers.set(element, observer);
    },
    unmounted(element) {
        metadataObservers.get(element)?.disconnect();
        element.removeAttribute('src');
        element.load();
    },
};
</script>

<template>
    <div class="my-1 space-y-1.5">
        <div v-if="images.length" class="max-w-[28rem] overflow-hidden rounded-xl"
            :class="images.length > 1 ? 'grid w-[min(60vw,28rem)] grid-cols-2 gap-0.5' : ''">
            <button v-for="(image, index) in images" :key="image.id" type="button"
                class="block min-w-0 overflow-hidden bg-slate-950/5 dark:bg-white/5"
                :class="{ 'col-span-2': images.length > 1 && images.length % 2 !== 0 && index === images.length - 1 }"
                @click="emit('openViewer', image)"
                @contextmenu.stop.prevent="emit('imageContextMenu', $event, image)">
                <img :src="image.url" :alt="image.original_name" loading="lazy"
                    class="block"
                    :class="images.length > 1 ? 'h-28 w-full object-cover sm:h-40' : 'max-h-80 max-w-full object-contain'" />
            </button>
        </div>

        <div v-for="file in files" :key="file.id"
            class="w-[min(62vw,24rem)] rounded-xl bg-slate-950/5 p-2 text-left dark:bg-white/5">
            <div class="flex items-center gap-2">
                <button v-if="file.audio_url" type="button"
                    class="grid size-9 shrink-0 cursor-pointer place-items-center rounded-full bg-teal-700 text-white hover:bg-teal-800"
                    :aria-label="`${track?.id === file.id && playing ? 'Пауза' : 'Прослушать'}: ${file.original_name}`"
                    @click="toggle(file)">
                    <svg viewBox="0 0 24 24" class="size-5" fill="currentColor" aria-hidden="true">
                        <path :d="track?.id === file.id && playing ? 'M6 4h4v16H6zM14 4h4v16h-4z' : 'M7 4v16l13-8z'" />
                    </svg>
                </button>
                <ChatFileIcon v-else :name="file.original_name" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium" :title="file.original_name">{{ file.original_name }}</p>
                    <div v-if="track?.id === file.id && !failed && (playing || currentTime > 0)"
                        class="flex items-center gap-2 text-xs tabular-nums text-slate-600 dark:text-slate-400">
                        <span>{{ formatAudioTime(currentTime) }}</span>
                        <input type="range" min="0" :max="durations.get(file.id) ?? 0" step="any"
                            :value="currentTime" :disabled="!durations.get(file.id)" :aria-label="`Перемотать ${file.original_name}`"
                            class="h-4 min-w-0 flex-1 accent-teal-700 dark:accent-teal-400"
                            @input="seek($event.target.value)" />
                    </div>
                    <p v-else class="text-xs tabular-nums text-slate-600 dark:text-slate-400">
                        <template v-if="file.audio_url">{{ formatAudioTime(durations.get(file.id)) }} · </template>{{ formatFileSize(file.size) }}
                    </p>
                </div>
                <a :href="file.download_url ?? file.url" :aria-label="`Скачать ${file.original_name}`" title="Скачать"
                    class="grid size-9 shrink-0 place-items-center rounded-full text-teal-800 hover:bg-teal-700/10 dark:text-teal-300"
                    download>
                    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.8"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4" />
                    </svg>
                </a>
            </div>

            <audio v-if="file.audio_url && !durations.has(file.id) && track?.id !== file.id"
                v-audio-metadata="file.audio_url" hidden preload="metadata"
                @loadedmetadata="rememberDuration(file.id, $event.target.duration)" />
            <p v-if="track?.id === file.id && failed" class="mt-1 text-xs text-red-600 dark:text-red-400" role="status">
                Не удалось воспроизвести аудио
            </p>
        </div>
    </div>
</template>
