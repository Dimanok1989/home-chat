<script setup>
import { computed, inject, reactive, useId } from 'vue';
import { chatAudioKey, formatAudioTime } from '../../../composables/useChatAudio';
import { formatFileSize, formatVideoFormat, isChatImage } from '../../../utils/chatAttachments';
import ChatFileIcon from './ChatFileIcon.vue';

const props = defineProps({
    attachments: { type: Array, required: true },
});

const emit = defineEmits(['openViewer', 'imageContextMenu']);
const images = computed(() => props.attachments.filter(isChatImage));
const files = computed(() => props.attachments.filter((item) => !isChatImage(item)));
const { track, playing, currentTime, durations, failed, rememberDuration, toggle, seek } = inject(chatAudioKey);
const fileMenuId = useId();
const videoDurations = reactive(new Map());

function positionFileMenu(event) {
    const button = event.currentTarget;
    const menu = button.popoverTargetElement;
    const { top, right, bottom } = button.getBoundingClientRect();
    const openAbove = window.innerHeight - bottom < 56;

    menu.style.inset = openAbove
        ? `auto ${window.innerWidth - right}px ${window.innerHeight - top + 4}px auto`
        : `${bottom + 4}px ${window.innerWidth - right}px auto auto`;
}

const metadataObservers = new WeakMap();
const vMediaMetadata = {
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
    <div class="space-y-1.5" :class="images.length ? ($slots['image-overlay'] ? '' : 'mb-1') : 'my-1'">
        <div v-if="images.length" class="relative overflow-hidden rounded-[calc(var(--radius-2xl)-1px)]"
            :class="images.length > 1 ? 'grid w-[min(60vw,28rem)] grid-cols-2 gap-0.5' : 'w-fit max-w-full'">
            <button v-for="(image, index) in images" :key="image.id" type="button"
                class="block min-w-0 overflow-hidden bg-ink/5 dark:bg-card/5"
                :class="{ 'col-span-2': images.length > 1 && images.length % 2 !== 0 && index === images.length - 1 }"
                @click="emit('openViewer', image)"
                @contextmenu.stop.prevent="emit('imageContextMenu', $event, image)">
                <img :src="image.url" :alt="image.original_name" loading="lazy"
                    class="block"
                    :class="images.length > 1 ? 'h-28 w-full object-cover sm:h-40' : 'max-h-80 max-w-full object-contain'" />
            </button>
            <slot name="image-overlay" />
        </div>

        <div v-for="file in files" :key="file.id"
            class="relative w-[min(62vw,24rem)] rounded-xl bg-ink/5 p-2 text-left dark:bg-card/5">
            <a v-if="!file.video_url && !file.audio_url && !file.mime_type?.startsWith('audio/')"
                :href="file.download_url ?? file.url" :aria-label="`Скачать ${file.original_name}`"
                class="absolute inset-0 cursor-pointer rounded-xl hover:bg-primary/5 dark:hover:bg-card/5"
                download />
            <div class="flex items-center gap-2">
                <button v-if="file.audio_url" type="button"
                    class="grid size-9 shrink-0 cursor-pointer place-items-center rounded-full bg-primary text-card hover:bg-primary"
                    :aria-label="`${track?.id === file.id && playing ? 'Пауза' : 'Прослушать'}: ${file.original_name}`"
                    @click="toggle(file)">
                    <span class="app-icon fa-solid size-5 text-[1.25rem]" :class="track?.id === file.id && playing ? 'fa-pause' : 'fa-play'" aria-hidden="true"></span>
                </button>
                <button v-else-if="file.video_url" type="button"
                    class="shrink-0 cursor-pointer rounded-md hover:brightness-110 focus-visible:outline-primary"
                    :aria-label="`Воспроизвести: ${file.original_name}`"
                    @click="emit('openViewer', file)">
                    <ChatFileIcon :name="file.original_name" video>
                        <span class="block h-4 w-3.5 bg-current [clip-path:polygon(0_0,100%_50%,0_100%)]" aria-hidden="true"></span>
                    </ChatFileIcon>
                </button>
                <ChatFileIcon v-else :name="file.original_name" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium" :title="file.original_name">{{ file.original_name }}</p>
                    <div v-if="track?.id === file.id && !failed && (playing || currentTime > 0)"
                        class="flex items-center gap-2 text-xs tabular-nums text-ink dark:text-soft-sage">
                        <span>{{ formatAudioTime(currentTime) }}</span>
                        <input type="range" min="0" :max="durations.get(file.id) ?? 0" step="any"
                            :value="currentTime" :disabled="!durations.get(file.id)" :aria-label="`Перемотать ${file.original_name}`"
                            class="h-4 min-w-0 flex-1 accent-primary dark:accent-soft-sage"
                            @input="seek($event.target.value)" />
                    </div>
                    <p v-else class="text-xs tabular-nums text-ink dark:text-soft-sage">
                        <template v-if="file.audio_url">{{ formatAudioTime(durations.get(file.id)) }} · </template>{{ formatFileSize(file.size) }}
                        <template v-if="file.video_url"> · {{ formatVideoFormat(file) }} · {{ formatAudioTime(videoDurations.get(file.id)) }}</template>
                    </p>
                </div>
                <button type="button" :popovertarget="`${fileMenuId}-${file.id}`"
                    :aria-label="`Действия с файлом ${file.original_name}`" title="Действия с файлом"
                    class="relative grid size-9 shrink-0 cursor-pointer place-items-center rounded-full text-primary hover:bg-primary/10 dark:text-pale dark:hover:bg-night-hover"
                    @click="positionFileMenu">
                    <span class="app-icon fa-solid fa-ellipsis-vertical size-5 text-[1.25rem]" aria-hidden="true"></span>
                </button>
                <div :id="`${fileMenuId}-${file.id}`" popover
                    class="fixed m-0 min-w-36 rounded-lg border border-line bg-card p-1 shadow-lg dark:border-night-line dark:bg-night-raised">
                    <a :href="file.download_url ?? file.url" :aria-label="`Загрузить ${file.original_name}`"
                        class="flex items-center gap-2 rounded-md px-3 py-2 text-left text-sm text-ink hover:bg-pale dark:text-pale dark:hover:bg-night-hover"
                        download @click="$event.currentTarget.parentElement.hidePopover()">
                        <span class="app-icon fa-solid fa-download size-4 shrink-0 text-sm/none" aria-hidden="true"></span>
                        <span>Загрузить</span>
                    </a>
                </div>
            </div>

            <audio v-if="file.audio_url && !durations.has(file.id) && track?.id !== file.id"
                v-media-metadata="file.audio_url" hidden preload="metadata"
                @loadedmetadata="rememberDuration(file.id, $event.target.duration)" />
            <video v-if="file.video_url && !videoDurations.has(file.id)"
                v-media-metadata="file.video_url" hidden preload="metadata" playsinline
                @loadedmetadata="videoDurations.set(file.id, $event.target.duration)" />
            <p v-if="track?.id === file.id && failed" class="mt-1 text-xs text-primary dark:text-soft-sage" role="status">
                Не удалось воспроизвести аудио
            </p>
        </div>
    </div>
</template>
