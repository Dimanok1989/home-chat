<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    message: { type: Object, required: true },
    save: { type: Function, required: true },
});
const emit = defineEmits(['close']);
const dialog = ref(null);
const body = ref(props.message.body ?? '');
const canBeEmpty = Boolean(props.message.attachments?.length);
const saving = ref(false);
const error = ref('');

onMounted(() => dialog.value.showModal());
onBeforeUnmount(() => dialog.value.close());

async function submit() {
    if (saving.value || (!canBeEmpty && !body.value.trim())) return;

    saving.value = true;
    error.value = '';

    try {
        await props.save(body.value.trim());
        emit('close');
    } catch (failure) {
        error.value = failure.message || 'Не удалось изменить сообщение';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <dialog ref="dialog" aria-labelledby="edit-message-title"
        class="m-auto max-h-[90dvh] w-[calc(100%_-_2rem)] max-w-lg overflow-y-auto overscroll-contain rounded-2xl bg-card text-ink shadow-xl backdrop:bg-black/50 dark:backdrop:bg-black/70 dark:bg-night-raised dark:shadow-night-raised dark:text-pale"
        @cancel.prevent="!saving && emit('close')">
        <form class="grid gap-4 p-5" @submit.prevent="submit">
            <h2 id="edit-message-title" class="text-lg font-semibold">Изменить сообщение</h2>
            <label class="grid gap-1.5 text-sm font-medium">
                Текст сообщения
                <textarea v-model="body" :required="!canBeEmpty" autofocus maxlength="1000" rows="5" :disabled="saving"
                    class="w-full resize-y rounded-lg border border-line bg-transparent px-3 py-2 dark:border-night-line dark:bg-night-inset" />
            </label>
            <p v-if="error" role="alert" class="text-sm">{{ error }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" :disabled="saving" class="rounded-lg px-3 py-2 text-sm hover:bg-pale dark:hover:bg-night-hover"
                    @click="emit('close')">Отмена</button>
                <button type="submit" :disabled="saving || (!canBeEmpty && !body.trim())" class="primary-button rounded-lg px-3 py-2 text-sm font-semibold disabled:opacity-60">
                    {{ saving ? 'Сохранение…' : 'Сохранить' }}
                </button>
            </div>
        </form>
    </dialog>
</template>
