<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';

type ReportRow = {
    id: number;
    reason: string;
    at: string | null;
    reporter: string;
    forum: string | null;
    post: {
        url: string;
        thread: string;
        author: string;
        excerpt: string;
        isHidden: boolean;
    } | null;
    message: {
        url: string;
        conversation: string;
        author: string;
        excerpt: string;
    } | null;
    chat: {
        url: string | null;
        channel: string;
        author: string | null;
        excerpt: string | null;
        isHidden: boolean;
    } | null;
    handledBy: string | null;
    handledAt: string | null;
    handledNote: string | null;
};

defineProps<{
    status: 'open' | 'handled';
    reports: ReportRow[];
    openCount: number;
}>();

const notes = reactive<Record<number, string>>({});
const errors = reactive<Record<number, string>>({});

function handle(report: ReportRow): void {
    delete errors[report.id];
    router.post(
        `/moderation/reports/${report.id}/handle`,
        { note: notes[report.id] ?? '' },
        {
            preserveScroll: true,
            onError: (e) => (errors[report.id] = e.note ?? ''),
        },
    );
}

const { format } = useDates();
const tab = (active: boolean) => [
    'flex min-h-10 items-center rounded px-3 text-[13px] font-semibold no-underline',
    active ? 'bg-chip text-ink' : 'text-subtle hover:bg-chip/60',
];
</script>

<template>
    <PageHead title="Reports" />

    <div class="flex flex-col gap-6">
        <div>
            <p class="fa-kicker">Moderation</p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                Reports
            </h1>
            <p class="mt-2 max-w-[70ch] text-subtle">
                Posts members reported in the forums you moderate, and private
                messages if you handle those (the reported conversation opens to
                you, and no other). Mark each handled with a note for the other
                moderators; the moderation log keeps it.
            </p>
        </div>

        <nav aria-label="Report status" class="flex gap-1">
            <Link
                href="/moderation/reports"
                :class="tab(status === 'open')"
                :aria-current="status === 'open' ? 'page' : undefined"
                >Open ({{ openCount }})</Link
            >
            <Link
                href="/moderation/reports?status=handled"
                :class="tab(status === 'handled')"
                :aria-current="status === 'handled' ? 'page' : undefined"
                >Handled</Link
            >
        </nav>

        <p
            v-if="reports.length === 0"
            class="m-0 rounded border border-line bg-surface p-5 text-subtle"
        >
            {{
                status === 'open' ? 'Nothing waiting.' : 'Nothing handled yet.'
            }}
        </p>

        <ul v-else class="m-0 flex list-none flex-col gap-4 p-0">
            <li
                v-for="r in reports"
                :key="r.id"
                class="flex flex-col gap-3 rounded border border-line bg-surface p-5"
            >
                <div
                    class="flex flex-wrap items-baseline justify-between gap-2"
                >
                    <p class="m-0 font-semibold">
                        <template v-if="r.post">
                            <Link :href="r.post.url">{{ r.post.thread }}</Link>
                            <span class="font-normal text-subtle">
                                · by {{ r.post.author }}</span
                            >
                            <span
                                v-if="r.post.isHidden"
                                class="ml-1 text-xs text-amber-ink"
                                >(hidden)</span
                            >
                        </template>
                        <template v-else-if="r.message">
                            <span
                                class="mr-1 rounded-xs bg-brand px-1.5 py-px text-[11px] font-bold tracking-[0.08em] text-white"
                                >PRIVATE</span
                            >
                            <Link :href="r.message.url">{{
                                r.message.conversation
                            }}</Link>
                            <span class="font-normal text-subtle">
                                · by {{ r.message.author }}</span
                            >
                        </template>
                        <template v-else-if="r.chat">
                            <span
                                class="mr-1 rounded-xs border border-line px-1.5 py-px text-[11px] font-bold tracking-[0.08em]"
                                >CHAT</span
                            >
                            <Link v-if="r.chat.url" :href="r.chat.url">{{
                                r.chat.channel
                            }}</Link>
                            <template v-else>{{ r.chat.channel }}</template>
                            <span
                                v-if="r.chat.author"
                                class="font-normal text-subtle"
                            >
                                · by {{ r.chat.author }}</span
                            >
                            <span
                                v-if="r.chat.isHidden"
                                class="ml-1 text-xs text-amber-ink"
                                >(hidden)</span
                            >
                            <span
                                v-if="!r.chat.excerpt"
                                class="ml-1 text-xs text-subtle"
                                >(deleted)</span
                            >
                        </template>
                        <template v-else>The post was deleted</template>
                    </p>
                    <span class="text-[13px] text-subtle"
                        >{{
                            r.forum ??
                            (r.message
                                ? 'Private message'
                                : r.chat
                                  ? 'Chat'
                                  : '')
                        }}
                        ·
                        {{ format(r.at) }}</span
                    >
                </div>
                <p class="m-0 rounded bg-chip px-3 py-2 text-[15px]">
                    <span class="font-semibold">{{ r.reporter }}:</span>
                    {{ r.reason }}
                </p>
                <blockquote
                    v-if="r.post"
                    class="m-0 border-l-2 border-line pl-3 text-[15px] text-subtle"
                >
                    {{ r.post.excerpt }}
                </blockquote>
                <blockquote
                    v-else-if="r.message"
                    class="m-0 border-l-2 border-line pl-3 text-[15px] text-subtle"
                >
                    {{ r.message.excerpt }}
                </blockquote>
                <blockquote
                    v-else-if="r.chat?.excerpt"
                    class="m-0 border-l-2 border-line pl-3 text-[15px] text-subtle"
                >
                    {{ r.chat.excerpt }}
                </blockquote>

                <p v-if="status === 'handled'" class="m-0 text-sm">
                    Handled by {{ r.handledBy }}, {{ format(r.handledAt) }}:
                    {{ r.handledNote }}
                </p>
                <form
                    v-else
                    class="flex flex-wrap items-end gap-2"
                    @submit.prevent="handle(r)"
                >
                    <div class="flex min-w-0 flex-[1_1_260px] flex-col gap-1">
                        <label
                            :for="`report-note-${r.id}`"
                            class="text-[13px] font-semibold text-subtle"
                            >What was done</label
                        >
                        <input
                            :id="`report-note-${r.id}`"
                            v-model="notes[r.id]"
                            maxlength="2000"
                            class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                        />
                    </div>
                    <button
                        type="submit"
                        class="min-h-11 rounded bg-action px-4 font-semibold text-white"
                    >
                        Mark handled
                    </button>
                    <p
                        v-if="errors[r.id]"
                        role="alert"
                        class="m-0 w-full text-sm text-destructive"
                    >
                        {{ errors[r.id] }}
                    </p>
                </form>
            </li>
        </ul>
    </div>
</template>
