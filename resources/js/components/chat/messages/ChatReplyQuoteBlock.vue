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
        class="relative block w-full overflow-hidden border-l-[3px] text-left transition-colors duration-150"
        :class="[
            interactive ? 'cursor-pointer' : '',
            compact ? 'rounded-md border-l-sage bg-surface dark:border-l-soft-sage dark:bg-ink/55'
                : isMine ? [
                    'mb-1 rounded-sm border-l-primary bg-sage/30 dark:border-l-soft-sage dark:bg-ink/75',
                    interactive ? 'hover:bg-sage/45 dark:hover:bg-night-hover' : '',
                ]
                : [
                    'mb-1 rounded-sm border-l-sage bg-pale dark:border-l-soft-sage dark:bg-primary/85',
                    interactive ? 'hover:bg-soft-sage dark:hover:bg-night-hover' : '',
                ],
        ]"
        :role="interactive ? 'button' : undefined"
        :tabindex="interactive ? 0 : undefined"
        :aria-label="interactive ? `Перейти к сообщению: ${title}, ${subtitle}` : undefined"
        @click="interactive && emit('click')"
        @keydown="interactive && onKeydown($event)"
    >
        <div :class="compact ? 'px-2.5 py-1.5' : 'px-1.5 py-1'">
            <div class="truncate text-xs font-semibold leading-5 text-primary dark:text-soft-sage">
                {{ title }}
            </div>
            <div
                v-if="subtitle"
                class="text-[13px] leading-[1.125rem] text-ink"
                :class="compact ? 'line-clamp-2 [overflow-wrap:anywhere] dark:text-soft-sage' : 'truncate dark:text-pale'"
            >
                {{ subtitle }}
            </div>
        </div>
    </div>
</template>
