<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({
    preview: { type: Object, required: true },
    isMine: { type: Boolean, default: false },
});

const imageFailed = ref(false);
watch(() => props.preview.image_url, () => { imageFailed.value = false; });

const hostname = computed(() => {
    try {
        return new URL(props.preview.url).hostname.replace(/^www\./, '');
    } catch {
        return props.preview.url;
    }
});
</script>

<template>
    <a :href="preview.url" target="_blank" rel="noopener noreferrer"
        class="my-1.5 flex max-w-[24rem] items-start gap-2.5 rounded-lg border-l-[3px] border-teal-600 p-2 no-underline transition dark:border-teal-400"
        :class="isMine
            ? 'bg-teal-700/10 hover:bg-teal-700/15 dark:bg-teal-300/10 dark:hover:bg-teal-300/15'
            : 'bg-slate-100 hover:bg-slate-200 dark:bg-slate-900/60 dark:hover:bg-slate-900'">
        <div class="min-w-0 flex-1 [overflow-wrap:anywhere]">
            <p class="truncate text-xs font-medium text-teal-800 dark:text-teal-300">{{ hostname }}</p>
            <p v-if="preview.title" class="mt-0.5 line-clamp-2 text-sm font-semibold leading-snug">{{ preview.title }}</p>
            <p v-if="preview.description" class="mt-0.5 line-clamp-2 text-xs leading-snug text-slate-600 dark:text-slate-300">
                {{ preview.description }}
            </p>
        </div>

        <img v-if="preview.image_url && !imageFailed" :src="preview.image_url" alt="" loading="lazy"
            class="size-14 shrink-0 rounded-md object-cover sm:size-16" @error="imageFailed = true" />
    </a>
</template>
