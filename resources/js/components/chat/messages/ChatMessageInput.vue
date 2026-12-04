<script setup>
import { ref, watch, nextTick, onMounted } from 'vue';
import ChatReplyPreviewBar from './ChatReplyPreviewBar.vue';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    sending: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: '',
    },
    pinned: {
        type: Boolean,
        default: false,
    },
    replyingTo: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['update:modelValue', 'send', 'fileSelect', 'cancelReply']);

const fileInputRef = ref(null);
const textareaRef = ref(null);

const MAX_TEXTAREA_HEIGHT = 160;

function adjustTextareaHeight() {
    const el = textareaRef.value;
    if (!el) {
        return;
    }

    el.style.height = 'auto';
    const nextHeight = Math.min(el.scrollHeight, MAX_TEXTAREA_HEIGHT);
    el.style.height = `${nextHeight}px`;
    el.style.overflowY = el.scrollHeight > MAX_TEXTAREA_HEIGHT ? 'auto' : 'hidden';
}

function handleAttachClick() {
    fileInputRef.value?.click();
}

function handleFileSelect(event) {
    emit('fileSelect', event);
}

function handleInput(event) {
    emit('update:modelValue', event.target.value);
    adjustTextareaHeight();
}

function handleKeydown(event) {
    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        emit('send');
    }
}

watch(
    () => props.modelValue,
    () => nextTick(adjustTextareaHeight),
);

onMounted(adjustTextareaHeight);

function focusInput() {
    textareaRef.value?.focus();
}

defineExpose({
    fileInputRef,
    textareaRef,
    focusInput,
});
</script>

<template>
    <div
        class="m-0 px-1 pt-1 md:px-0.5 md:py-3"
        :class="pinned ? 'pb-[max(0.25rem,env(safe-area-inset-bottom))]' : 'pb-1'"
    >
        <p v-if="error" class="mb-2 text-sm text-primary dark:text-soft-sage">{{ error }}</p>

        <ChatReplyPreviewBar
            v-if="replyingTo"
            :message="replyingTo"
            @cancel="emit('cancelReply')"
        />

        <form @submit.prevent="emit('send')">
            <input
                ref="fileInputRef"
                type="file"
                multiple
                class="hidden"
                @change="handleFileSelect"
            />

            <div class="flex min-h-[50px] w-full items-end rounded-2xl border border-line bg-card px-3 shadow-sm transition-colors focus-within:border-sage dark:border-night-line dark:bg-night-panel dark:focus-within:border-soft-sage">
                <button
                    type="button"
                    class="mb-1 flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-dim transition hover:bg-pale hover:text-ink dark:text-soft-sage dark:hover:bg-night-hover dark:hover:text-pale cursor-pointer"
                    title="Прикрепить файлы"
                    :disabled="sending"
                    @click="handleAttachClick"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48" />
                    </svg>
                </button>

                <textarea
                    ref="textareaRef"
                    :value="modelValue"
                    rows="1"
                    maxlength="1000"
                    placeholder="Введите сообщение..."
                    class="min-h-[48px] min-w-0 w-full resize-none self-stretch border-0 bg-transparent py-3.5 text-sm leading-5 outline-none placeholder:text-dim dark:placeholder:text-soft-sage"
                    @input="handleInput"
                    @keydown="handleKeydown"
                />

                <button
                    type="submit"
                    :disabled="sending || !modelValue.trim()"
                    class="mb-1 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl primary-button send-button cursor-pointer disabled:cursor-not-allowed"
                    aria-label="Отправить"
                    title="Отправить"
                >
                    <svg
                        v-if="!sending"
                        xmlns="http://www.w3.org/2000/svg"
                        class="h-5 w-5 translate-x-px -translate-y-px"
                        viewBox="0 0 24 24"
                        fill="currentColor"
                    >
                        <path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z" />
                    </svg>
                    <span v-else class="text-sm">...</span>
                </button>
            </div>
        </form>
    </div>
</template>
