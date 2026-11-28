<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PageLinks from '@/components/forums/PageLinks.vue';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';
import { Search } from '@/lib/icons';
import type { Pagination } from '@/types/forums';
import type { ConversationRow } from '@/types/messages';

defineProps<{
    folder: 'inbox' | 'archived';
    conversations: ConversationRow[];
    pagination: Pagination;
    unread: number;
    canSend: boolean;
}>();

const { relative } = useDates();

function withText(row: ConversationRow): string {
    if (row.with.length === 0) {
        return 'Just you';
    }

    return (
        row.with.join(', ') +
        (row.withMore > 0 ? ` and ${row.withMore} more` : '')
    );
}

const tab =
    'inline-flex min-h-11 items-center border-b-2 px-3 font-semibold no-underline';
</script>

<template>
    <PageHead title="Messages" noindex />

    <div class="flex flex-col gap-5">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-2">
                <p class="fa-kicker">Private messages</p>
                <h1
                    class="fa-heading m-0 text-[28px] leading-none sm:text-[44px]"
                >
                    Messages
                </h1>
            </div>
            <Link
                v-if="canSend"
                href="/messages/new"
                class="inline-flex min-h-11 items-center rounded bg-action px-[22px] text-[15px] font-semibold text-white no-underline hover:text-white"
                >New message</Link
            >
        </div>

        <form
            role="search"
            action="/search"
            method="get"
            class="relative flex max-w-[420px] items-center"
        >
            <input type="hidden" name="area" value="messages" />
            <label for="messages-search" class="sr-only"
                >Search your messages</label
            >
            <Search
                class="pointer-events-none absolute left-3 size-3.5 text-subtle"
            />
            <input
                id="messages-search"
                name="q"
                type="search"
                placeholder="Search your messages"
                class="min-h-11 w-full rounded border border-line bg-ground py-0 pr-3 pl-[34px] text-ink placeholder:text-subtle"
            />
        </form>

        <nav aria-label="Folders" class="flex gap-1 border-b border-line">
            <Link
                href="/messages"
                :class="[
                    tab,
                    folder === 'inbox'
                        ? 'border-brand text-ink'
                        : 'border-transparent text-subtle',
                ]"
                :aria-current="folder === 'inbox' ? 'page' : undefined"
                >Inbox<template v-if="unread > 0">
                    ({{ unread }} unread)</template
                ></Link
            >
            <Link
                href="/messages?folder=archived"
                :class="[
                    tab,
                    folder === 'archived'
                        ? 'border-brand text-ink'
                        : 'border-transparent text-subtle',
                ]"
                :aria-current="folder === 'archived' ? 'page' : undefined"
                >Archived</Link
            >
        </nav>

        <p
            v-if="conversations.length === 0"
            class="m-0 rounded border border-line bg-surface p-5 text-subtle"
        >
            {{
                folder === 'archived'
                    ? 'Nothing archived. Archived conversations come back to your inbox when a new message arrives.'
                    : 'No conversations yet.'
            }}
        </p>

        <ul
            v-else
            class="m-0 flex list-none flex-col overflow-hidden rounded border border-line bg-surface p-0"
        >
            <li
                v-for="row in conversations"
                :key="row.id"
                class="border-b border-line last:border-b-0"
            >
                <Link
                    :href="row.url"
                    class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 text-ink no-underline hover:bg-chip sm:px-5"
                >
                    <span
                        :class="[
                            'size-2.5 flex-none rounded-full',
                            row.unread && !row.muted
                                ? 'bg-brand'
                                : 'bg-transparent',
                        ]"
                        aria-hidden="true"
                    />
                    <span
                        class="flex min-w-0 flex-[1_1_240px] flex-col gap-0.5"
                    >
                        <span
                            :class="[
                                'break-words',
                                row.unread ? 'font-bold' : 'font-semibold',
                            ]"
                            >{{ row.subject }}
                            <span v-if="row.unread" class="sr-only"
                                >(unread)</span
                            ></span
                        >
                        <span class="text-[13px] text-subtle"
                            >With {{ withText(row) }}</span
                        >
                    </span>
                    <span
                        class="flex flex-none flex-col items-start gap-0.5 text-[13px] text-subtle sm:items-end"
                    >
                        <span v-if="row.last"
                            >{{ row.last.by }} ·
                            {{ relative(row.last.at) }}</span
                        >
                        <span
                            >{{ row.messages }}
                            {{ row.messages === 1 ? 'message' : 'messages'
                            }}<template v-if="row.muted">
                                · muted</template
                            ></span
                        >
                    </span>
                </Link>
            </li>
        </ul>

        <PageLinks :pagination="pagination" label="Pages of conversations" />
    </div>
</template>
