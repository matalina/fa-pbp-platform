<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AscendancyMark from '@/components/theme/AscendancyMark.vue';
import { useDates } from '@/composables/useDates';
import type { ForumRow } from '@/types/forums';

defineProps<{ forum: ForumRow }>();

const { relative } = useDates();
const count = (n: number): string => n.toLocaleString('en-GB');
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-x-5 gap-y-3 border-t border-line px-4 py-4 sm:px-5"
    >
        <span
            role="img"
            :aria-label="forum.unread ? 'New posts' : 'No new posts'"
            :class="['size-10 flex-none', forum.unread ? '' : 'opacity-40']"
        >
            <AscendancyMark
                :state="forum.unread ? 'colour' : 'grey'"
                :size="40"
            />
        </span>
        <div class="flex min-w-0 flex-[999_1_320px] flex-col gap-1">
            <Link
                :href="forum.url"
                class="font-display text-[21px] font-semibold tracking-[0.02em] text-ink uppercase no-underline hover:text-link"
                >{{ forum.name }}</Link
            >
            <span
                v-if="forum.description"
                class="text-sm leading-normal text-subtle"
                >{{ forum.description }}</span
            >
            <span v-if="!forum.isOpen" class="text-xs font-semibold text-subtle"
                >Closed to new posts</span
            >
            <span
                v-if="forum.subforums.length"
                class="flex flex-wrap gap-x-3 text-sm text-subtle"
            >
                <span class="sr-only">Sub-forums:</span>
                <Link
                    v-for="sub in forum.subforums"
                    :key="sub.id"
                    :href="sub.url"
                    class="font-semibold"
                    >{{ sub.name }}</Link
                >
            </span>
        </div>
        <div class="flex flex-[1_1_140px] gap-6 text-[13px] text-subtle">
            <div class="flex flex-col">
                <span class="font-mono text-[15px] text-ink">{{
                    count(forum.threads)
                }}</span
                >threads
            </div>
            <div class="flex flex-col">
                <span class="font-mono text-[15px] text-ink">{{
                    count(forum.posts)
                }}</span
                >posts
            </div>
        </div>
        <div
            class="flex min-w-0 flex-[1_1_220px] flex-col gap-0.5 text-[13px] text-subtle"
        >
            <template v-if="forum.lastPost">
                <Link
                    :href="forum.lastPost.url"
                    class="truncate font-semibold no-underline"
                    >{{ forum.lastPost.threadTitle }}</Link
                >
                <span
                    >by {{ forum.lastPost.by }} ·
                    {{ relative(forum.lastPost.at) }}</span
                >
            </template>
            <span v-else>No posts yet</span>
        </div>
    </div>
</template>
