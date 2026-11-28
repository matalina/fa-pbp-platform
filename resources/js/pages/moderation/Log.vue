<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PageLinks from '@/components/forums/PageLinks.vue';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';
import type { Pagination } from '@/types/forums';

type Entry = {
    id: number;
    action: string;
    by: string;
    at: string | null;
    reason: string | null;
    forum: string | null;
    thread: { subject: string; url: string } | null;
    postUrl: string | null;
    target: string | null;
    details: Record<string, unknown> | null;
};

const props = defineProps<{
    entries: Entry[];
    pagination: Pagination;
    filters: { q: string; action: string; area: string };
    actions: { value: string; label: string }[];
}>();

const q = ref(props.filters.q);
const action = ref(props.filters.action);

function search(): void {
    router.get(
        '/moderation/log',
        {
            q: q.value || undefined,
            action: action.value || undefined,
            area: props.filters.area || undefined,
        },
        { preserveState: true },
    );
}

function detail(e: Entry): string | null {
    const d = e.details ?? {};

    if (typeof d.from === 'string' && typeof d.to === 'string') {
        return `${d.from} → ${d.to}`;
    }

    if (typeof d.excerpt === 'string') {
        return `“${d.excerpt.slice(0, 160)}”`;
    }

    if (typeof d.from_subject === 'string') {
        return `from “${d.from_subject}”`;
    }

    if (typeof d.group === 'string') {
        return `group: ${d.group}`;
    }

    if (typeof d.forum === 'string') {
        return `forum: ${d.forum}`;
    }

    if (Array.isArray(d.scopes)) {
        const until =
            typeof d.until === 'string' ? ` until ${format(d.until)}` : '';

        return `${d.scopes.join(', ')}${until}`;
    }

    if (typeof d.subject === 'string') {
        return `“${d.subject}” (${d.posts ?? '?'} posts)`;
    }

    return null;
}

const { format } = useDates();
const audit = computed(() => props.filters.area === 'admin');
const heading = computed(() => (audit.value ? 'Audit log' : 'Moderation log'));
</script>

<template>
    <PageHead :title="heading" />

    <div class="flex flex-col gap-6">
        <div>
            <p class="fa-kicker">{{ audit ? 'Admin' : 'Moderation' }}</p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                {{ heading }}
            </h1>
            <p class="mt-2 max-w-[70ch] text-subtle">
                {{
                    audit
                        ? 'Every change to members, groups, forums and settings, with who and when.'
                        : 'Every moderator action, with who, what, when and why.'
                }}
            </p>
        </div>

        <form
            role="search"
            class="flex flex-wrap items-end gap-3"
            @submit.prevent="search"
        >
            <div class="flex min-w-0 flex-[1_1_240px] flex-col gap-1.5">
                <label for="log-q" class="text-[13px] font-semibold text-subtle"
                    >Moderator, member, reason, or thread or post number</label
                >
                <input
                    id="log-q"
                    v-model="q"
                    type="search"
                    class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                />
            </div>
            <div class="flex flex-col gap-1.5">
                <label
                    for="log-action"
                    class="text-[13px] font-semibold text-subtle"
                    >Action</label
                >
                <select
                    id="log-action"
                    v-model="action"
                    class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                >
                    <option value="">Any</option>
                    <option
                        v-for="a in actions"
                        :key="a.value"
                        :value="a.value"
                    >
                        {{ a.label }}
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

        <p
            v-if="entries.length === 0"
            class="m-0 rounded border border-line bg-surface p-5 text-subtle"
        >
            Nothing logged{{
                filters.q || filters.action ? ' that matches' : ' yet'
            }}.
        </p>
        <ol
            v-else
            class="m-0 list-none rounded border border-line bg-surface p-0"
        >
            <li
                v-for="e in entries"
                :key="e.id"
                class="flex flex-col gap-1 border-t border-line px-4 py-3 first:border-t-0"
            >
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <span class="font-semibold">{{ e.action }}</span>
                    <span class="text-[13px] text-subtle">by {{ e.by }}</span>
                    <span class="font-mono text-xs text-subtle">{{
                        format(e.at)
                    }}</span>
                </div>
                <p class="m-0 text-[13px]">
                    <template v-if="e.thread"
                        ><Link :href="e.thread.url">{{
                            e.thread.subject
                        }}</Link></template
                    >
                    <template v-if="e.postUrl">
                        · <Link :href="e.postUrl">post</Link></template
                    >
                    <template v-if="e.forum"> · {{ e.forum }}</template>
                    <template v-if="e.target">
                        · member: {{ e.target }}</template
                    >
                </p>
                <p v-if="detail(e)" class="m-0 text-[13px] text-subtle">
                    {{ detail(e) }}
                </p>
                <p v-if="e.reason" class="m-0 text-[15px]">
                    Reason: {{ e.reason }}
                </p>
            </li>
        </ol>

        <PageLinks :pagination="pagination" label="Pages of the log" />
    </div>
</template>
