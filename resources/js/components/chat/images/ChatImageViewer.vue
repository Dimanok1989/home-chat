<script setup>
import { computed } from 'vue';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    images: {
        type: Array,
        default: () => [],
    },
    index: {
        type: Number,
        default: 0,
    },
});

const emit = defineEmits(['close', 'goNewer', 'goOlder', 'showContextMenu']);

const currentImage = computed(() => props.images[props.index] ?? null);
</script>

<template>
    <div
        v-if="open && currentImage"
        class="fixed inset-0 z-50 flex flex-col bg-black/90 cursor-pointer-background"
        @click.self="emit('close')"
    >
        <div class="flex items-center justify-between px-4 py-3 text-card">
            <p class="text-sm text-card/80">
                {{ index + 1 }} / {{ images.length }}
            </p>
            <button
                type="button"
                class="cursor-pointer rounded-full bg-card/10 p-2 text-card hover:bg-card/20"
                title="Закрыть"
                @click="emit('close')"
            >
                <span class="app-icon fa-solid fa-xmark h-6 w-6 text-[1.5rem]" aria-hidden="true"></span>
            </button>
        </div>

        <div
            class="relative flex min-h-0 flex-1 items-center justify-center overflow-hidden px-4 pb-4 cursor-pointer-background"
            @click.self="emit('close')"
        >
            <button
                v-if="index > 0"
                type="button"
                class="absolute left-4 z-10 cursor-pointer rounded-full bg-card/10 p-3 text-card hover:bg-card/20"
                title="Новее"
                @click="emit('goNewer')"
            >
                <span class="app-icon fa-solid fa-chevron-left h-6 w-6 text-[1.5rem]" aria-hidden="true"></span>
            </button>

            <img
                :src="currentImage.url"
                :alt="currentImage.original_name"
                class="min-h-0 max-h-full max-w-full object-contain"
                @contextmenu.prevent="emit('showContextMenu', $event, currentImage)"
            />

            <button
                v-if="index < images.length - 1"
                type="button"
                class="absolute right-4 z-10 cursor-pointer rounded-full bg-card/10 p-3 text-card hover:bg-card/20"
                title="Старше"
                @click="emit('goOlder')"
            >
                <span class="app-icon fa-solid fa-chevron-right h-6 w-6 text-[1.5rem]" aria-hidden="true"></span>
            </button>
        </div>
    </div>
</template>
