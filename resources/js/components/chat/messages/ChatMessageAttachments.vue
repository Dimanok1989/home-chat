<script setup>
import { computed } from 'vue';
import { formatFileSize, isChatImage } from '../../../utils/chatAttachments';

const props = defineProps({
    attachments: { type: Array, required: true },
});

const emit = defineEmits(['openViewer', 'imageContextMenu']);
const images = computed(() => props.attachments.filter(isChatImage));
const files = computed(() => props.attachments.filter((item) => !isChatImage(item)));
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
            class="flex w-[min(62vw,24rem)] items-center gap-2 rounded-xl bg-slate-950/5 p-2 text-left dark:bg-white/5">
            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-teal-700 text-white" aria-hidden="true">
                <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round">
                    <path d="M6 3h7l5 5v13H6zM13 3v6h5M9 13h6m-6 4h6" />
                </svg>
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium" :title="file.original_name">{{ file.original_name }}</p>
                <p class="text-xs text-slate-600 dark:text-slate-400">{{ formatFileSize(file.size) }}</p>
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
    </div>
</template>
