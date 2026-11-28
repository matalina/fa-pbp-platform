<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import PostEditor from '@/components/editor/PostEditor.vue';
import PageLinks from '@/components/forums/PageLinks.vue';
import LiveMessages from '@/components/messages/LiveMessages.vue';
import MessageArticle from '@/components/messages/MessageArticle.vue';
import NamePicker from '@/components/messages/NamePicker.vue';
import PageHead from '@/components/PageHead.vue';
import { findCharacters, findRecipients } from '@/lib/messages';
import type { Draft, Pagination } from '@/types/forums';
import type {
    MessageCard,
    MessageNotice,
    Person,
    Picked,
} from '@/types/messages';

const props = defineProps<{
    conversation: {
        id: number;
        subject: string;
        url: string;
        muted: boolean;
        archived: boolean;
        isMember: boolean;
        asModerator: boolean;
    };
    people: Person[];
    messages: (MessageCard | MessageNotice)[];
    pagination: Pagination;
    reply: { draft: Draft | null } | null;
    maxPeople: number;
    canReport: boolean;
}>();

const base = `/messages/${props.conversation.id}`;

/* Reply ------------------------------------------------------------ */

const about = ref<Picked[]>([]);
const form = useForm({ message: props.reply?.draft?.message ?? '' });

function send(): void {
    form.transform((data) => ({
        ...data,
        about: about.value[0]?.id ?? null,
    })).post(`${base}/reply`, {
        onSuccess: () => {
            form.message = '';
            about.value = [];
        },
    });
}

