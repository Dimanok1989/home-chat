<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    send: { type: Function, required: true },
});
const emit = defineEmits(['close']);
const dialog = ref(null);
const body = ref('');
const sending = ref(false);
const error = ref('');

onMounted(() => dialog.value.showModal());
onBeforeUnmount(() => dialog.value.close());

async function submit() {
    if (sending.value || !body.value.trim()) return;

    sending.value = true;
    error.value = '';

    try {
        await props.send(body.value.trim());
        emit('close');
    } catch (failure) {
        error.value = failure.message || 'Не удалось отправить системное сообщение';
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <dialog ref="dialog" aria-labelledby="system-message-title"
        class="m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto overscroll-contain rounded-2xl bg-card text-ink shadow-xl backdrop:bg-black/50 dark:backdrop:bg-black/70 dark:bg-night-raised dark:shadow-night-raised dark:text-pale"
        @cancel.prevent="!sending && emit('close')">
        <form class="grid gap-4 p-5" @submit.prevent="submit">
            <h2 id="system-message-title" class="text-lg font-semibold">Системное сообщение</h2>
            <label class="grid gap-1.5 text-sm font-medium">
                Текст для общего чата
                <textarea v-model="body" required maxlength="1000" rows="5" :disabled="sending"
                    class="w-full resize-y rounded-lg border border-line bg-transparent px-3 py-2 dark:border-night-line dark:bg-night-inset" />
            </label>
            <p v-if="error" role="alert" class="text-sm">{{ error }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" :disabled="sending" class="rounded-lg px-3 py-2 text-sm hover:bg-pale dark:hover:bg-night-hover"
                    @click="emit('close')">Отмена</button>
                <button type="submit" :disabled="sending || !body.trim()" class="primary-button rounded-lg px-3 py-2 text-sm font-semibold disabled:opacity-60">
                    {{ sending ? 'Отправка…' : 'Отправить' }}
                </button>
            </div>
        </form>
    </dialog>
</template>
