<script setup>
import { nextTick, ref, watch } from 'vue';
import ChatSidebarMenuRow from '../sidebar/menu/ChatSidebarMenuRow.vue';
import ChatImageContextMenuCopyItem from './menu/ChatImageContextMenuCopyItem.vue';
import ChatImageContextMenuDeleteItem from './menu/ChatImageContextMenuDeleteItem.vue';
import ChatImageContextMenuReplyItem from './menu/ChatImageContextMenuReplyItem.vue';
import ChatImageContextMenuSaveItem from './menu/ChatImageContextMenuSaveItem.vue';

const props = defineProps({
    contextMenu: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['copy', 'delete', 'edit', 'reply', 'save']);

const menuRef = ref(null);
const menuStyle = ref({ left: '0px', top: '0px', visibility: 'hidden' });

watch(() => props.contextMenu, async (menu) => {
    if (!menu) {
        return;
    }

    menuStyle.value = {
        left: `${menu.x}px`,
        top: `${menu.y}px`,
        visibility: 'hidden',
    };

    await nextTick();

    const el = menuRef.value;

    if (!el) {
        return;
    }

    const padding = 8;
    const rect = el.getBoundingClientRect();
    let left = menu.x;
    let top = menu.y;

    if (left + rect.width > window.innerWidth - padding) {
        left = menu.x - rect.width;
    }

    if (top + rect.height > window.innerHeight - padding) {
        top = window.innerHeight - rect.height - padding;
    }

    left = Math.max(padding, Math.min(left, window.innerWidth - rect.width - padding));
    top = Math.max(padding, Math.min(top, window.innerHeight - rect.height - padding));

    menuStyle.value = {
        left: `${left}px`,
        top: `${top}px`,
        visibility: 'visible',
    };
});
</script>

<template>
    <div
        v-if="contextMenu"
        ref="menuRef"
        class="fixed z-[60] py-1 rounded-2xl border border-line bg-card shadow-xl dark:border-night-line dark:bg-night-raised dark:shadow-night-raised"
        :style="menuStyle"
    >
        <ChatImageContextMenuReplyItem
            v-if="contextMenu.canReply"
            @click="emit('reply', contextMenu.message)"
        />

        <ChatSidebarMenuRow v-if="contextMenu.canEdit"
            @click="emit('edit', contextMenu.message)">
            <template #icon>
                <span class="app-icon fa-solid fa-pen h-4 w-4" aria-hidden="true"></span>
            </template>
            Изменить
        </ChatSidebarMenuRow>

        <hr
            v-if="(contextMenu.canReply || contextMenu.canEdit) && (contextMenu.image?.url || contextMenu.canDelete)"
            class="my-1 border-t border-line dark:border-night-line"
        />

        <ChatImageContextMenuCopyItem
            v-if="contextMenu.image?.url"
            @click="emit('copy', contextMenu.image.url)"
        />

        <ChatImageContextMenuSaveItem
            v-if="contextMenu.image?.url"
            @click="emit('save', contextMenu.image)"
        />

        <hr
            v-if="contextMenu.image?.url && contextMenu.canDelete"
            class="my-1 border-t border-line dark:border-night-line"
        />

        <ChatImageContextMenuDeleteItem
            v-if="contextMenu.canDelete"
            @click="emit('delete', contextMenu.messageId)"
        />
    </div>
</template>
