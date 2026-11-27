<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * New posts, Today's posts and Mark read: for the whole site, or for one
 * forum when markUrl points at it.
 */
const props = defineProps<{ markUrl?: string; markLabel?: string }>();

const page = usePage<{ auth: { user: unknown } }>();
const signedIn = computed(() => page.props.auth.user !== null);

function markRead(): void {
    router.post(props.markUrl ?? '/forums/read', {}, { preserveScroll: true });
}

const button =
    'flex min-h-11 items-center rounded border border-line px-4 text-sm font-semibold text-ink no-underline hover:bg-chip hover:text-ink';
</script>

<template>
    <div class="flex flex-wrap gap-2">
        <Link v-if="signedIn" href="/forums/new" :class="button"
            >New posts</Link
        >
        <Link href="/forums/today" :class="button">Today’s posts</Link>
        <button
            v-if="signedIn"
            type="button"
            class="min-h-11 rounded border-0 bg-transparent px-4 text-sm font-semibold text-link hover:text-link-hover"
            @click="markRead"
        >
            {{ markLabel ?? 'Mark all read' }}
        </button>
    </div>
</template>
