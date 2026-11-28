<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';

/**
 * The first-visit cookie notice: what the site's cookies are for, with a
 * link to the Privacy page. Once it's dismissed, this browser remembers.
 * It's never rendered on the server, so pages stay the same for search
 * engines and the notice doesn't flash for people who've closed it.
 */
const KEY = 'fa-cookie-notice';
const open = ref(false);

onMounted(() => {
    try {
        open.value = window.localStorage.getItem(KEY) === null;
    } catch {
        open.value = true;
    }
});

function dismiss(): void {
    open.value = false;

    try {
        window.localStorage.setItem(KEY, new Date().toISOString());
    } catch {
        // Private windows may refuse; the notice just comes back next time.
    }
}
</script>

<template>
    <section
        v-if="open"
        aria-label="Cookies"
        class="fixed inset-x-0 bottom-0 z-40 border-t-2 border-brand bg-surface text-ink shadow-[0_-4px_16px_rgba(0,0,0,0.25)]"
        data-test="cookie-notice"
    >
        <div
            class="mx-auto flex max-w-[1240px] flex-wrap items-center gap-x-6 gap-y-3 px-4 py-4 sm:px-6"
        >
            <p class="m-0 max-w-[75ch] flex-1 text-sm leading-relaxed">
                We use cookies only to keep you signed in, keep forms secure and
                remember your settings. No advertising or tracking.
                <Link href="/privacy#cookies" class="font-semibold"
                    >More about cookies</Link
                >
            </p>
            <button
                type="button"
                class="min-h-11 rounded bg-action px-5 text-sm font-semibold text-white hover:brightness-90"
                @click="dismiss"
            >
                OK
            </button>
        </div>
    </section>
</template>
