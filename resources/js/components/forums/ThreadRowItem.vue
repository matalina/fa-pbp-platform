<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AscendancyMark from '@/components/theme/AscendancyMark.vue';
import { useDates } from '@/composables/useDates';
import { LockKeyhole, Thumbtack } from '@/lib/icons';
import type { ThreadRow } from '@/types/forums';

defineProps<{ thread: ThreadRow }>();

const { relative } = useDates();
const count = (n: number): string => n.toLocaleString('en-GB');
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-line px-4 py-3.5 sm:px-5"
    >
        <span
            role="img"
            :aria-label="thread.unread ? 'Unread posts' : 'No unread posts'"
            :class="['size-8 flex-none', thread.unread ? '' : 'opacity-40']"
        >
            <AscendancyMark
                :state="thread.unread ? 'colour' : 'grey'"
                :size="32"
            />
        </span>
        <div class="flex min-w-0 flex-[999_1_320px] flex-col gap-1">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <Thumbtack
                    v-if="thread.isSticky"
                    class="size-3.5 text-link"
                    aria-hidden="false"
                    aria-label="Pinned"
                    role="img"
                />
                <LockKeyhole
                    v-if="thread.isClosed"
                    class="size-3.5 text-subtle"
                    aria-hidden="false"
                    aria-label="Locked"
                    role="img"
                />
                <span
                    v-if="thread.isComplete"
                    class="rounded-xs bg-chip px-1.5 py-px text-[11px] font-semibold text-ink"
                    >Complete</span
                >
                <span
                    v-if="thread.isSceneClosed"
                    class="rounded-xs bg-chip px-1.5 py-px text-[11px] font-semibold text-subtle"
                    title="Not open to new characters joining"
                    >Closed</span
                >
                <span
                    v-if="thread.isNsfw"
                    class="rounded-xs bg-amber-bg px-1.5 py-px text-[11px] font-bold tracking-[0.08em] text-amber-ink"
                    >NSFW</span
                >
                <span
                    v-if="thread.isHidden"
                    class="rounded-xs border border-dashed border-amber-ink/60 px-1.5 py-px text-[11px] font-bold tracking-[0.08em] text-amber-ink"
                    >HIDDEN</span
                >
                <Link
                    :href="thread.url"
                    :class="[
                        'text-[17px] text-ink no-underline hover:text-link',
                        thread.unread ? 'font-bold' : 'font-semibold',
                    ]"
                    ><template v-if="thread.isMoved">Moved: </template
                    >{{ thread.subject }}</Link
                >
                <Link
                    v-if="thread.unread"
                    :href="thread.newUrl"
                    class="text-xs font-semibold"
                    >First unread</Link
                >
            </div>
            <span class="text-[13px] text-subtle">
                Started by {{ thread.startedBy }}
                <template v-if="thread.forum">
                    · in
                    <Link :href="thread.forum.url">{{
                        thread.forum.name
                    }}</Link>
                </template>
            </span>
        </div>
        <div class="flex flex-[1_1_140px] gap-6 text-[13px] text-subtle">
            <div class="flex flex-col">
                <span class="font-mono text-[15px] text-ink">{{
                    count(thread.replies)
                }}</span
                >replies
            </div>
            <div class="flex flex-col">
                <span class="font-mono text-[15px] text-ink">{{
                    count(thread.views)
                }}</span
                >views
            </div>
        </div>
        <div
            class="flex min-w-0 flex-[1_1_200px] flex-col gap-0.5 text-[13px] text-subtle"
        >
            <template v-if="thread.lastPost">
                <Link
                    :href="thread.lastPost.url"
                    class="font-semibold no-underline"
                    >Last post {{ relative(thread.lastPost.at) }}</Link
                >
                <span>by {{ thread.lastPost.by }}</span>
            </template>
        </div>
    </div>
</template>
