<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageHead from '@/components/PageHead.vue';
import AscendancyMark from '@/components/theme/AscendancyMark.vue';
import { useDates } from '@/composables/useDates';
import type { User } from '@/types';

/**
 * The home page: the hero, the four section cards that replace the old
 * site's menu, In Game Current Events from the Current Events forum,
 * and the latest forum threads and wiki pages. Everything listed is
 * already filtered by what this visitor may see.
 */
type CurrentEvent = {
    id: number;
    title: string;
    url: string;
    by: string;
    at: string | null;
    excerpt: string | null;
    replies: number;
};

const props = defineProps<{
    intro: string | null;
    cover: { src: string; alt: string; position: string | null } | null;
    sections: {
        slug: string;
        title: string;
        text: string | null;
        url: string;
    }[];
    currentEvents: {
        forum: { name: string; url: string } | null;
        threads: CurrentEvent[];
    };
    latestThreads: {
        id: number;
        title: string;
        url: string;
        by: string;
        forum: string | null;
        at: string | null;
    }[];
    latestWiki: {
        title: string;
        url: string;
        at: string | null;
        isNew: boolean;
    }[];
    inChat: number | null;
    editUrl: string | null;
}>();

const page = usePage<{
    auth: { user: User | null };
    site: { gameYear: number };
    online: { members: number; guests: number; bots: number } | null;
}>();
const signedIn = computed(() => page.props.auth.user !== null);
const gameYear = computed(() => page.props.site.gameYear);
const { formatDate } = useDates();

const heroStyle = computed(() =>
    props.cover
        ? {
              backgroundImage: `url(${props.cover.src})`,
              backgroundPosition: props.cover.position ?? 'center 45%',
          }
        : undefined,
);

const plural = (n: number, word: string): string =>
    `${n} ${word}${n === 1 ? '' : 's'}`;

const panel = 'flex flex-col gap-2.5 rounded border border-line bg-surface p-5';
const panelTitle =
    'm-0 font-display text-lg font-semibold tracking-[0.12em] text-subtle uppercase';
</script>

