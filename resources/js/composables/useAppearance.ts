import { router, usePage } from '@inertiajs/vue3';
import type { ComputedRef } from 'vue';
import { computed, ref } from 'vue';
import type { Appearance, AppearanceProps, ResolvedAppearance } from '@/types';

export type { Appearance, ResolvedAppearance };

export type AppearanceChoice = Appearance | 'default';

export type UseAppearanceReturn = {
    /** The mode in use: light, dark or system. */
    mode: ComputedRef<Appearance>;
    /** The member's own choice, or null when the site default applies. */
    preference: ComputedRef<Appearance | null>;
    siteDefault: ComputedRef<Appearance>;
    /** What is on screen right now: light or dark. */
    resolvedAppearance: ComputedRef<ResolvedAppearance>;
    updateAppearance: (value: AppearanceChoice) => void;
    toggle: () => void;
};

const systemPrefersDark = ref(false);
let listening = false;

function listenToSystem(): void {
    if (listening || typeof window === 'undefined') {
        return;
    }

    const query = window.matchMedia('(prefers-color-scheme: dark)');
    systemPrefersDark.value = query.matches;
    query.addEventListener('change', (event) => {
        systemPrefersDark.value = event.matches;
        applyTheme(currentMode());
    });
    listening = true;
}

let currentMode: () => Appearance = () => 'dark';

export function applyTheme(mode: Appearance): void {
    if (typeof document === 'undefined') {
        return;
    }

    const dark =
        mode === 'dark' || (mode === 'system' && systemPrefersDark.value);
    document.documentElement.classList.toggle('dark', dark);
}

/** Keeps the page in step with the server's view of the mode. */
export function initializeTheme(): void {
    listenToSystem();
    router.on('navigate', (event) => {
        const props = event.detail.page.props as {
            appearance?: AppearanceProps;
        };

        if (props.appearance) {
            applyTheme(props.appearance.mode);
        }
    });
}

export function useAppearance(): UseAppearanceReturn {
    listenToSystem();
    const page = usePage<{ appearance: AppearanceProps }>();

    // Optimistic value while a change is being saved.
    const pending = ref<AppearanceChoice | null>(null);

    const siteDefault = computed<Appearance>(
        () => page.props.appearance?.siteDefault ?? 'dark',
    );
    const preference = computed<Appearance | null>(() => {
        if (pending.value !== null) {
            return pending.value === 'default' ? null : pending.value;
        }

        return page.props.appearance?.preference ?? null;
    });
    const mode = computed<Appearance>(
        () => preference.value ?? siteDefault.value,
    );
    const resolvedAppearance = computed<ResolvedAppearance>(() => {
        if (mode.value === 'system') {
            return systemPrefersDark.value ? 'dark' : 'light';
        }

        return mode.value;
    });

    currentMode = () => mode.value;

    function updateAppearance(value: AppearanceChoice): void {
        pending.value = value;
        applyTheme(value === 'default' ? siteDefault.value : value);

        router.put(
            '/appearance',
            { appearance: value },
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => {
                    pending.value = null;
                },
            },
        );
    }

    function toggle(): void {
        updateAppearance(
            resolvedAppearance.value === 'dark' ? 'light' : 'dark',
        );
    }

    return {
        mode,
        preference,
        siteDefault,
        resolvedAppearance,
        updateAppearance,
        toggle,
    };
}
