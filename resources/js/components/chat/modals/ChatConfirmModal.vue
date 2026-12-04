<script setup>
const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: 'Подтверждение',
    },
    message: {
        type: String,
        required: true,
    },
    confirmLabel: {
        type: String,
        default: 'Подтвердить',
    },
    cancelLabel: {
        type: String,
        default: 'Отмена',
    },
    loadingLabel: {
        type: String,
        default: 'Удаление...',
    },
    loading: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close', 'confirm']);

function handleKeydown(event) {
    if (event.key === 'Escape' && !props.loading) {
        emit('close');
    }
}
</script>

<template>
    <div
        v-if="show"
        class="fixed inset-0 z-[70] flex items-center justify-center bg-black/50 dark:bg-black/70 p-4"
        :class="{ 'cursor-pointer-background': !loading }"
        @click.self="!loading && emit('close')"
    >
        <div
            class="w-full max-w-md rounded-2xl bg-card p-5 shadow-xl dark:bg-night-raised dark:shadow-night-raised"
            role="dialog"
            aria-modal="true"
            @keydown="handleKeydown"
        >
            <h3 class="text-lg font-semibold text-ink dark:text-canvas">
                {{ title }}
            </h3>

            <p class="mt-3 text-sm leading-relaxed text-ink dark:text-pale">
                {{ message }}
            </p>

            <div class="mt-6 flex justify-end gap-3">
                <button
                    type="button"
                    :disabled="loading"
                    class="rounded-xl border border-soft-sage px-4 py-2 text-sm font-medium text-ink hover:bg-canvas disabled:opacity-50 dark:border-night-line dark:text-pale dark:hover:bg-night-hover"
                    @click="emit('close')"
                >
                    {{ cancelLabel }}
                </button>
                <button
                    type="button"
                    :disabled="loading"
                    class="rounded-xl bg-red-600 px-4 py-2 text-sm font-medium text-white transition-colors enabled:hover:bg-red-700 enabled:active:bg-red-800 disabled:bg-red-300 dark:disabled:bg-red-900"
                    @click="emit('confirm')"
                >
                    {{ loading ? loadingLabel : confirmLabel }}
                </button>
            </div>
        </div>
    </div>
</template>
