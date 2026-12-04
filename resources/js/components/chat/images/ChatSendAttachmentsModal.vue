<script setup>
import { formatFileSize } from '../../../utils/chatAttachments';

const props = defineProps({
    items: { type: Array, required: true },
    progress: { type: Number, default: null },
    publishing: { type: Boolean, default: false },
    error: { type: String, default: '' },
    text: {
        type: String,
        default: '',
    },
    sending: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close', 'send', 'remove', 'update:text']);

function handleKeydown(event) {
    if (event.isComposing) return;

    if (props.sending) return;

    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        emit('send');
    }
}
</script>

<template>
    <div
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 dark:bg-black/70 p-4"
        :class="{ 'cursor-pointer-background': !publishing }"
        @click.self="!publishing && emit('close')"
        @keydown.esc.stop="!publishing && emit('close')"
    >
        <div role="dialog" aria-modal="true" aria-labelledby="send-attachments-title"
            class="max-h-full w-full max-w-lg overflow-y-auto rounded-2xl bg-card p-5 dark:bg-night-raised dark:shadow-night-raised">
            <h3 id="send-attachments-title" class="mb-4 text-lg font-semibold text-ink dark:text-canvas">Вложения</h3>

            <div class="mb-4 grid max-h-72 gap-2 overflow-y-auto sm:grid-cols-2">
                <div v-for="(item, index) in items" :key="item.previewUrl ?? index"
                    class="relative min-w-0 overflow-hidden rounded-xl bg-surface dark:bg-night-inset">
                    <img v-if="item.previewUrl" :src="item.previewUrl" :alt="item.file.name"
                        class="h-28 w-full object-cover" />
                    <button type="button" :disabled="sending" :aria-label="`Убрать ${item.file.name}`"
                        class="absolute right-1 top-1 grid size-8 place-items-center rounded-full bg-ink/80 text-card disabled:opacity-50"
                        @click="emit('remove', index)">
                        <span class="fa-solid fa-xmark" aria-hidden="true"></span>
                    </button>
                    <div class="px-3 py-2 pr-10 text-sm text-ink dark:text-canvas">
                        <p class="truncate" :title="item.file.name">{{ item.file.name }}</p>
                        <p class="text-xs text-dim dark:text-soft-sage">{{ formatFileSize(item.file.size) }}</p>
                    </div>
                </div>
            </div>

            <textarea
                :value="text"
                :disabled="sending"
                rows="3"
                maxlength="1000"
                placeholder="Добавьте подпись (необязательно)..."
                class="mb-4 w-full resize-none rounded-xl border border-soft-sage bg-card px-4 py-3 text-sm text-ink outline-none focus:border-sage focus:ring-2 focus:ring-line dark:border-night-line dark:bg-night-inset dark:text-canvas dark:focus:border-soft-sage dark:focus:ring-primary"
                @input="emit('update:text', $event.target.value)"
                @keydown="handleKeydown"
            />

            <p v-if="error" role="alert" class="mb-3 text-sm text-primary dark:text-soft-sage">{{ error }}</p>

            <div v-if="progress !== null" class="mb-4">
                <label for="attachment-upload-progress" class="text-sm text-ink dark:text-pale">
                    {{ progress === 100 ? 'Отправка сообщения…' : `Загрузка вложений · ${progress}%` }}
                </label>
                <progress id="attachment-upload-progress" :value="progress" max="100"
                    class="block h-2 w-full accent-primary" />
            </div>

            <div class="flex justify-end gap-3">
                <button
                    type="button"
                    class="rounded-xl border border-soft-sage px-4 py-2 text-sm font-medium text-ink hover:bg-canvas dark:border-night-line dark:text-pale dark:hover:bg-night-hover"
                    :disabled="publishing"
                    @click="emit('close')"
                >
                    Отмена
                </button>
                <button
                    type="button"
                    :disabled="sending"
                    class="rounded-xl primary-button px-4 py-2 text-sm font-medium"
                    @click="emit('send')"
                >
                    {{ sending ? 'Отправка...' : 'Отправить' }}
                </button>
            </div>
        </div>
    </div>
</template>
