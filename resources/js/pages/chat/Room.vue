<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import { toast } from 'vue-sonner';
import ChatComposer from '@/components/chat/ChatComposer.vue';
import ChatLine from '@/components/chat/ChatLine.vue';
import ChatPeople from '@/components/chat/ChatPeople.vue';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';
import { requestJson } from '@/lib/http';
import { LockKeyhole, X } from '@/lib/icons';
import { joinPrivate } from '@/lib/realtime';
import type { PrivateRoom } from '@/lib/realtime';
import type {
    ChatMessage,
    ChatPerson,
    ChatRestriction,
    ChatRoster,
    ChatSidebarGroup,
    SpeakAsOption,
} from '@/types/chat';

/**
 * A chat channel, live over Reverb: the channel list, the history (new
 * messages arrive as they're said), who's here, and the message box.
 * The live channel only says "something changed" with an id; this page
 * fetches what it may see.
 */
const props = defineProps<{
    channel: {
        id: number;
        name: string;
        slug: string;
        topic: string | null;
        isIc: boolean;
        isPrivate: boolean;
    };
    sidebar: ChatSidebarGroup[];
    messages: ChatMessage[];
    hasOlder: boolean;
    highlight: number | null;
    speakAs: SpeakAsOption[];
    cannotPost: string | null;
    roster: ChatRoster;
    moderator: boolean;
    restrictions: ChatRestriction[];
    botName: string;
    maxLength: number;
    isStaff: boolean;
}>();

const page = usePage<{ realtime: { key: string } | null }>();
const { format } = useDates();
const base = `/chat/${props.channel.slug}`;

const messages = ref<ChatMessage[]>([...props.messages]);
const hasOlder = ref(props.hasOlder);
const roster = ref<ChatRoster>(props.roster);
const cannotPost = ref<string | null>(props.cannotPost);
const sidebar = ref<ChatSidebarGroup[]>(props.sidebar);
const list = ref<HTMLElement | null>(null);
const composer = ref<InstanceType<typeof ChatComposer> | null>(null);
const panel = ref<'channels' | 'people' | null>(null);
const unseen = ref(0);
const sending = ref(false);
const sendError = ref<string | null>(null);
const typing = ref<Record<string, number>>({});
const history = ref<{ text: string; at: string }[] | null>(null);

/* Speak as -------------------------------------------------------- */

const storageKey = `chat-as:${props.channel.id}`;

function initialSpeaker(): string {
    const saved =
        typeof window !== 'undefined'
            ? window.localStorage.getItem(storageKey)
            : null;

    if (saved && props.speakAs.some((o) => o.value === saved)) {
        return saved;
    }

    return props.speakAs[0]?.value ?? 'account';
}

const as = ref(initialSpeaker());
const speakerName = computed(
    () =>
        props.speakAs
            .find((o) => o.value === as.value)
            ?.label.replace(/ \(account\)$/, '') ?? '',
);

watch(as, (value) => {
    window.localStorage.setItem(storageKey, value);
    void checkIn(false);
});

/* History ------------------------------------------------------- */

const lastId = computed(() =>
    messages.value.reduce((max, m) => Math.max(max, m.id), 0),
);

function nearBottom(): boolean {
    const el = list.value;

    return !el || el.scrollHeight - el.scrollTop - el.clientHeight < 120;
}

async function toBottom(): Promise<void> {
    await nextTick();
    const el = list.value;

    if (el) {
        el.scrollTop = el.scrollHeight;
    }

    unseen.value = 0;
}

function merge(incoming: ChatMessage[]): number {
    let added = 0;

    for (const message of incoming) {
        const index = messages.value.findIndex((m) => m.id === message.id);

        if (index >= 0) {
            messages.value[index] = message;
        } else {
            messages.value.push(message);
            added++;
        }
    }

    messages.value.sort((a, b) => a.id - b.id);

    return added;
}

let fetching = false;
let again = false;

async function fetchNewer(): Promise<void> {
    if (fetching) {
        again = true;

        return;
    }

    fetching = true;

    try {
        const stick = nearBottom();
        const data = await requestJson<{ messages: ChatMessage[] }>(
            'GET',
            `${base}/messages?after=${lastId.value}`,
        );
        const added = merge(data.messages);

        if (stick) {
            await toBottom();
        } else {
            unseen.value += added;
        }
    } catch {
        // The next change or check-in tries again.
    } finally {
        fetching = false;

        if (again) {
            again = false;
            void fetchNewer();
        }
    }
}

