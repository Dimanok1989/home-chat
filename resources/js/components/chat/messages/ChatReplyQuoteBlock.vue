<script setup>


defineProps({
    title: {
        type: String,
        required: true,
    },
    subtitle: {
        type: String,
        default: '',
    },
    isMine: {
        type: Boolean,
        default: false,
    },
    interactive: {
        type: Boolean,
        default: false,
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['click']);

function onKeydown(event) {
    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        emit('click');
    }
}
</script>

<template>
    <div
        class="relative block w-full overflow-hidden rounded-md border-l-[3px] text-left transition-colors duration-150"
        :class="[
            compact ? 'mb-0' : 'mb-1.5',
            interactive ? 'cursor-pointer' : '',
            isMine
                ? [
                    'border-l-blue-700 bg-blue-200/55 dark:border-l-blue-400 dark:bg-blue-950/45',
                    interactive ? 'hover:bg-blue-200/85 dark:hover:bg-blue-950/65' : '',
                ]
                : [
                    'border-l-blue-600 bg-gray-100 dark:border-l-blue-400 dark:bg-gray-900/55',
                    interactive ? 'hover:bg-gray-200 dark:hover:bg-gray-800/85' : '',
                ],
        ]"
        :role="interactive ? 'button' : undefined"
        :tabindex="interactive ? 0 : undefined"
        :aria-label="interactive ? `Перейти к сообщению: ${title}, ${subtitle}` : undefined"
        @click="interactive && emit('click')"
        @keydown="interactive && onKeydown($event)"
    >
        <div class="px-2.5 py-1.5">
            <div
                class="flex min-w-0 items-center gap-1.5 text-xs font-semibold leading-5"
                :class="isMine
                    ? 'text-blue-700 dark:text-blue-400'
                    : 'text-blue-600 dark:text-blue-400'"
            >
                <svg v-if="interactive" viewBox="0 0 24 24" class="size-3.5 shrink-0" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m9 10 5-5 5 5M14 5v8a5 5 0 0 1-5 5H5" />
                </svg>
                <span class="truncate">{{ title }}</span>
            </div>
            <div
                v-if="subtitle"
                class="line-clamp-2 text-[13px] leading-[1.125rem] [overflow-wrap:anywhere]"
                :class="isMine
                    ? 'text-gray-600 dark:text-blue-200/85'
                    : 'text-gray-600 dark:text-gray-400'"
            >
                {{ subtitle }}
            </div>
        </div>
    </div>
</template>
