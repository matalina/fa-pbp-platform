<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

/**
 * Page title plus the robots tag every forum page carries: forums are
 * never indexed by search engines, even public ones.
 */
defineProps<{ title: string }>();
</script>

<template>
    <Head :title="title">
        <meta name="robots" content="noindex, nofollow" />
    </Head>
</template>
