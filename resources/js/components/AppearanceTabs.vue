<script setup lang="ts">
import { computed } from 'vue';
import type { AppearanceChoice } from '@/composables/useAppearance';
import { useAppearance } from '@/composables/useAppearance';

const { preference, siteDefault, updateAppearance } = useAppearance();

const defaultName = computed(
    () =>
        ({ dark: 'dark', light: 'light', system: 'match my device' })[
            siteDefault.value
        ],
);

const options = computed<{ value: AppearanceChoice; label: string }[]>(() => [
    { value: 'default', label: `Site default (${defaultName.value})` },
    { value: 'dark', label: 'Dark' },
    { value: 'light', label: 'Light' },
    { value: 'system', label: 'Match my device' },
]);

const selected = computed<AppearanceChoice>(
    () => preference.value ?? 'default',
);
</script>

<template>
    <fieldset class="flex flex-col gap-2">
        <legend class="mb-2 text-sm font-semibold text-subtle">Mode</legend>
        <label
            v-for="option in options"
            :key="option.value"
            class="flex min-h-11 cursor-pointer items-center gap-3 rounded border border-line bg-surface px-4 has-checked:border-link"
        >
            <input
                type="radio"
                name="appearance"
                :value="option.value"
                :checked="selected === option.value"
                class="size-4 accent-[var(--fa-action)]"
                @change="updateAppearance(option.value)"
            />
            <span>{{ option.label }}</span>
        </label>
    </fieldset>
</template>
