<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CharacterHistory from '@/components/characters/CharacterHistory.vue';
import Comments from '@/components/Comments.vue';
import type { CommentList } from '@/components/Comments.vue';
import PageHead from '@/components/PageHead.vue';
import ThreadSummary from '@/components/story/ThreadSummary.vue';
import { useDates } from '@/composables/useDates';
import type {
    CharacterProfile,
    HistoryEvent,
    MentionThread,
    StoryThread,
} from '@/types/characters';
import { STATUS_LABELS } from '@/types/characters';

const props = defineProps<{
    character: CharacterProfile;
    bio: { html: string; updatedAt: string | null; historyUrl: string } | null;
    pastLives: {
        id: number;
        title: string;
        url: string;
        avatar: string | null;
        age: string | null;
    }[];
    legacyWiki: string | null;
    comments: CommentList;
    tab: 'profile' | 'story';
    story: (StoryThread & { curation: 'added' | 'hidden' | null })[];
    mentions: MentionThread[];
    can: {
        edit: boolean;
        submit: boolean;
        retire: boolean;
        curate: boolean;
        editBio: boolean;
    };
    history: HistoryEvent[] | null;
    decision: { note: string | null } | null;
}>();

const { formatDate } = useDates();

const tab = ref<'profile' | 'story'>(props.tab);
const newestFirst = ref(false);
const threads = computed(() =>
    newestFirst.value ? [...props.story].reverse() : props.story,
);
const storyCount = computed(
    () => props.story.filter((t) => t.curation !== 'hidden').length,
);

// Adjusting the Story list (owner and staff).
const addForm = useForm({ thread: '' });

function addThread(): void {
    addForm.post(`/characters/${props.character.id}/story`, {
        preserveScroll: true,
        onSuccess: () => addForm.reset(),
    });
}

function hideThread(id: number): void {
    router.post(
        `/characters/${props.character.id}/story/${id}/hide`,
        {},
        { preserveScroll: true },
    );
}

function undoThread(id: number): void {
    router.delete(`/characters/${props.character.id}/story/${id}`, {
        preserveScroll: true,
    });
}

function show(next: 'profile' | 'story'): void {
    tab.value = next;

    if (typeof window !== 'undefined') {
        const url = new URL(window.location.href);
        url.searchParams.delete('tab');

        if (next === 'story') {
            url.searchParams.set('tab', 'story');
        }

        window.history.replaceState(window.history.state, '', url);
    }
}

function onTabKey(event: KeyboardEvent): void {
    if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
        const next = tab.value === 'profile' ? 'story' : 'profile';
        show(next);
        document.getElementById(`tab-${next}`)?.focus();
    }
}

function retire(): void {
    router.post(
        `/characters/${props.character.id}/retire`,
        {},
        { preserveScroll: true },
    );
}

const description = computed(
    () =>
        [props.character.occupation, props.character.origin]
            .filter(Boolean)
            .join(' · ') ||
        `${props.character.name}, a character in The First Age.`,
);

// The strength bars run to 50, the top of the scale in play.
const bar = (value: number | null) =>
    `${Math.min(100, Math.round(((value ?? 0) / 50) * 100))}%`;

const chip = 'rounded-xs bg-chip px-2.5 py-1 text-xs font-semibold';
const panel = 'flex flex-col gap-3 rounded border border-line bg-surface p-5';
const panelHeading =
    'm-0 font-display text-lg font-semibold tracking-[0.12em] text-subtle uppercase';
const tabClass = (active: boolean) => [
    'min-h-11 rounded border-0 px-[18px] text-[15px] font-semibold text-ink',
    active ? 'bg-chip' : 'bg-transparent hover:bg-chip/60',
];
</script>