<template>
    <PageHead
        title=""
        :image="cover?.src ?? null"
        :description="
            intro ||
            'A play-by-post role-play set in near-future Moscow: forums, a wiki and chat for The First Age.'
        "
    />

    <section
        class="relative flex min-h-[340px] items-end overflow-hidden rounded sm:min-h-[420px]"
        :class="
            cover
                ? 'bg-[#0b0c0e] bg-cover'
                : 'border border-b-4 border-line border-b-brand bg-surface'
        "
        :style="heroStyle"
        aria-labelledby="home-title"
    >
        <div
            v-if="cover"
            aria-hidden="true"
            class="absolute inset-0 bg-[linear-gradient(180deg,rgba(10,11,13,0.15)_0%,rgba(10,11,13,0.88)_100%)]"
        />
        <AscendancyMark
            v-else
            state="grey"
            :size="220"
            class="pointer-events-none absolute -top-6 -right-6 hidden size-[220px] opacity-40 sm:block"
        />
        <div
            class="relative flex w-full flex-col gap-4 px-5 py-8 sm:px-10 sm:py-12"
            :class="cover ? 'text-white' : 'text-ink'"
        >
            <p
                class="m-0 font-mono text-[13px] tracking-[0.3em] uppercase"
                :class="cover ? 'text-[#FFAF1A]' : 'text-link'"
            >
                Moscow · {{ gameYear }}
            </p>
            <h1
                id="home-title"
                class="m-0 max-w-[900px] font-wordmark text-[52px] leading-[0.9] font-normal tracking-[0.02em] sm:text-[88px]"
            >
                THE FIRST AGE
            </h1>
            <p
                v-if="intro"
                class="m-0 max-w-[640px] text-[17px] leading-relaxed sm:text-[19px]"
                :class="cover ? 'text-white/90' : ''"
            >
                {{ intro }}
            </p>
            <div class="flex flex-wrap gap-3 pt-2">
                <Link
                    href="/stories"
                    class="flex min-h-12 items-center rounded bg-action px-6 font-semibold text-white no-underline hover:text-white hover:brightness-90"
                    >Read the story</Link
                >
                <Link
                    :href="signedIn ? '/forums' : '/get-started'"
                    class="flex min-h-12 items-center rounded border px-6 font-semibold no-underline"
                    :class="
                        cover
                            ? 'border-white/60 text-white hover:bg-white/10 hover:text-white'
                            : 'border-line bg-ground text-ink hover:bg-chip hover:text-ink'
                    "
                    >{{ signedIn ? 'Go to the forums' : 'How to join' }}</Link
                >
            </div>
            <Link
                v-if="editUrl"
                :href="editUrl"
                class="self-start text-sm font-semibold"
                :class="cover ? 'text-[#FFB089]' : ''"
                >Edit the home page</Link
            >
        </div>
    </section>

    <nav aria-label="Explore The First Age" class="pt-8">
        <ul class="m-0 grid list-none gap-4 p-0 sm:grid-cols-2 lg:grid-cols-4">
            <li v-for="section in sections" :key="section.slug">
                <Link
                    :href="section.url"
                    class="flex h-full flex-col gap-2.5 rounded border border-t-4 border-line border-t-brand bg-surface p-5 text-ink no-underline hover:bg-chip hover:text-ink"
                    :data-test="`card-${section.slug}`"
                >
                    <span
                        class="font-display text-[26px] leading-none font-bold tracking-[0.03em] uppercase"
                        >{{ section.title }}</span
                    >
                    <span
                        v-if="section.text"
                        class="text-[15px] leading-normal text-subtle"
                        >{{ section.text }}</span
                    >
                    <span
                        v-if="section.slug === 'community' && inChat"
                        class="font-mono text-xs text-subtle"
                        >{{ plural(inChat, 'member') }} in chat now</span
                    >
                    <span class="mt-auto text-sm font-semibold text-link"
                        >Explore {{ section.title.toLowerCase() }}
                        <span aria-hidden="true">→</span></span
                    >
                </Link>
            </li>
        </ul>
    </nav>

    <div class="flex flex-wrap items-start gap-8 pt-10">
        <section
            aria-labelledby="current-events"
            class="flex min-w-0 flex-[999_1_560px] flex-col"
        >
            <div
                class="flex flex-wrap items-baseline justify-between gap-2 border-b-2 border-brand pb-2"
            >
                <h2
                    id="current-events"
                    class="m-0 font-display text-[30px] font-bold tracking-[0.03em] uppercase"
                >
                    In Game Current Events
                </h2>
                <Link
                    v-if="currentEvents.forum"
                    :href="currentEvents.forum.url"
                    class="text-sm font-semibold no-underline"
                    >Go to the forum <span aria-hidden="true">→</span></Link
                >
            </div>
            <p
                v-if="currentEvents.threads.length === 0"
                class="m-0 py-4 text-subtle"
            >
                No current events yet.
            </p>
            <article
                v-for="item in currentEvents.threads"
                :key="item.id"
                class="flex flex-col gap-1.5 border-b border-line py-4"
                data-test="current-event"
            >
                <p
                    class="m-0 font-mono text-xs tracking-[0.08em] text-subtle uppercase"
                >
                    <time v-if="item.at" :datetime="item.at">{{
                        formatDate(item.at)
                    }}</time>
                    · {{ item.by }}
                </p>
                <h3 class="m-0">
                    <Link
                        :href="item.url"
                        class="font-display text-2xl font-semibold text-ink uppercase no-underline hover:text-link"
                        >{{ item.title }}</Link
                    >
                </h3>
                <p
                    v-if="item.excerpt"
                    class="m-0 text-[15px] leading-relaxed text-subtle"
                >
                    {{ item.excerpt }}
                </p>
                <Link
                    :href="item.url"
                    class="text-sm font-semibold no-underline"
                    >Read and reply<span class="sr-only"
                        >: {{ item.title }}</span
                    >
                    <span aria-hidden="true">→</span></Link
                >
            </article>
            <Link
                v-if="currentEvents.forum && currentEvents.threads.length"
                :href="currentEvents.forum.url"
                class="self-start pt-4 text-sm font-semibold no-underline"
                >All current events in the forum
                <span aria-hidden="true">→</span></Link
            >
        </section>

        <aside class="flex flex-[1_1_300px] flex-col gap-4">
            <section :class="panel" aria-labelledby="latest-forums">
                <h2 id="latest-forums" :class="panelTitle">
                    Latest in the forums
                </h2>
                <ol class="m-0 flex list-none flex-col p-0">
                    <li
                        v-for="thread in latestThreads"
                        :key="thread.id"
                        class="flex flex-col gap-0.5 border-t border-line py-2"
                    >
                        <Link
                            :href="thread.url"
                            class="text-sm font-semibold no-underline"
                            >{{ thread.title }}</Link
                        >
                        <span class="text-xs text-subtle"
                            >{{ thread.by
                            }}<template v-if="thread.forum">
                                · {{ thread.forum }}</template
                            ><template v-if="thread.at">
                                · {{ formatDate(thread.at) }}</template
                            ></span
                        >
                    </li>
                </ol>
                <Link
                    :href="signedIn ? '/forums/new' : '/forums/today'"
                    class="text-[13px] font-semibold"
                    >{{ signedIn ? 'All new posts' : 'Today’s posts' }}
                    <span aria-hidden="true">→</span></Link
                >
            </section>

            <section :class="panel" aria-labelledby="latest-wiki">
                <h2 id="latest-wiki" :class="panelTitle">
                    Last updated in the wiki
                </h2>
                <ol class="m-0 flex list-none flex-col p-0">
                    <li
                        v-for="wiki in latestWiki"
                        :key="wiki.url"
                        class="flex items-baseline justify-between gap-2 border-t border-line py-2"
                    >
                        <Link
                            :href="wiki.url"
                            class="text-sm font-semibold no-underline"
                            >{{ wiki.title }}</Link
                        >
                        <span class="flex-none text-xs text-subtle"
                            >{{ wiki.isNew ? 'new' : 'edited'
                            }}<template v-if="wiki.at">
                                · {{ formatDate(wiki.at) }}</template
                            ></span
                        >
                    </li>
                </ol>
                <Link href="/wiki" class="text-[13px] font-semibold"
                    >Go to the wiki <span aria-hidden="true">→</span></Link
                >
            </section>

            <section
                v-if="page.props.online"
                :class="panel"
                aria-labelledby="online-now"
            >
                <h2 id="online-now" :class="panelTitle">Online now</h2>
                <p class="m-0 text-sm">
                    {{ plural(page.props.online.members, 'member') }},
                    {{ plural(page.props.online.guests, 'guest') }},
                    {{ plural(page.props.online.bots, 'bot') }}
                </p>
                <Link
                    v-if="signedIn"
                    href="/online"
                    class="text-[13px] font-semibold"
                    >Who’s online <span aria-hidden="true">→</span></Link
                >
            </section>
        </aside>
    </div>
</template>
