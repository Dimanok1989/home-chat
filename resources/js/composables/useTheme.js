import { onMounted, onUnmounted, ref } from 'vue';

export function useTheme() {
    const themeMode = ref(document.querySelector('meta[name="theme-mode"]').content);
    const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');

    function applyTheme() {
        const dark = themeMode.value === 'dark' || (themeMode.value === 'system' && systemTheme.matches);
        document.documentElement.classList.toggle('dark', dark);
    }

    function setThemeMode(mode) {
        themeMode.value = mode;
        document.querySelector('meta[name="theme-mode"]').content = mode;
        applyTheme();
    }

    onMounted(() => {
        applyTheme();
        systemTheme.addEventListener('change', applyTheme);
    });

    onUnmounted(() => systemTheme.removeEventListener('change', applyTheme));

    return { themeMode, setThemeMode };
}
