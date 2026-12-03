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
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        @click.self="!publishing && emit('close')"
        @keydown.esc.stop="!publishing && emit('close')"
    >
        <div role="dialog" aria-modal="true" aria-labelledby="send-attachments-title"
            class="max-h-full w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-5 dark:bg-gray-800">
            <h3 id="send-attachments-title" class="mb-4 text-lg font-semibold text-gray-900 dark:text-gray-100">Вложения</h3>

            <div class="mb-4 grid max-h-72 gap-2 overflow-y-auto sm:grid-cols-2">
                <div v-for="(item, index) in items" :key="item.previewUrl ?? index"
                    class="relative min-w-0 overflow-hidden rounded-xl bg-slate-100 dark:bg-gray-900">
                    <img v-if="item.previewUrl" :src="item.previewUrl" :alt="item.file.name"
                        class="h-28 w-full object-cover" />
                    <button type="button" :disabled="sending" :aria-label="`Убрать ${item.file.name}`"
                        class="absolute right-1 top-1 grid size-8 place-items-center rounded-full bg-slate-900/80 text-white disabled:opacity-50"
                        @click="emit('remove', index)">×</button>
                    <div class="px-3 py-2 pr-10 text-sm text-slate-800 dark:text-slate-100">
                        <p class="truncate" :title="item.file.name">{{ item.file.name }}</p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ formatFileSize(item.file.size) }}</p>
                    </div>
                </div>
            </div>

            <textarea
                :value="text"
                :disabled="sending"
                rows="3"
                maxlength="1000"
                placeholder="Добавьте подпись (необязательно)..."
                class="mb-4 w-full resize-none rounded-xl border border-gray-300 bg-white px-4 py-3 text-sm text-gray-900 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-200 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100 dark:focus:border-blue-400 dark:focus:ring-blue-900"
                @input="emit('update:text', $event.target.value)"
                @keydown="handleKeydown"
            />

            <p v-if="error" role="alert" class="mb-3 text-sm text-red-600 dark:text-red-400">{{ error }}</p>

            <div v-if="progress !== null" class="mb-4">
                <label for="attachment-upload-progress" class="text-sm text-slate-700 dark:text-slate-200">
                    {{ progress === 100 ? 'Отправка сообщения…' : `Загрузка вложений · ${progress}%` }}
                </label>
                <progress id="attachment-upload-progress" :value="progress" max="100"
                    class="block h-2 w-full accent-teal-700" />
            </div>

            <div class="flex justify-end gap-3">
                <button
                    type="button"
                    class="rounded-xl border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
                    :disabled="publishing"
                    @click="emit('close')"
                >
                    Отмена
                </button>
                <button
                    type="button"
                    :disabled="sending"
                    class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:bg-blue-300"
                    @click="emit('send')"
                >
                    {{ sending ? 'Отправка...' : 'Отправить' }}
                </button>
            </div>
        </div>
    </div>
</template>
