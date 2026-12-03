<script setup>
import { computed } from 'vue';

const props = defineProps({
    name: { type: String, required: true },
});

const formats = new Map([
    ['#d52e35', 'pdf'],
    ['#a95200', 'zip rar 7z tar gz bz2 xz tgz'],
    ['#2056a6', 'doc docx odt rtf'],
    ['#197345', 'xls xlsx ods csv tsv'],
    ['#ad421d', 'ppt pptx odp'],
    ['#475569', 'txt md log'],
    ['#6c429b', 'mp3 wav ogg opus m4a aac flac wma'],
    ['#8c396e', 'mp4 mov avi mkv webm mpeg'],
    ['#24696b', 'jpg jpeg png gif webp bmp avif svg heic tif tiff'],
    ['#46569f', 'json xml html css js ts'],
].flatMap(([color, extensions]) => extensions.split(' ').map((extension) => [extension, color])));

const extension = computed(() => {
    const dot = props.name.lastIndexOf('.');
    return dot > 0 ? props.name.slice(dot + 1).toLowerCase() : '';
});
const color = computed(() => formats.get(extension.value));
</script>

<template>
    <span class="file-icon" :style="{ backgroundColor: color }" aria-hidden="true">
        <span v-if="color">{{ extension }}</span>
        <span v-else class="file-icon-lines"></span>
    </span>
</template>

<style scoped>
.file-icon {
    position: relative;
    display: grid;
    flex-shrink: 0;
    width: 2.5rem;
    height: 2.5rem;
    place-items: end center;
    padding-bottom: 0.3rem;
    clip-path: polygon(0 0, calc(100% - 0.75rem) 0, 100% 0.75rem, 100% 100%, 0 100%);
    border-radius: 0.35rem;
    background-color: #475569;
    color: white;
    font-size: 0.6875rem;
    font-weight: 700;
    line-height: 1;
}

.file-icon::before {
    position: absolute;
    top: 0;
    right: 0;
    width: 0.75rem;
    height: 0.75rem;
    border-bottom-left-radius: 0.2rem;
    background-color: rgb(0 0 0 / 25%);
    content: '';
}

.file-icon-lines {
    width: 0.875rem;
    height: 0.375rem;
    margin-bottom: 0.3rem;
    border-block: 1px solid currentColor;
}
</style>
