<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

/**
 * Every page's <title> and meta description, rendered on the server so
 * search engines and link previews see them. Forum pages add noindex.
 */
withDefaults(
    defineProps<{
        title: string;
        description?: string | null;
        noindex?: boolean;
    }>(),
    { description: null, noindex: false },
);

const fallback =
    'The First Age: a play-by-post role-play in near-future Moscow, with forums, a wiki and chat.';
</script>

<template>
    <Head :title="title">
        <meta
            head-key="description"
            name="description"
            :content="description || fallback"
        />
        <meta
            v-if="noindex"
            head-key="robots"
            name="robots"
            content="noindex, nofollow"
        />
    </Head>
</template>
