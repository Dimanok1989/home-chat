<script setup>
import ChatSidebarPanelHeader from './ChatSidebarPanelHeader.vue';

defineProps({
    themeMode: { type: String, required: true },
    saving: { type: Boolean, default: false },
    error: { type: String, default: '' },
});

const emit = defineEmits(['back', 'changeMode']);
</script>

<template>
    <div class="flex h-full flex-col">
        <ChatSidebarPanelHeader title="Настройки" @back="emit('back')" />

        <section class="p-4" aria-labelledby="appearance-heading">
            <h3 id="appearance-heading" class="mb-3 text-sm font-semibold">Оформление</h3>

            <label class="flex items-center justify-between gap-3 rounded-lg border border-line px-3 py-2 text-sm dark:border-night-line">
                <span>Режим</span>
                <select
                    :value="themeMode"
                    :disabled="saving"
                    class="rounded-md border border-line bg-card px-2 py-1 text-ink focus-visible:outline-sage disabled:opacity-60 dark:border-night-line dark:bg-night-inset dark:text-pale"
                    @change="emit('changeMode', $event)"
                >
                    <option value="dark">Ночной</option>
                    <option value="light">Дневной</option>
                    <option value="system">Системный</option>
                </select>
            </label>
            <p v-if="error" role="alert" class="mt-2 text-sm text-red-600 dark:text-red-400">{{ error }}</p>
        </section>
    </div>
</template>
