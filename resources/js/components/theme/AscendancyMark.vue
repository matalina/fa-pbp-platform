<script setup lang="ts">
import { computed } from 'vue';
import { useAppearance } from '@/composables/useAppearance';

/**
 * The Ascendancy mark. "colour" for new/active things, "grey" for read ones.
 * The artwork has one version for dark grounds and one for light grounds.
 */
const props = withDefaults(
    defineProps<{
        state?: 'colour' | 'grey';
        size?: number;
        /** Empty for decorative use next to text; set it when the mark stands alone. */
        alt?: string;
    }>(),
    { state: 'colour', size: 44, alt: '' },
);

const { resolvedAppearance } = useAppearance();

const src = computed(() => {
    const tone = resolvedAppearance.value === 'dark' ? 'on-dark' : 'on-light';

    return `/images/mark/${tone}-${props.state}.png`;
});
</script>

<template>
    <img
        :src="src"
        :alt="alt"
        :width="size"
        :height="size"
        class="shrink-0 object-contain"
    />
</template>
