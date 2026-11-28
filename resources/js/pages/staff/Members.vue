<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import PageLinks from '@/components/forums/PageLinks.vue';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';
import type { Pagination } from '@/types/forums';

type Member = {
    id: number;
    name: string;
    url: string;
    email: string | null;
    characters: number;
    groups: string[];
    status: string;
    isAdmin: boolean;
    suspended: boolean;
    joined: string | null;
    lastActive: string | null;
};

const props = defineProps<{
    members: Member[];
    pagination: Pagination;
    filters: { q: string; show: string };
    canSeeEmail: boolean;
}>();

const q = ref(props.filters.q);
const show = ref(props.filters.show);

const shows = [
    { value: 'all', label: 'Everyone' },
    { value: 'pending', label: 'Waiting for approval' },
    { value: 'suspended', label: 'Suspended' },
    { value: 'banned', label: 'Banned' },
    { value: 'staff', label: 'Staff' },
    { value: 'admins', label: 'Admins' },
];

const statusLabel: Record<string, string> = {
    pending: 'Waiting',
    rejected: 'Not approved',
    banned: 'Banned',
    deleted: 'Deleted',
};

function search(): void {
    router.get(
        '/staff/members',
        {
            q: q.value || undefined,
            show: show.value === 'all' ? undefined : show.value,
        },
        { preserveState: true },
    );
}

const { format } = useDates();
</script>

<template>
    <PageHead title="Members" />

    <div class="flex flex-col gap-6">
        <div>
            <p class="fa-kicker">People</p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                Members
            </h1>
            <p class="mt-2 max-w-[70ch] text-subtle">
                Every login: its characters and groups. Open one to rename,
                suspend or ban it.
            </p>
        </div>

        <form
            role="search"
            class="flex flex-wrap items-end gap-3"
            @submit.prevent="search"
        >
            <div class="flex min-w-0 flex-[1_1_240px] flex-col gap-1.5">
                <label
                    for="members-q"
                    class="text-[13px] font-semibold text-subtle"
                    >{{
                        canSeeEmail
                            ? 'Account, character or email'
                            : 'Account or character'
                    }}</label
                >
                <input
                    id="members-q"
                    v-model="q"
                    type="search"
                    class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                />
            </div>
            <div class="flex flex-col gap-1.5">
                <label
                    for="members-show"
                    class="text-[13px] font-semibold text-subtle"
                    >Show</label
                >
                <select
                    id="members-show"
                    v-model="show"
                    class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                >
                    <option v-for="s in shows" :key="s.value" :value="s.value">
                        {{ s.label }}
                    </option>
                </select>
            </div>
            <button
                type="submit"
                class="min-h-11 rounded border border-line bg-surface px-4 font-semibold"
            >
                Search
            </button>
        </form>

        <p class="m-0 text-sm text-subtle">
            {{ pagination.total.toLocaleString() }}
            {{ pagination.total === 1 ? 'login' : 'logins' }}
        </p>

        <p
            v-if="members.length === 0"
            class="m-0 rounded border border-line bg-surface p-5 text-subtle"
        >
            Nobody matches.
        </p>
        <ul
            v-else
            class="m-0 list-none rounded border border-line bg-surface p-0"
        >
            <li
                v-for="m in members"
                :key="m.id"
                class="flex flex-col gap-1 border-t border-line px-4 py-3 first:border-t-0"
            >
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <Link :href="m.url" class="font-semibold">{{
                        m.name
                    }}</Link>
                    <span
                        v-if="statusLabel[m.status]"
                        class="rounded bg-chip px-2 py-0.5 text-xs"
                        >{{ statusLabel[m.status] }}</span
                    >
                    <span
                        v-if="m.suspended"
                        class="rounded bg-amber-bg px-2 py-0.5 text-xs text-amber-ink"
                        >Suspended</span
                    >
                    <span
                        v-if="m.isAdmin"
                        class="rounded bg-chip px-2 py-0.5 text-xs"
                        >Admin</span
                    >
                    <span
                        v-if="m.email"
                        class="font-mono text-xs text-subtle"
                        >{{ m.email }}</span
                    >
                </div>
                <p class="m-0 text-[13px] text-subtle">
                    {{ m.characters }}
                    {{ m.characters === 1 ? 'character' : 'characters' }}
                    <template v-if="m.groups.length">
                        · {{ m.groups.join(', ') }}</template
                    >
                    · joined {{ format(m.joined) }}
                    <template v-if="m.lastActive">
                        · last active {{ format(m.lastActive) }}</template
                    >
                </p>
            </li>
        </ul>

        <PageLinks :pagination="pagination" label="Pages of members" />
    </div>
</template>
