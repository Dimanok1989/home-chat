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
                class="cursor-pointer rounded-full p-2 text-card opacity-50 hover:opacity-85"
                title="Закрыть"
                @click="emit('close')"
            >
                <span class="app-icon fa-solid fa-xmark h-6 w-6 text-[1.5rem]" aria-hidden="true"></span>
            </button>
        </div>

        <div
            class="flex min-h-0 flex-1 items-center justify-center overflow-hidden pb-4 [container-type:size] cursor-pointer-background"
            @click.self="emit('close')"
        >
            <div
                class="relative flex w-full justify-center px-4"
                @click.self="emit('close')"
            >
                <button
                    v-if="index > 0"
                    type="button"
                    class="absolute inset-y-0 left-0 z-10 grid w-[15vw] cursor-pointer items-center justify-items-start pl-[10px] text-card opacity-50 hover:opacity-85"
                    title="Новее"
                    @click="emit('goNewer')"
                    @contextmenu.prevent="emit('showContextMenu', $event, currentImage)"
                >
                    <span class="app-icon fa-solid fa-chevron-left h-6 w-6 text-[1.5rem]" aria-hidden="true"></span>
                </button>

                <img
                    :src="currentImage.url"
                    :alt="currentImage.original_name"
                    class="max-h-[100cqh] max-w-full object-contain"
                    @contextmenu.prevent="emit('showContextMenu', $event, currentImage)"
                />

                <button
                    v-if="index < images.length - 1"
                    type="button"
                    class="absolute inset-y-0 right-0 z-10 grid w-[15vw] cursor-pointer items-center justify-items-end pr-[10px] text-card opacity-50 hover:opacity-85"
                    title="Старше"
                    @click="emit('goOlder')"
                    @contextmenu.prevent="emit('showContextMenu', $event, currentImage)"
                >
                    <span class="app-icon fa-solid fa-chevron-right h-6 w-6 text-[1.5rem]" aria-hidden="true"></span>
                </button>
            </div>
        </div>
    </div>
</template>
