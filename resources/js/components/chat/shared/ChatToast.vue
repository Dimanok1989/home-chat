<script setup>
defineProps({
    message: {
        type: String,
        default: '',
    },
    visible: {
        type: Boolean,
        default: false,
    },
    type: {
        type: String,
        default: 'error', // 'error' | 'info' | 'success'
    },
});

const emit = defineEmits(['close']);
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="-translate-y-2 opacity-0"
            enter-to-class="translate-y-0 opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="translate-y-0 opacity-100"
            leave-to-class="-translate-y-2 opacity-0"
        >
            <div
                v-if="visible && message"
                class="pointer-events-none fixed inset-x-0 top-0 z-[100] flex justify-center px-4 pt-[max(0.75rem,env(safe-area-inset-top))]"
            >
                <div
                    class="pointer-events-auto flex max-w-lg items-start gap-3 rounded-lg border px-4 py-3 text-sm shadow-lg border-line bg-surface text-primary dark:border-night-line dark:bg-ink/90 dark:text-pale"
                    role="alert"
                >
                    <!-- Error icon -->
                    <span v-if="type === 'error'" class="app-icon fa-solid fa-circle-exclamation mt-0.5 h-5 w-5 shrink-0 text-[1.25rem]" aria-hidden="true"></span>
                    <!-- Info icon -->
                    <span v-else-if="type === 'info'" class="app-icon fa-solid fa-circle-info mt-0.5 h-5 w-5 shrink-0 text-[1.25rem]" aria-hidden="true"></span>
                    <!-- Success icon -->
                    <span v-else class="app-icon fa-solid fa-circle-check mt-0.5 h-5 w-5 shrink-0 text-[1.25rem]" aria-hidden="true"></span>
                    <p class="min-w-0 flex-1 leading-snug">{{ message }}</p>
                    <button
                        type="button"
                        class="shrink-0 rounded p-1 transition text-primary hover:bg-pale dark:text-pale dark:hover:bg-night-hover"
                        aria-label="Закрыть"
                        @click="emit('close')"
                    >
                        <span class="app-icon fa-solid fa-xmark h-4 w-4 text-[1rem]" aria-hidden="true"></span>
                    </button>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
