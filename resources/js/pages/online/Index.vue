<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';

type Row = {
    name: string;
    url?: string;
    hidden?: boolean;
    where: string;
    whereUrl: string | null;
    at: string;
};

defineProps<{
    members: Row[];
    hiddenMembers: number;
    guests: Row[];
    bots: Row[];
    record: { count: number; at: string | null };
    minutes: number;
}>();

const { relative, formatDate } = useDates();
</script>

<template>
    <PageHead
        title="Who’s online"
        description="Members, guests and search-engine bots on the site right now."
    />

    <div class="flex flex-col gap-6">
        <div>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                Who’s online
            </h1>
            <p class="mt-2 text-subtle">
                Everyone active in the last {{ minutes }} minutes.
                <template v-if="record.count > 0">
                    Most online at once: {{ record.count
                    }}<template v-if="record.at">
                        , on {{ formatDate(record.at) }}</template
                    >.
                </template>
                <Link href="/settings/forums"
                    >Hide yourself from this list</Link
                >
            </p>
        </div>

        <section aria-labelledby="online-members">
            <h2
                id="online-members"
                class="m-0 mb-2 font-display text-xl font-semibold tracking-[0.08em] uppercase"
            >
                Members ({{ members.length + hiddenMembers }})
            </h2>
            <p
                v-if="members.length === 0 && hiddenMembers === 0"
                class="m-0 text-subtle"
            >
                No members right now.
            </p>
            <ul
                v-else
                class="m-0 list-none rounded border border-line bg-surface p-0"
            >
                <li
                    v-for="row in members"
                    :key="`m-${row.url}`"
                    class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-line px-4 py-3 last:border-b-0"
                >
                    <span>
                        <Link
                            :href="row.url ?? '#'"
                            :class="[
                                'font-semibold',
                                row.hidden ? 'italic' : '',
                            ]"
                            :title="
                                row.hidden ? 'Hidden from members' : undefined
                            "
                            ><template v-if="row.hidden"
                                ><span aria-hidden="true">[</span>{{ row.name
                                }}<span aria-hidden="true">]</span
                                ><span class="sr-only">
                                    (hidden)</span
                                ></template
                            ><template v-else>{{ row.name }}</template></Link
                        >
                        <span class="block text-sm text-subtle">
                            <Link v-if="row.whereUrl" :href="row.whereUrl">{{
                                row.where
                            }}</Link>
                            <template v-else>{{ row.where }}</template>
                        </span>
                    </span>
                    <span class="font-mono text-xs text-subtle">{{
                        relative(row.at)
                    }}</span>
                </li>
                <li
                    v-if="hiddenMembers > 0"
                    class="px-4 py-3 text-sm text-subtle"
                >
                    And {{ hiddenMembers }} hidden
                    {{ hiddenMembers === 1 ? 'member' : 'members' }}.
                </li>
            </ul>
        </section>

        <section
            v-for="group in [
                { id: 'online-guests', title: 'Guests', rows: guests },
                { id: 'online-bots', title: 'Search-engine bots', rows: bots },
            ]"
            :key="group.id"
            :aria-labelledby="group.id"
        >
            <h2
                :id="group.id"
                class="m-0 mb-2 font-display text-xl font-semibold tracking-[0.08em] uppercase"
            >
                {{ group.title }} ({{ group.rows.length }})
            </h2>
            <p v-if="group.rows.length === 0" class="m-0 text-subtle">
                None right now.
            </p>
            <ul
                v-else
                class="m-0 list-none rounded border border-line bg-surface p-0"
            >
                <li
                    v-for="(row, index) in group.rows"
                    :key="index"
                    class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-line px-4 py-3 last:border-b-0"
                >
                    <span>
                        <span class="font-semibold">{{ row.name }}</span>
                        <span class="block text-sm text-subtle">
                            <Link v-if="row.whereUrl" :href="row.whereUrl">{{
                                row.where
                            }}</Link>
                            <template v-else>{{ row.where }}</template>
                        </span>
                    </span>
                    <span class="font-mono text-xs text-subtle">{{
                        relative(row.at)
                    }}</span>
                </li>
            </ul>
        </section>
    </div>
</template>
