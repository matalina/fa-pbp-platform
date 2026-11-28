<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';

type Row = {
    id: number;
    name: string;
    type: 'category' | 'forum';
    kind: 'ic' | 'ooc';
    view: string;
    post: string;
    isOpen: boolean;
    isArchived: boolean;
    threads: number;
    depth: number;
    first: boolean;
    last: boolean;
    url: string;
};

defineProps<{ tree: Row[] }>();

const viewLabel: Record<string, string> = {
    everyone: 'Everyone',
    members: 'Members',
    groups: 'Chosen groups',
};

function move(row: Row, direction: 'up' | 'down'): void {
    router.post(
        `/admin/forums/${row.id}/move`,
        { direction },
        { preserveScroll: true },
    );
}
</script>

<template>
    <PageHead title="Forum setup" />

    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="fa-kicker">Admin</p>
                <h1
                    class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]"
                >
                    Forum setup
                </h1>
                <p class="mt-2 max-w-[70ch] text-subtle">
                    Categories, forums and sub-forums. Move them with up and
                    down, or open one to change its parent, type and who can see
                    it. Moderators are on
                    <Link href="/moderation/forums">Forum moderators</Link>.
                </p>
            </div>
            <Link
                href="/admin/forums/new"
                class="inline-flex min-h-11 items-center rounded border border-line bg-surface px-4 font-semibold"
                >New category</Link
            >
        </div>

        <ul class="m-0 list-none rounded border border-line bg-surface p-0">
            <li
                v-for="row in tree"
                :key="row.id"
                class="flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-line py-2 pr-3 first:border-t-0"
                :style="{ paddingLeft: `${12 + row.depth * 24}px` }"
            >
                <span class="flex gap-1">
                    <button
                        type="button"
                        class="flex size-11 items-center justify-center rounded border border-line disabled:opacity-30"
                        :disabled="row.first"
                        :aria-label="`Move ${row.name} up`"
                        @click="move(row, 'up')"
                    >
                        ↑
                    </button>
                    <button
                        type="button"
                        class="flex size-11 items-center justify-center rounded border border-line disabled:opacity-30"
                        :disabled="row.last"
                        :aria-label="`Move ${row.name} down`"
                        @click="move(row, 'down')"
                    >
                        ↓
                    </button>
                </span>
                <Link
                    :href="`/admin/forums/${row.id}`"
                    :class="
                        row.type === 'category'
                            ? 'font-bold tracking-wide uppercase'
                            : 'font-semibold'
                    "
                    >{{ row.name }}</Link
                >
                <span class="text-[13px] text-subtle">
                    {{
                        row.type === 'category'
                            ? 'Category'
                            : row.kind.toUpperCase()
                    }}
                    · {{ viewLabel[row.view] ?? row.view }}
                    <template v-if="row.type === 'forum'">
                        · {{ row.threads.toLocaleString() }} threads</template
                    >
                    <template v-if="!row.isOpen"> · closed</template>
                    <template v-if="row.isArchived"> · archived</template>
                </span>
                <Link
                    :href="`/admin/forums/new?parent=${row.id}`"
                    class="ml-auto text-sm"
                    >Add
                    {{
                        row.type === 'category' ? 'a forum' : 'a sub-forum'
                    }}</Link
                >
            </li>
        </ul>
    </div>
</template>