async function quote(message: MessageCard): Promise<void> {
    const name = message.author.name.replace(/'/g, '’');
    const text = `[quote='${name}']${message.source}[/quote]\n`;
    form.message = form.message ? `${form.message.trimEnd()}\n\n${text}` : text;

    await nextTick();
    document.getElementById('message-reply')?.focus();
}

/* People ----------------------------------------------------------- */

const adding = ref(false);
const newPeople = ref<Picked[]>([]);
const add = useForm({});

function addPeople(): void {
    add.transform(() => ({ users: newPeople.value.map((p) => p.id) })).post(
        `${base}/people`,
        {
            preserveScroll: true,
            onSuccess: () => {
                newPeople.value = [];
                adding.value = false;
            },
        },
    );
}

function toggleMute(): void {
    router.put(
        `${base}/mute`,
        { muted: !props.conversation.muted },
        { preserveScroll: true },
    );
}

function toggleArchive(): void {
    router.put(
        `${base}/archive`,
        { archived: !props.conversation.archived },
        { preserveScroll: true },
    );
}

function toggleBlock(person: Person): void {
    if (person.blocked) {
        router.delete(`/settings/messages/blocks/${person.id}`, {
            preserveScroll: true,
        });
    } else if (
        window.confirm(
            `Block ${person.name}? They won’t be able to start a conversation with you or add you to one. This conversation carries on; you can leave it.`,
        )
    ) {
        router.post(
            '/settings/messages/blocks',
            { user: person.id },
            { preserveScroll: true },
        );
    }
}

function leave(): void {
    if (
        window.confirm(
            'Leave this conversation? It will leave your inbox, and you won’t see new messages unless someone adds you again.',
        )
    ) {
        router.post(`${base}/leave`);
    }
}

const secondary =
    'flex min-h-11 items-center gap-2 rounded border border-line bg-surface px-4 text-sm font-semibold text-ink hover:bg-chip';
</script>

<template>
    <PageHead :title="conversation.subject" noindex />

    <div class="flex flex-col gap-5">
        <nav aria-label="Breadcrumb" class="text-[13px] text-subtle">
            <Link href="/messages">Messages</Link>
        </nav>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex min-w-0 flex-col gap-2">
                <h1
                    class="fa-heading m-0 text-[28px] leading-none break-words sm:text-[44px]"
                >
                    {{ conversation.subject }}
                </h1>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="rounded-xs bg-brand px-2 py-[3px] text-[11px] font-bold tracking-[0.08em] text-white"
                        >PRIVATE</span
                    >
                    <span
                        v-if="conversation.muted"
                        class="rounded-xs bg-chip px-2 py-[3px] text-[11px] font-semibold text-subtle"
                        >Muted</span
                    >
                    <span
                        v-if="conversation.archived"
                        class="rounded-xs bg-chip px-2 py-[3px] text-[11px] font-semibold text-subtle"
                        >Archived</span
                    >
                </div>
            </div>
            <div v-if="conversation.isMember" class="flex flex-wrap gap-2">
                <button
                    type="button"
                    :class="secondary"
                    :aria-pressed="conversation.muted ? 'true' : 'false'"
                    @click="toggleMute"
                >
                    {{ conversation.muted ? 'Unmute' : 'Mute' }}
                </button>
                <button
                    type="button"
                    :class="secondary"
                    :aria-pressed="conversation.archived ? 'true' : 'false'"
                    @click="toggleArchive"
                >
                    {{ conversation.archived ? 'Move to inbox' : 'Archive' }}
                </button>
                <button type="button" :class="secondary" @click="leave">
                    Leave
                </button>
            </div>
        </div>

        <p
            v-if="conversation.asModerator"
            role="status"
            class="m-0 rounded border border-dashed border-amber-ink/60 bg-amber-bg p-4 text-amber-ink"
        >
            You can read this private conversation because a participant
            reported a message in it. It is read-only for moderators.
        </p>

        <section
            aria-labelledby="people-heading"
            class="flex flex-col gap-3 rounded border border-line bg-surface p-4 sm:px-6"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2
                    id="people-heading"
                    class="m-0 font-display text-lg font-bold tracking-[0.04em] uppercase"
                >
                    In this conversation ({{ people.length }})
                </h2>
                <button
                    v-if="reply && people.length < maxPeople && !adding"
                    type="button"
                    class="min-h-11 px-2 text-sm font-semibold text-link"
                    @click="adding = true"
                >
                    Add people
                </button>
            </div>
            <ul class="m-0 flex list-none flex-wrap gap-x-4 gap-y-1 p-0">
                <li
                    v-for="person in people"
                    :key="person.id"
                    class="flex min-h-11 items-center gap-1"
                >
                    <a v-if="person.url" :href="person.url">{{
                        person.name
                    }}</a>
                    <span v-else>{{ person.name }}</span>
                    <span v-if="person.isMe" class="text-subtle">(you)</span>
                    <button
                        v-if="person.canBlock"
                        type="button"
                        class="min-h-11 px-1 text-[13px] font-semibold text-link"
                        :aria-label="
                            person.blocked
                                ? `Unblock ${person.name}`
                                : `Block ${person.name}`
                        "
                        @click="toggleBlock(person)"
                    >
                        {{ person.blocked ? 'Unblock' : 'Block' }}
                    </button>
                </li>
            </ul>
            <form
                v-if="adding"
                class="flex flex-col gap-3 border-t border-line pt-3"
                @submit.prevent="addPeople"
            >
                <NamePicker
                    id="add-people"
                    v-model="newPeople"
                    label="Add people"
                    :search="findRecipients"
                    :max="maxPeople - people.length"
                    hint="They will see the whole conversation, and everyone will see that you added them."
                    :error="(add.errors as Record<string, string>).users"
                />
                <div class="flex gap-2">
                    <button
                        type="submit"
                        :disabled="add.processing || newPeople.length === 0"
                        class="min-h-11 rounded bg-action px-5 font-semibold text-white disabled:opacity-60"
                    >
                        Add
                    </button>
                    <button
                        type="button"
                        class="min-h-11 px-3 font-semibold text-link"
                        @click="adding = false"
                    >
                        Cancel
                    </button>
                </div>
            </form>
        </section>

        <PageLinks
            :pagination="pagination"
            label="Pages of this conversation"
        />

        <template v-for="item in messages" :key="item.id">
            <p
                v-if="item.kind !== 'message'"
                :id="`m${item.id}`"
                class="m-0 text-center text-[13px] text-subtle italic"
            >
                {{ item.text }}
            </p>
            <MessageArticle
                v-else
                :message="item"
                :can-report="canReport"
                @quote="quote"
            />
        </template>

        <PageLinks
            :pagination="pagination"
            label="Pages of this conversation"
        />

        <LiveMessages
            v-if="conversation.isMember"
            :conversation-id="conversation.id"
            :shown-ids="messages.map((m) => m.id)"
        />

        <section
            v-if="reply"
            aria-label="Reply"
            class="flex flex-col gap-3.5 rounded border border-line bg-surface p-4 sm:px-6 sm:py-5"
        >
            <h2
                class="m-0 font-display text-xl font-bold tracking-[0.04em] uppercase"
            >
                Reply
            </h2>
            <form class="flex flex-col gap-3.5" @submit.prevent="send">
                <PostEditor
                    id="message-reply"
                    v-model="form.message"
                    label="Your message"
                    :rows="6"
                    :draft-key="`conversation:${conversation.id}`"
                    :draft-saved-at="reply.draft?.savedAt ?? null"
                    :error="form.errors.message"
                />
                <NamePicker
                    id="reply-about"
                    v-model="about"
                    label="Re: a character (optional)"
                    :search="findCharacters"
                    :max="1"
                    placeholder="A character’s name"
                />
                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="form.processing || !form.message.trim()"
                        class="min-h-11 rounded bg-action px-[22px] text-[15px] font-semibold text-white disabled:opacity-60"
                    >
                        Send
                    </button>
                </div>
            </form>
        </section>
    </div>
</template>
