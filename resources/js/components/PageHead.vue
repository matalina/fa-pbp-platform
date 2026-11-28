<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Every page's <title>, meta description, canonical address and link
 * preview tags, rendered on the server so search engines and link
 * previews see them. Forum and editing pages add noindex.
 */
const props = withDefaults(
    defineProps<{
        title: string;
        description?: string | null;
        noindex?: boolean;
        image?: string | null;
    }>(),
    { description: null, noindex: false, image: null },
);

const fallback =
    'The First Age: a play-by-post role-play in near-future Moscow, with forums, a wiki and chat.';

const page = usePage<{ site: { url?: string } }>();
const siteName = 'The First Age';
const base = computed(() => page.props.site?.url ?? '');
// The address without its query string, so ?page=2 and the like don't split it.
const canonical = computed(() => base.value + page.url.split(/[?#]/)[0]);
const text = computed(() => props.description || fallback);
const absolute = (src: string | null): string | null =>
    src === null ? null : /^https?:\/\//.test(src) ? src : base.value + src;
</script>

<template>
    <Head :title="title">
        <meta head-key="description" name="description" :content="text" />
        <meta
            v-if="noindex"
            head-key="robots"
            name="robots"
            content="noindex, nofollow"
        />
        <link
            v-if="!noindex"
            head-key="canonical"
            rel="canonical"
            :href="canonical"
        />
        <meta
            head-key="og:site_name"
            property="og:site_name"
            :content="siteName"
        />
        <meta head-key="og:type" property="og:type" content="website" />
        <meta
            head-key="og:title"
            property="og:title"
            :content="title || siteName"
        />
        <meta
            head-key="og:description"
            property="og:description"
            :content="text"
        />
        <meta head-key="og:url" property="og:url" :content="canonical" />
        <meta
            v-if="image"
            head-key="og:image"
            property="og:image"
            :content="absolute(image) ?? undefined"
        />
        <meta
            head-key="twitter:card"
            name="twitter:card"
            :content="image ? 'summary_large_image' : 'summary'"
        />
    </Head>
</template>
