<script setup lang="ts">
import Breadcrumb from '@/components/forums/Breadcrumb.vue';
import ForumHead from '@/components/forums/ForumHead.vue';
import ForumSection from '@/components/forums/ForumSection.vue';
import type { Crumb, ForumKind, ForumRow } from '@/types/forums';

defineProps<{
    forum: {
        id: number;
        name: string;
        url: string;
        description: string | null;
        kind: ForumKind;
        isCategory: boolean;
        isOpen: boolean;
        canPost: boolean;
    };
    breadcrumb: Crumb[];
    subforums: ForumRow[];
}>();
</script>

<template>
    <ForumHead :title="forum.name" />

    <div class="flex flex-col gap-6">
        <Breadcrumb :crumbs="breadcrumb" :current="forum.name" />

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-2">
                <h1
                    class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]"
                >
                    {{ forum.name }}
                </h1>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="rounded-xs bg-brand px-2 py-[3px] text-[11px] font-bold tracking-[0.08em] text-white"
                        >{{ forum.kind.toUpperCase() }}</span
                    >
                    <span
                        v-if="forum.description"
                        class="text-sm text-subtle"
                        >{{ forum.description }}</span
                    >
                </div>
                <p
                    v-if="!forum.isOpen"
                    class="m-0 text-sm font-semibold text-subtle"
                >
                    This forum is closed to new posts.
                </p>
            </div>
            <slot name="actions" />
        </div>

        <ForumSection
            v-if="subforums.length"
            :title="forum.isCategory ? 'Forums' : 'Sub-forums'"
            :forums="subforums"
        />

        <slot />
    </div>
</template>
