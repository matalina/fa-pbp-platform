<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';

type ForumRow = {
    id: number;
    name: string;
    depth: number;
    isCategory: boolean;
    groups: number[];
};

defineProps<{ forums: ForumRow[]; groups: { id: number; name: string }[] }>();

function toggle(forum: ForumRow, groupId: number, on: boolean): void {
    const groups = on
        ? [...forum.groups, groupId]
        : forum.groups.filter((g) => g !== groupId);
    router.put(
        `/moderation/forums/${forum.id}`,
        { groups },
        { preserveScroll: true },
    );
}
</script>

<template>
    <PageHead title="Forum moderators" />

    <div class="flex flex-col gap-6">
        <div>
            <p class="fa-kicker">Moderation</p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                Forum moderators
            </h1>
            <p class="mt-2 max-w-[70ch] text-subtle">
                Staff moderate everywhere. Give a group a forum and its members
                moderate it and every forum below it. Changes go in the
                moderation log.
            </p>
        </div>

        <p
            v-if="groups.length === 0"
            class="m-0 rounded border border-line bg-surface p-5 text-subtle"
        >
            There are no groups besides Staff yet.
        </p>

        <ul
            v-else
            class="m-0 list-none rounded border border-line bg-surface p-0"
        >
            <li
                v-for="forum in forums"
                :key="forum.id"
                class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line px-4 py-2 first:border-t-0"
            >
                <span
                    :class="[
                        'min-w-0 flex-[1_1_240px]',
                        forum.isCategory
                            ? 'font-display font-semibold uppercase'
                            : 'font-semibold',
                    ]"
                    :style="{ paddingLeft: `${forum.depth * 1.25}rem` }"
                    >{{ forum.name }}</span
                >
                <fieldset class="m-0 flex flex-wrap gap-3 border-0 p-0">
                    <legend class="sr-only">
                        Moderators of {{ forum.name }}
                    </legend>
                    <label
                        v-for="g in groups"
                        :key="g.id"
                        class="flex min-h-10 items-center gap-2 text-sm"
                    >
                        <input
                            type="checkbox"
                            class="size-4"
                            :checked="forum.groups.includes(g.id)"
                            @change="
                                toggle(
                                    forum,
                                    g.id,
                                    ($event.target as HTMLInputElement).checked,
                                )
                            "
                        />
                        {{ g.name }}
                    </label>
                </fieldset>
            </li>
        </ul>
    </div>
</template>