<template>
    <PageHead :title="character.name" :description="description" />

    <div class="flex flex-col gap-7">
        <div
            v-if="
                character.status !== 'approved' &&
                character.status !== 'retired'
            "
            role="status"
            class="rounded border border-line bg-amber-bg p-4 text-amber-ink"
        >
            <p v-if="character.status === 'draft'" class="m-0">
                This is a draft: only you and staff can see it. Submit it for
                approval from the edit page when it’s ready.
            </p>
            <p v-else-if="character.status === 'pending'" class="m-0">
                Waiting for staff approval. Only you and staff can see it until
                then.
            </p>
            <template v-else>
                <p class="m-0 font-semibold">
                    Staff sent this character back. Make the changes and submit
                    it again.
                </p>
                <p v-if="decision?.note" class="mt-2 mb-0 whitespace-pre-line">
                    {{ decision.note }}
                </p>
            </template>
        </div>
        <section
            class="flex flex-wrap items-end gap-6 border-b border-line pb-6 sm:gap-7"
        >
            <img
                v-if="character.avatar"
                :src="character.avatar"
                :alt="`${character.name}’s avatar`"
                width="160"
                height="240"
                class="aspect-[2/3] w-28 flex-none rounded bg-chip object-contain sm:w-40"
            />
            <div
                v-else
                aria-hidden="true"
                class="flex aspect-[2/3] w-28 flex-none items-center justify-center rounded bg-brand font-display text-5xl font-bold text-white sm:w-40 sm:text-6xl"
            >
                {{ character.initials }}
            </div>

            <div class="flex min-w-0 flex-[999_1_320px] flex-col gap-2.5">
                <span class="fa-kicker">Character · 1st Age</span>
                <h1
                    class="fa-heading m-0 text-[40px] leading-[0.95] break-words sm:text-[56px]"
                >
                    {{ character.name }}
                </h1>
                <div class="flex flex-wrap gap-2">
                    <span :class="chip">{{
                        STATUS_LABELS[character.status]
                    }}</span>
                    <span :class="chip">{{
                        character.isDeceased ? 'Deceased' : 'Alive'
                    }}</span>
                    <span v-if="character.isShared" :class="chip"
                        >Shared character</span
                    >
                    <span
                        v-for="loyalty in character.loyalties"
                        :key="loyalty"
                        class="rounded-xs border border-brand px-2.5 py-1 text-xs font-bold text-link"
                        >{{ loyalty }}</span
                    >
                </div>
                <span v-if="character.owner" class="text-[13px] text-subtle">
                    Played by
                    <Link
                        v-if="character.owner.url"
                        :href="character.owner.url"
                        >{{ character.owner.name }}</Link
                    >
                    <template v-else>{{ character.owner.name }}</template>
                </span>
                <div
                    v-if="can.edit || can.submit || can.retire"
                    class="flex flex-wrap gap-2 pt-1"
                >
                    <Link
                        v-if="can.edit"
                        :href="`/characters/${character.id}/edit`"
                        class="flex min-h-11 items-center rounded bg-action px-4 text-sm font-semibold text-white no-underline hover:text-white"
                        >{{
                            can.submit ? 'Edit and submit' : 'Edit profile'
                        }}</Link
                    >
                    <button
                        v-if="can.retire"
                        type="button"
                        class="min-h-11 rounded border border-line bg-surface px-4 text-sm font-semibold text-ink"
                        @click="retire"
                    >
                        {{
                            character.status === 'retired'
                                ? 'Bring back into play'
                                : 'Retire'
                        }}
                    </button>
                </div>
            </div>

            <div
                role="tablist"
                aria-label="Profile sections"
                class="flex gap-1"
                @keydown="onTabKey"
            >
                <button
                    id="tab-profile"
                    type="button"
                    role="tab"
                    aria-controls="panel-profile"
                    :aria-selected="tab === 'profile' ? 'true' : 'false'"
                    :tabindex="tab === 'profile' ? 0 : -1"
                    :class="tabClass(tab === 'profile')"
                    @click="show('profile')"
                >
                    Profile
                </button>
                <button
                    id="tab-story"
                    type="button"
                    role="tab"
                    aria-controls="panel-story"
                    :aria-selected="tab === 'story' ? 'true' : 'false'"
                    :tabindex="tab === 'story' ? 0 : -1"
                    :class="tabClass(tab === 'story')"
                    @click="show('story')"
                >
                    Story ({{ storyCount }})
                </button>
            </div>
        </section>

        <div
            v-show="tab === 'profile'"
            id="panel-profile"
            role="tabpanel"
            aria-labelledby="tab-profile"
            class="flex flex-wrap items-start gap-7"
        >
            <aside class="flex min-w-0 flex-[1_1_300px] flex-col gap-5">
                <dl
                    class="m-0 grid grid-cols-2 gap-x-4 gap-y-3.5 rounded border border-line bg-surface p-5"
                >
                    <div>
                        <dt class="text-xs text-subtle">Age</dt>
                        <dd class="m-0 mt-0.5 font-semibold">
                            {{ character.age ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-subtle">Origin</dt>
                        <dd class="m-0 mt-0.5 font-semibold">
                            {{ character.origin ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-subtle">Occupation</dt>
                        <dd class="m-0 mt-0.5 font-semibold">
                            {{ character.occupation ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-subtle">Reborn</dt>
                        <dd class="m-0 mt-0.5 font-semibold">
                            {{
                                character.isReborn
                                    ? character.gods
                                          .map((g) => g.label)
                                          .join(', ') || 'Yes'
                                    : 'No'
                            }}
                        </dd>
                    </div>
                    <div v-if="character.otherLives.length" class="col-span-2">
                        <dt class="text-xs text-subtle">Other lives</dt>
                        <dd class="m-0 mt-0.5 font-semibold">
                            {{ character.otherLives.join(', ') }}
                        </dd>
                    </div>
                </dl>

                <div v-if="character.talents.length" :class="panel">
                    <h2 :class="panelHeading">Talents and abilities</h2>
                    <ul class="m-0 flex list-none flex-wrap gap-1.5 p-0">
                        <li
                            v-for="talent in character.talents"
                            :key="talent"
                            class="rounded-xs bg-chip px-2.5 py-1 text-[13px] font-semibold"
                        >
                            {{ talent }}
                        </li>
                    </ul>
                </div>

                <div v-if="character.isChanneler" :class="panel">
                    <h2 :class="panelHeading">Channeler</h2>
                    <div
                        v-for="s in [
                            {
                                label: 'Potential strength',
                                value: character.potentialStrength,
                            },
                            {
                                label: 'Current strength',
                                value: character.currentStrength,
                            },
                        ]"
                        :key="s.label"
                        class="flex flex-col gap-1.5"
                    >
                        <div class="flex justify-between text-[13px]">
                            <span>{{ s.label }}</span
                            ><span class="font-mono">{{ s.value ?? '—' }}</span>
                        </div>
                        <div class="h-2 rounded-xs bg-chip" role="presentation">
                            <div
                                class="h-2 rounded-xs bg-brand"
                                :style="{ width: bar(s.value) }"
                            />
                        </div>
                    </div>
                    <p class="m-0 text-[13px] text-subtle">
                        Experience level:
                        {{ character.channelerLevel ?? 'not set' }}
                    </p>
                </div>

                <div v-if="pastLives.length" :class="panel">
                    <h2 :class="panelHeading">Past lives</h2>
                    <ul class="m-0 flex list-none flex-col gap-2.5 p-0">
                        <li
                            v-for="life in pastLives"
                            :key="life.id"
                            class="flex items-center gap-3"
                        >
                            <img
                                v-if="life.avatar"
                                :src="life.avatar"
                                alt=""
                                class="aspect-[2/3] w-10 flex-none rounded bg-chip object-cover"
                            />
                            <span
                                v-else
                                aria-hidden="true"
                                class="flex aspect-[2/3] w-10 flex-none items-center justify-center rounded bg-chip font-display text-sm font-bold text-subtle"
                                >{{ life.title.slice(0, 1) }}</span
                            >
                            <span class="flex min-w-0 flex-col">
                                <Link :href="life.url" class="font-semibold">{{
                                    life.title
                                }}</Link>
                                <span
                                    v-if="life.age"
                                    class="text-[12px] text-subtle"
                                    >{{ life.age }}</span
                                >
                            </span>
                        </li>
                    </ul>
                </div>
            </aside>

            <article
                class="flex min-w-0 flex-[999_1_520px] flex-col gap-5 rounded border border-line bg-surface p-5 sm:px-7 sm:py-6"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="fa-heading m-0 text-[28px]">Biography</h2>
                    <div class="flex flex-wrap gap-3 text-[13px]">
                        <Link
                            v-if="can.editBio"
                            :href="`/characters/${character.id}/bio/edit`"
                            class="font-semibold no-underline"
                            >{{ bio ? 'Edit bio' : 'Write a bio' }}</Link
                        >
                        <Link
                            v-if="bio"
                            :href="bio.historyUrl"
                            class="font-semibold no-underline"
                            >History</Link
                        >
                    </div>
                </div>
                <!-- eslint-disable-next-line vue/no-v-html -- cleaned and rendered on the server -->
                <div v-if="bio" class="fa-wiki" v-html="bio.html" />
                <p v-else class="m-0 text-[17px] leading-[1.7] text-subtle">
                    {{ character.firstName }} has no bio page yet.
                </p>
                <p
                    v-if="character.bioThread || legacyWiki"
                    class="m-0 text-[13px] text-subtle"
                >
                    From the old site:
                    <template v-if="character.bioThread">
                        bio thread
                        <Link :href="character.bioThread.url">{{
                            character.bioThread.subject
                        }}</Link></template
                    ><template v-if="character.bioThread && legacyWiki">
                        ·
                    </template>
                    <template v-if="legacyWiki"
                        >wiki page {{ legacyWiki }} (now leads here)</template
                    >
                </p>
                <div
                    v-if="character.physical || character.psychological"
                    class="grid gap-5 md:grid-cols-2"
                >
                    <section
                        v-for="part in [
                            {
                                title: 'Psychological',
                                text: character.psychological,
                            },
                            { title: 'Physical', text: character.physical },
                        ].filter((p) => p.text)"
                        :key="part.title"
                        class="rounded border border-line bg-ground/50 p-4"
                    >
                        <h3
                            class="m-0 mb-2 font-display text-xl font-semibold uppercase"
                        >
                            {{ part.title }}
                        </h3>
                        <p
                            class="m-0 text-[15px] leading-relaxed whitespace-pre-line"
                        >
                            {{ part.text }}
                        </p>
                    </section>
                </div>
                <section v-if="character.powers" class="flex flex-col gap-2">
                    <h3
                        class="m-0 font-display text-xl font-semibold uppercase"
                    >
                        Powers and supernatural abilities
                    </h3>
                    <p
                        class="m-0 text-[15px] leading-relaxed whitespace-pre-line"
                    >
                        {{ character.powers }}
                    </p>
                </section>
                <section
                    v-if="character.canSeeSecrets && character.secrets"
                    aria-labelledby="secrets-heading"
                    class="flex flex-col gap-2 rounded border border-dashed border-line p-4"
                >
                    <h3
                        id="secrets-heading"
                        class="m-0 font-display text-xl font-semibold uppercase"
                    >
                        Secrets
                        <span
                            class="ml-1 align-middle font-sans text-xs font-semibold tracking-normal text-subtle normal-case"
                            >only you can see this</span
                        >
                    </h3>
                    <p
                        class="m-0 text-[15px] leading-relaxed whitespace-pre-line"
                    >
                        {{ character.secrets }}
                    </p>
                </section>
                <!-- eslint-disable-next-line vue/no-v-html -- rendered and cleaned on the server -->
                <div
                    v-if="character.signatureHtml"
                    class="fa-post fa-signature border-t border-line pt-3 text-[13px] text-subtle"
                    v-html="character.signatureHtml"
                />
            </article>
        </div>

        <section
            v-show="tab === 'story'"
            id="panel-story"
            role="tabpanel"
            aria-labelledby="tab-story"
            class="flex flex-col gap-3"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="fa-heading m-0 text-[28px]">Story</h2>
                <div class="flex gap-1" role="group" aria-label="Order">
                    <button
                        type="button"
                        :aria-pressed="!newestFirst ? 'true' : 'false'"
                        :class="tabClass(!newestFirst)"
                        class="!min-h-10 !text-[13px]"
                        @click="newestFirst = false"
                    >
                        Oldest first
                    </button>
                    <button
                        type="button"
                        :aria-pressed="newestFirst ? 'true' : 'false'"
                        :class="tabClass(newestFirst)"
                        class="!min-h-10 !text-[13px]"
                        @click="newestFirst = true"
                    >
                        Newest first
                    </button>
                </div>
            </div>
            <p
                v-if="story.length === 0"
                class="m-0 rounded border border-line bg-surface p-5 text-subtle"
            >
                {{ character.firstName }} hasn’t posted in any thread you can
                see yet.
            </p>
            <ol
                v-else
                class="m-0 list-none rounded border border-line bg-surface p-0"
            >
                <li
                    v-for="(thread, i) in threads"
                    :key="thread.id"
                    :class="[
                        'flex flex-wrap items-center gap-x-5 gap-y-1 border-t border-line px-4 py-3.5 first:border-t-0 sm:px-5',
                        thread.curation === 'hidden' ? 'opacity-60' : '',
                    ]"
                >
                    <span class="w-8 font-mono text-[13px] text-subtle">{{
                        String(newestFirst ? story.length - i : i + 1).padStart(
                            2,
                            '0',
                        )
                    }}</span>
                    <Link
                        :href="thread.url"
                        class="flex-[999_1_260px] font-semibold no-underline"
                        >{{ thread.subject }}</Link
                    >
                    <span class="flex-[1_1_180px] text-[13px] text-subtle">
                        <template v-if="thread.forum"
                            >{{ thread.forum.name }} · </template
                        >{{ formatDate(thread.firstAt) }}
                        <template
                            v-if="
                                thread.lastAt &&
                                formatDate(thread.lastAt) !==
                                    formatDate(thread.firstAt)
                            "
                            >– {{ formatDate(thread.lastAt) }}</template
                        >
                    </span>
                    <span
                        v-if="thread.curation"
                        class="rounded-xs bg-chip px-2 py-0.5 text-[11px] font-bold tracking-[0.06em] uppercase"
                        >{{
                            thread.curation === 'added'
                                ? 'Added'
                                : 'Hidden from the Story'
                        }}</span
                    >
                    <ThreadSummary
                        v-if="thread.summary?.length"
                        class="order-last sm:pl-13"
                        :events="thread.summary"
                        :subject="thread.subject"
                    />
                    <span v-if="can.curate" class="flex gap-1">
                        <button
                            v-if="thread.curation === null"
                            type="button"
                            class="min-h-9 rounded px-2 text-[13px] font-semibold text-link"
                            :aria-label="`Hide ${thread.subject} from the Story`"
                            @click="hideThread(thread.id)"
                        >
                            Hide
                        </button>
                        <button
                            v-else
                            type="button"
                            class="min-h-9 rounded px-2 text-[13px] font-semibold text-link"
                            @click="undoThread(thread.id)"
                        >
                            {{
                                thread.curation === 'added'
                                    ? 'Take off'
                                    : 'Show again'
                            }}
                        </button>
                    </span>
                </li>
            </ol>
            <span v-if="story.length" class="text-[13px] text-subtle"
                >Each thread links to {{ character.firstName }}’s first post in
                it.</span
            >
            <template v-if="mentions?.length">
                <h3 class="fa-heading m-0 mt-3 text-[22px]">
                    Also in the story
                </h3>
                <p class="m-0 text-[13px] text-subtle">
                    Threads the summaries say {{ character.firstName }} was in
                    or was talked about in, without posting as themselves.
                </p>
                <ol
                    class="m-0 list-none rounded border border-line bg-surface p-0"
                >
                    <li
                        v-for="thread in mentions"
                        :key="thread.id"
                        class="flex flex-wrap items-center gap-x-5 gap-y-1 border-t border-line px-4 py-3.5 first:border-t-0 sm:px-5"
                    >
                        <Link
                            :href="thread.url"
                            class="flex-[999_1_260px] font-semibold no-underline"
                            >{{ thread.subject }}</Link
                        >
                        <span class="flex-[1_1_180px] text-[13px] text-subtle">
                            <template v-if="thread.forum"
                                >{{ thread.forum.name }} · </template
                            >{{ formatDate(thread.firstAt) }}
                        </span>
                        <span
                            class="rounded-xs bg-chip px-2 py-0.5 text-[11px] font-bold tracking-[0.06em] uppercase"
                            >{{
                                thread.role === 'present'
                                    ? 'Appears'
                                    : 'Mentioned'
                            }}</span
                        >
                        <ThreadSummary
                            v-if="thread.summary?.length"
                            class="order-last"
                            :events="thread.summary"
                            :subject="thread.subject"
                        />
                    </li>
                </ol>
            </template>
            <form
                v-if="can.curate"
                class="flex flex-col gap-2 rounded border border-line bg-surface p-4"
                @submit.prevent="addThread"
            >
                <label for="add-thread" class="text-[13px] font-semibold"
                    >Add a thread {{ character.firstName }} took part in without
                    posting as themselves</label
                >
                <div class="flex flex-wrap gap-2">
                    <input
                        id="add-thread"
                        v-model="addForm.thread"
                        placeholder="Thread address or number"
                        class="min-h-11 min-w-0 flex-[1_1_260px] rounded border border-line bg-ground px-3 text-[15px] text-ink"
                    />
                    <button
                        type="submit"
                        :disabled="addForm.processing"
                        class="min-h-11 rounded bg-action px-4 text-sm font-semibold text-white"
                    >
                        Add
                    </button>
                </div>
                <p
                    v-if="addForm.errors.thread"
                    class="m-0 text-sm text-destructive"
                >
                    {{ addForm.errors.thread }}
                </p>
                <p class="m-0 text-[13px] text-subtle">
                    Adding or hiding changes only this list and its story order:
                    the posts and threads stay as they are.
                </p>
            </form>
        </section>

        <Comments :comments="comments" />

        <CharacterHistory v-if="history" :events="history" />
    </div>
</template>