async function loadOlder(): Promise<void> {
    const first = messages.value[0];

    if (!first) {
        return;
    }

    const el = list.value;
    const before = el ? el.scrollHeight - el.scrollTop : 0;
    const data = await requestJson<{
        messages: ChatMessage[];
        hasOlder: boolean;
    }>('GET', `${base}/messages?before=${first.id}`);
    merge(data.messages);
    hasOlder.value = data.hasOlder;

    await nextTick();

    if (el) {
        el.scrollTop = el.scrollHeight - before;
    }
}

async function refreshOne(id: number): Promise<void> {
    try {
        const data = await requestJson<{ message: ChatMessage | null }>(
            'GET',
            `/chat/m/${id}`,
        );

        if (data.message === null) {
            messages.value = messages.value.filter((m) => m.id !== id);
        } else {
            merge([data.message]);
        }
    } catch {
        messages.value = messages.value.filter((m) => m.id !== id);
    }
}

/** Day lines between messages, and grouping of one speaker's run. */
const rows = computed(() => {
    let day = '';

    return messages.value.map((message, index) => {
        const thisDay = format(message.at, { dateStyle: 'full' });
        const showDay = thisDay !== day;
        day = thisDay;
        const prev = messages.value[index - 1];
        const grouped =
            !showDay &&
            prev !== undefined &&
            prev.who.name === message.who.name &&
            prev.who.kind === message.who.kind &&
            message.kind !== 'announce' &&
            prev.kind !== 'announce' &&
            message.at !== null &&
            prev.at !== null &&
            new Date(message.at).getTime() - new Date(prev.at).getTime() <
                5 * 60 * 1000;

        return {
            message,
            grouped,
            day: showDay
                ? format(message.at, {
                      day: 'numeric',
                      month: 'short',
                      year: 'numeric',
                      weekday: 'short',
                  })
                : null,
        };
    });
});

/* Saying things ------------------------------------------------- */

async function send(text: string): Promise<void> {
    sending.value = true;
    sendError.value = null;

    try {
        const data = await requestJson<{ message: ChatMessage }>(
            'POST',
            `${base}/messages`,
            {
                message: text,
                as: as.value,
            },
        );
        merge([data.message]);
        composer.value?.clear();
        await toBottom();
    } catch (e) {
        sendError.value = (e as Error).message;
    } finally {
        sending.value = false;
    }
}

async function edit(message: ChatMessage, text: string): Promise<void> {
    try {
        const data = await requestJson<{ message: ChatMessage }>(
            'PUT',
            `/chat/m/${message.id}`,
            {
                message: text,
            },
        );
        merge([data.message]);
    } catch (e) {
        toast.error((e as Error).message);
    }
}

async function report(message: ChatMessage): Promise<void> {
    const reason = window.prompt('Say briefly what’s wrong with the message.');

    if (!reason || !reason.trim()) {
        return;
    }

    try {
        await requestJson('POST', `/chat/m/${message.id}/report`, { reason });
        toast.success('Thanks: the moderators will take a look.');
    } catch (e) {
        toast.error((e as Error).message);
    }
}

async function hide(message: ChatMessage): Promise<void> {
    const reason = window.prompt('Hide this message. Reason (optional):', '');

    if (reason === null) {
        return;
    }

    try {
        const data = await requestJson<{ message: ChatMessage }>(
            'POST',
            `/chat/m/${message.id}/hide`,
            { reason },
        );
        merge([data.message]);
    } catch (e) {
        toast.error((e as Error).message);
    }
}

async function restore(message: ChatMessage): Promise<void> {
    try {
        const data = await requestJson<{ message: ChatMessage }>(
            'POST',
            `/chat/m/${message.id}/restore`,
        );
        merge([data.message]);
    } catch (e) {
        toast.error((e as Error).message);
    }
}

async function remove(message: ChatMessage): Promise<void> {
    const reason = window.prompt(
        'Delete this message for good? It can’t be undone. Reason (optional):',
        '',
    );

    if (reason === null) {
        return;
    }

    try {
        await requestJson('DELETE', `/chat/m/${message.id}`, { reason });
        messages.value = messages.value.filter((m) => m.id !== message.id);
    } catch (e) {
        toast.error((e as Error).message);
    }
}

async function showHistory(message: ChatMessage): Promise<void> {
    try {
        const data = await requestJson<{
            versions: { text: string; at: string }[];
        }>('GET', `/chat/m/${message.id}/history`);
        history.value = data.versions;
    } catch (e) {
        toast.error((e as Error).message);
    }
}

