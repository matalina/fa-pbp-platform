<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage<{ preview?: { feedbackUrl: string | null } | null }>();
const preview = computed(() => page.props.preview ?? null);
</script>

<template>
    <div
        v-if="preview"
        role="note"
        class="border-b border-line bg-amber-bg text-amber-ink"
    >
        <p class="mx-auto m-0 max-w-[1240px] px-4 py-2.5 text-sm sm:px-6">
            <strong>This is a preview of the new site.</strong> Look around and
            try things out: anything you post or change here is deleted when the
            new site launches.
            <a
                v-if="preview.feedbackUrl"
                :href="preview.feedbackUrl"
                target="_blank"
                rel="noopener"
                class="font-semibold text-amber-ink underline"
                >Tell us what you think</a
            >
        </p>
    </div>
</template>
