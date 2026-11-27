<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import Breadcrumb from '@/components/forums/Breadcrumb.vue';
import ForumHead from '@/components/forums/ForumHead.vue';
import { useDates } from '@/composables/useDates';

defineProps<{
    drafts: {
        id: number;
        where: string;
        url: string;
        subject: string | null;
        excerpt: string;
        savedAt: string | null;
    }[];
}>();

const { relative } = useDates();

function discard(id: number): void {
    router.delete(`/forums/drafts/${id}`, { preserveScroll: true });
}
</script>

<template>
    <ForumHead title="Your drafts" />

    <div class="flex flex-col gap-6">
        <Breadcrumb :crumbs="[]" current="Your drafts" />
        <div>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                Your drafts
            </h1>
            <p class="mt-2 text-subtle">
                Posts save themselves while you write. Open one to carry on
                where you left off.
            </p>
        </div>

        <p
            v-if="drafts.length === 0"
            class="m-0 rounded border border-line bg-surface p-5"
        >
            No drafts.
        </p>

        <ul v-else class="m-0 flex list-none flex-col gap-3 p-0">
            <li
                v-for="draft in drafts"
                :key="draft.id"
                class="flex flex-col gap-2 rounded border border-line bg-surface p-4 sm:p-5"
            >
                <div
                    class="flex flex-wrap items-baseline justify-between gap-2"
                >
                    <Link :href="draft.url" class="text-[17px] font-semibold">
                        {{ draft.subject || draft.where }}
                    </Link>
                    <span class="text-xs text-subtle"
                        >Saved {{ relative(draft.savedAt) }}</span
                    >
                </div>
                <span v-if="draft.subject" class="text-sm text-subtle">{{
                    draft.where
                }}</span>
                <p class="m-0 text-sm whitespace-pre-line text-subtle">
                    {{ draft.excerpt }}
                </p>
                <div>
                    <button
                        type="button"
                        class="min-h-10 rounded border-0 bg-transparent px-0 text-sm font-semibold text-link"
                        @click="discard(draft.id)"
                    >
                        Discard
                    </button>
                </div>
            </li>
        </ul>
    </div>
</template>