/* Moderating people --------------------------------------------- */

async function restrict(
    person: ChatPerson,
    kind: 'mute' | 'remove',
    minutes: number | null,
): Promise<void> {
    const reason = window.prompt(
        `${kind === 'mute' ? 'Mute' : 'Remove'} ${person.account}. Reason (optional):`,
        '',
    );

    if (reason === null) {
        return;
    }

    try {
        const data = await requestJson<{ toast: string }>(
            'POST',
            `${base}/restrictions`,
            {
                user_id: person.userId,
                kind,
                minutes,
                reason,
            },
        );
        toast.success(data.toast);
        router.reload({ only: ['restrictions'] });
    } catch (e) {
        toast.error((e as Error).message);
    }
}

async function lift(restriction: ChatRestriction): Promise<void> {
    try {
        await requestJson('POST', `/chat/restrictions/${restriction.id}/lift`);
        router.reload({ only: ['restrictions'] });
    } catch (e) {
        toast.error((e as Error).message);
    }
}

/* Presence -------------------------------------------------------- */

async function checkIn(arrived: boolean): Promise<void> {
    try {
        await requestJson('POST', `${base}/presence`, {
            as: as.value,
            arrived,
        });
    } catch {
        // Tried again on the next beat.
    }
}

function leave(): void {
    const token = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
    void fetch(`${base}/leave`, {
        method: 'POST',
        keepalive: true,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': token ? decodeURIComponent(token[1]) : '',
        },
    }).catch(() => {});
}

async function refreshRoster(): Promise<void> {
    try {
        const data = await requestJson<
            ChatRoster & { cannotPost: string | null }
        >('GET', `${base}/people`);
        roster.value = { people: data.people, hidden: data.hidden };
        cannotPost.value = data.cannotPost;
    } catch {
        // Removed from the channel by a moderator (or it's gone).
        toast.info('You can no longer open this channel.');
        router.visit('/chat');
    }
}

/* Live ------------------------------------------------------------ */

type Activity = {
    type: 'posted' | 'changed' | 'deleted' | 'roster';
    id: number | null;
};

const rooms: PrivateRoom[] = [];
let beat: number | undefined;
let unreadTimer: number | undefined;

function onActivity(event: Activity): void {
    switch (event.type) {
        case 'posted':
            void fetchNewer();
            break;
        case 'changed':
            if (event.id !== null) {
                void refreshOne(event.id);
            }

            break;
        case 'deleted':
            messages.value = messages.value.filter((m) => m.id !== event.id);
            break;
        case 'roster':
            void refreshRoster();
            break;
    }
}

function onTyping(payload: { name?: string }): void {
    if (!payload.name) {
        return;
    }

    typing.value = { ...typing.value, [payload.name]: Date.now() };
    window.setTimeout(() => {
        const next = { ...typing.value };

        for (const [name, at] of Object.entries(next)) {
            if (Date.now() - at > 4000) {
                delete next[name];
            }
        }

        typing.value = next;
    }, 4500);
}

const typingLine = computed(() => {
    const names = Object.keys(typing.value);

    if (names.length === 0) {
        return '';
    }

    return names.length === 1
        ? `${names[0]} is typing…`
        : `${names.slice(0, -1).join(', ')} and ${names[names.length - 1]} are typing…`;
});

function whisperTyping(): void {
    rooms[0]?.whisper('typing', { name: speakerName.value });
}

/** New messages elsewhere: refresh the counts in the channel list (at most every 2 s). */
function otherChannelActivity(event: Activity): void {
    if (event.type !== 'posted') {
        return;
    }

    window.clearTimeout(unreadTimer);
    unreadTimer = window.setTimeout(async () => {
        try {
            const data = await requestJson<{ unread: Record<string, number> }>(
                'GET',
                '/chat/unread',
            );

            for (const group of sidebar.value) {
                for (const link of group.channels) {
                    link.unread = link.current
                        ? 0
                        : (data.unread[link.id] ?? 0);
                }
            }
        } catch {
            // Counts refresh on the next message.
        }
    }, 2000);
}

