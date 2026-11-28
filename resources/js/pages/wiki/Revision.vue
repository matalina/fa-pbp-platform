<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';
import type { Revision } from '@/types/wiki';

/** One earlier version of a page, with the option to bring it back. */
const props = defineProps<{
    page: {
        title: string;
        url: string;
        historyUrl: string;
        restoreUrl: string;
    };
    revision: Revision & { html: string; isCurrent: boolean };
    canRestore: boolean;
}>();

const { format } = useDates();

function restore(): void {
    router.post(props.page.restoreUrl);
}
</script>

<template>
    <PageHead
        :title="`${page.title}: version of ${format(revision.at)}`"
        noindex
    />

    <div class="flex flex-col gap-5">
        <div class="flex flex-col gap-2 border-b-2 border-brand pb-4">
            <nav aria-label="Breadcrumb" class="text-[13px] text-subtle">
                <Link :href="page.url">{{ page.title }}</Link> ›
                <Link :href="page.historyUrl">History</Link>
            </nav>
            <h1 class="fa-heading m-0 text-[40px] leading-none">
                {{ revision.title }}
            </h1>
            <p class="m-0 text-subtle">
                Saved {{ format(revision.at) }} by {{ revision.by
                }}<template v-if="revision.summary"
                    >: {{ revision.summary }}</template
                >
            </p>
            <div v-if="canRestore && !revision.isCurrent" class="pt-1">
                <button
                    type="button"
                    class="min-h-11 rounded bg-action px-4 text-sm font-semibold text-white"
                    @click="restore"
                >
                    Bring this version back
                </button>
            </div>
            <p v-if="revision.isCurrent" class="m-0 text-[13px] text-subtle">
                This is the current version.
            </p>
        </div>
        <!-- eslint-disable-next-line vue/no-v-html -- cleaned and rendered on the server -->
        <div class="fa-wiki max-w-[780px]" v-html="revision.html" />
    </div>
</template>
