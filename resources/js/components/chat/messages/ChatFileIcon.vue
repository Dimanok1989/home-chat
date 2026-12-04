<script setup>
import { computed } from 'vue';

const props = defineProps({
    name: { type: String, required: true },
    video: Boolean,
});

const videoColor = '#8c396e';
const formats = new Map([
    ['#d52e35', 'pdf'],
    ['#a95200', 'zip rar 7z tar gz bz2 xz tgz'],
    ['#2056a6', 'doc docx odt rtf'],
    ['#197345', 'xls xlsx ods csv tsv'],
    ['#ad421d', 'ppt pptx odp'],
    ['#475569', 'txt md log'],
    ['#6c429b', 'mp3 wav ogg opus m4a aac flac wma'],
    [videoColor, 'mp4 mov avi mkv webm mpeg'],
    ['#24696b', 'jpg jpeg png gif webp bmp avif svg heic tif tiff'],
    ['#46569f', 'json xml html css js ts'],
].flatMap(([color, extensions]) => extensions.split(' ').map((extension) => [extension, color])));

const extension = computed(() => {
    const dot = props.name.lastIndexOf('.');
    return dot > 0 ? props.name.slice(dot + 1).toLowerCase() : '';
});
const color = computed(() => props.video ? videoColor : formats.get(extension.value));
</script>

<template>
    <span
        class="grid size-10 shrink-0 place-content-center justify-items-center gap-0.5 rounded-md bg-dim text-white"
        :style="{ backgroundColor: color }"
        aria-hidden="true"
    >
        <slot>
            <span class="fa-solid fa-file-lines" :class="color ? 'text-sm' : 'text-xl'"></span>
            <span v-if="color" class="text-[0.6875rem] font-bold leading-none">{{ extension }}</span>
        </slot>
    </span>
</template>