onMounted(() => {
    rooms.push(
        joinPrivate(
            page.props.realtime,
            `chat.channel.${props.channel.id}`,
            { '.chat.activity': onActivity },
            { typing: onTyping },
            () => {
                void fetchNewer();
                void refreshRoster();
            },
        ),
    );

    for (const group of props.sidebar) {
        for (const link of group.channels) {
            if (!link.current) {
                rooms.push(
                    joinPrivate(
                        page.props.realtime,
                        `chat.channel.${link.id}`,
                        {
                            '.chat.activity': otherChannelActivity,
                        },
                    ),
                );
            }
        }
    }

    void checkIn(true);
    beat = window.setInterval(() => {
        void checkIn(false);
        // A dropped live connection never misses messages for long.
        void fetchNewer();
    }, 20000);
    window.addEventListener('pagehide', leave);

    if (props.highlight) {
        void nextTick(() =>
            document
                .getElementById(`chat-m${props.highlight}`)
                ?.scrollIntoView({ block: 'center' }),
        );
    } else {
        void toBottom();
    }
});

onBeforeUnmount(() => {
    window.clearInterval(beat);
    window.clearTimeout(unreadTimer);
    window.removeEventListener('pagehide', leave);
    rooms.forEach((room) => room.stop());
    leave();
});
</script>

<template>
    <PageHead
        :title="`${channel.name} chat`"
        description="Chat on The First Age."
    />

    <div class="flex min-h-0 flex-1">
        <!-- Channels -->
        <nav
            aria-label="Channels"
            class="flex-col gap-5 overflow-y-auto border-r border-line bg-surface px-3 py-5 lg:flex lg:w-60 lg:flex-none"
            :class="
                panel === 'channels'
                    ? 'fixed inset-0 top-auto z-40 flex h-[70svh] w-full border-t lg:static lg:h-auto'
                    : 'hidden'
            "
        >
            <div class="flex items-center justify-between lg:hidden">
                <span class="font-semibold">Channels</span>
                <button
                    type="button"
                    class="flex h-11 w-11 items-center justify-center"
                    aria-label="Close channels"
                    @click="panel = null"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>
            <div
                v-for="(group, i) in sidebar"
                :key="group.name ?? `none-${i}`"
                class="flex flex-col gap-0.5"
            >
                <h2
                    v-if="group.name"
                    class="m-0 mb-1.5 px-2.5 font-display text-[15px] font-semibold tracking-[0.14em] text-subtle uppercase"
                >
                    {{ group.name }}
                </h2>
                <Link
                    v-for="link in group.channels"
                    :key="link.id"
                    :href="link.url"
                    :aria-current="link.current ? 'page' : undefined"
                    class="flex min-h-11 items-center gap-2 rounded px-2.5 text-[15px] text-ink no-underline hover:bg-chip"
                    :class="
                        link.current
                            ? 'bg-chip font-bold shadow-[inset_3px_0_0_var(--color-brand)]'
                            : 'font-medium'
                    "
                >
                    <span class="flex-1 truncate">{{ link.name }}</span>
                    <LockKeyhole
                        v-if="link.isPrivate"
                        class="h-3 w-3 text-subtle"
                        aria-label="Private"
                    />
                    <span
                        v-if="link.unread > 0"
                        class="min-w-[22px] rounded-full bg-brand px-1.5 py-0.5 text-center text-[11px] font-bold text-white"
                        :aria-label="`${link.unread} new`"
                        >{{ link.unread > 99 ? '99+' : link.unread }}</span
                    >
                </Link>
            </div>
            <p class="mt-auto px-2.5 text-xs leading-normal text-subtle">
                Only staff create channels. {{ botName }} answers when you say
                its name.
            </p>
        </nav>

        <!-- The channel -->
        <section
            class="flex min-w-0 flex-1 flex-col"
            :aria-label="`${channel.name} channel`"
        >
            <div
                class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-line px-3 py-3 sm:px-6"
            >
                <button
                    type="button"
                    class="min-h-11 rounded border border-line px-3 text-sm lg:hidden"
                    @click="panel = panel === 'channels' ? null : 'channels'"
                >
                    Channels
                </button>
                <h1
                    class="m-0 font-display text-[30px] leading-none font-bold tracking-[0.03em] uppercase"
                >
                    {{ channel.name }}
                </h1>
                <span
                    class="rounded-sm border px-2 py-0.5 text-[11px] font-bold tracking-[0.08em]"
                    :class="
                        channel.isIc
                            ? 'border-brand bg-brand text-white'
                            : 'border-line text-ink'
                    "
                    >{{ channel.isIc ? 'IC' : 'OOC' }}</span
                >
                <span v-if="channel.topic" class="text-sm text-subtle">{{
                    channel.topic
                }}</span>
                <button
                    type="button"
                    class="ml-auto min-h-11 rounded border border-line px-3 text-sm xl:hidden"
                    @click="panel = panel === 'people' ? null : 'people'"
                >
                    Here now · {{ roster.people.length + roster.hidden }}
                </button>
            </div>

            <div class="relative flex min-h-0 flex-1 flex-col">
                <div
                    ref="list"
                    role="log"
                    aria-label="Messages"
                    aria-live="polite"
                    class="flex min-h-0 flex-1 flex-col overflow-y-auto px-2 py-3 sm:px-4"
                    @scroll="nearBottom() && (unseen = 0)"
                >
                    <div v-if="hasOlder" class="flex justify-center pb-2">
                        <button
                            type="button"
                            class="min-h-11 text-sm font-semibold text-link"
                            @click="loadOlder"
                        >
                            Show earlier messages
                        </button>
                    </div>
                    <p v-if="messages.length === 0" class="m-auto text-subtle">
                        Nothing said here yet. Say hello!
                    </p>
                    <template v-for="row in rows" :key="row.message.id">
                        <div
                            v-if="row.day"
                            class="self-center py-2 font-mono text-xs font-medium tracking-[0.08em] text-subtle uppercase"
                        >
                            {{ row.day }}
                        </div>
                        <ChatLine
                            :message="row.message"
                            :grouped="row.grouped"
                            :highlight="row.message.id === highlight"
                            @edit="edit"
                            @report="report"
                            @hide="hide"
                            @restore="restore"
                            @remove="remove"
                            @history="showHistory"
                        />
                    </template>
                </div>
                <p
                    class="m-0 h-6 px-4 text-[13px] text-subtle italic sm:px-16"
                    aria-live="polite"
                >
                    {{ typingLine }}
                </p>
                <button
                    v-if="unseen > 0"
                    type="button"
                    class="absolute bottom-8 left-1/2 min-h-11 -translate-x-1/2 rounded-full bg-brand px-4 text-sm font-semibold text-white shadow-lg"
                    @click="toBottom"
                >
                    {{
                        unseen === 1
                            ? '1 new message'
                            : `${unseen} new messages`
                    }}
                </button>
            </div>

            <ChatComposer
                v-if="cannotPost === null && speakAs.length > 0"
                ref="composer"
                v-model:as="as"
                :options="speakAs"
                :is-ic="channel.isIc"
                :max-length="maxLength"
                :busy="sending"
                :error="sendError"
                @send="send"
                @typing="whisperTyping"
            />
            <p
                v-else
                class="m-0 border-t border-line bg-surface px-6 py-4 text-sm text-subtle"
            >
                {{
                    cannotPost ??
                    'IC channels allow characters only. Speak here once one of your characters is approved.'
                }}
            </p>
        </section>

        <!-- People -->
        <aside
            aria-label="In this channel"
            class="overflow-y-auto border-l border-line bg-ground px-4 py-5 xl:block xl:w-60 xl:flex-none"
            :class="
                panel === 'people'
                    ? 'fixed inset-0 top-auto z-40 block h-[70svh] w-full border-t xl:static xl:h-auto'
                    : 'hidden'
            "
        >
            <div class="mb-2 flex justify-end xl:hidden">
                <button
                    type="button"
                    class="flex h-11 w-11 items-center justify-center"
                    aria-label="Close people list"
                    @click="panel = null"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>
            <ChatPeople
                :roster="roster"
                :moderator="moderator"
                :restrictions="restrictions"
                @restrict="restrict"
                @lift="lift"
            />
        </aside>
    </div>

    <!-- Earlier versions of an edited message (moderators) -->
    <div
        v-if="history !== null"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="chat-history-title"
        @click.self="history = null"
        @keydown.esc="history = null"
    >
        <div
            class="max-h-[80svh] w-full max-w-lg overflow-y-auto rounded border border-line bg-surface p-5"
        >
            <div class="mb-3 flex items-center justify-between">
                <h2 id="chat-history-title" class="m-0 text-lg font-semibold">
                    Earlier versions
                </h2>
                <button
                    v-focus
                    type="button"
                    class="flex h-11 w-11 items-center justify-center"
                    aria-label="Close"
                    @click="history = null"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>
            <ol class="m-0 flex list-none flex-col gap-3 p-0">
                <li
                    v-for="(v, i) in history"
                    :key="i"
                    class="rounded border border-line p-3"
                >
                    <p class="m-0 mb-1 text-xs text-subtle">
                        Replaced {{ format(v.at) }}
                    </p>
                    <p class="m-0 whitespace-pre-wrap">{{ v.text }}</p>
                </li>
            </ol>
        </div>
    </div>
</template>
