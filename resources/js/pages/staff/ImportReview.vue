<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PageHead from '@/components/PageHead.vue';
import type { Match } from '@/components/staff/MatchRow.vue';
import MatchRow from '@/components/staff/MatchRow.vue';

type Fold = {
    id: number;
    ref: string;
    status: 'suggested' | 'confirmed' | 'rejected';
    login: { name: string; url: string } | null;
    groups: { uid: number; name: string; isLead: boolean }[];
};

type StatsData = {
    potential?: number | null;
    gods?: { god: string; pantheon: string | null }[];
    loyalties?: { name: string; detail: string | null }[];
};

const props = defineProps<{
    folds: Fold[] | null;
    statistics: Match[];
    bioThreads: Match[];
    withoutBio: { id: number; name: string; url: string }[];
    characters: { id: number; name: string; former: string | null }[];
    canRerun: boolean;
}>();

const show = ref<'review' | 'decided' | 'all'>('review');
const statsShown = computed(() =>
    props.statistics.filter((m) =>
        show.value === 'all'
            ? true
            : show.value === 'review'
              ? m.status === 'suggested' || m.status === 'unmatched'
              : m.status === 'confirmed' || m.status === 'ignored',
    ),
);
const waiting = computed(
    () =>
        props.statistics.filter(
            (m) => m.status === 'suggested' || m.status === 'unmatched',
        ).length,
);

function statsDetail(m: Match): string {
    const d = (m.data ?? {}) as StatsData;
    const parts = [
        d.potential != null ? `potential ${d.potential}` : null,
        d.gods?.length
            ? d.gods
                  .map((g) => (g.pantheon ? `${g.god} (${g.pantheon})` : g.god))
                  .join(', ')
            : null,
        d.loyalties?.length ? d.loyalties.map((l) => l.name).join(', ') : null,
    ].filter(Boolean);

    return parts.join(' · ');
}

function fold(f: Fold, status: 'confirmed' | 'rejected'): void {
    router.post(
        `/staff/import-review/folds/${f.id}`,
        { status },
        { preserveScroll: true },
    );
}

const rerunning = ref(false);
function rerun(): void {
    rerunning.value = true;
    router.post(
        '/staff/import-review/rerun',
        {},
        {
            preserveScroll: true,
            onFinish: () => (rerunning.value = false),
        },
    );
}

const sectionHeading =
    'm-0 font-display text-2xl font-semibold tracking-[0.12em] text-subtle uppercase';
const filterButton = (active: boolean) => [
    'min-h-10 rounded px-3 text-[13px] font-semibold',
    active ? 'bg-chip text-ink' : 'text-subtle hover:bg-chip/60',
];
</script>

<template>
    <PageHead title="Import review" />

    <datalist id="all-characters">
        <option v-for="c in characters" :key="c.id" :value="c.name">
            {{ c.former ? `also ${c.former}` : '' }}
        </option>
    </datalist>

    <div class="flex flex-col gap-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="fa-kicker">Staff</p>
                <h1
                    class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]"
                >
                    Import review
                </h1>
                <p class="mt-2 max-w-[70ch] text-subtle">
                    Who goes with whom, for staff to check before switch day.
                    Confirm or fix a row in a click; re-running the import keeps
                    your choices.
                </p>
            </div>
            <button
                v-if="canRerun"
                type="button"
                :disabled="rerunning"
                class="min-h-11 rounded bg-action px-4 font-semibold text-white disabled:opacity-60"
                @click="rerun"
            >
                {{ rerunning ? 'Running…' : 'Run the profile import again' }}
            </button>
        </div>

        <section
            v-if="folds !== null"
            aria-labelledby="review-folds"
            class="flex flex-col gap-3"
        >
            <h2 id="review-folds" :class="sectionHeading">
                Logins folded by shared email ({{ folds.length }})
            </h2>
            <p class="m-0 text-sm text-subtle">
                MyBB groups sharing an email became one login. Keep them
                together, or keep them apart; the account import
                (<code>fa:import-accounts</code>) applies it on its next run.
            </p>
            <ul class="m-0 list-none rounded border border-line bg-surface p-0">
                <li
                    v-for="f in folds"
                    :key="f.id"
                    class="flex flex-col gap-2 border-t border-line px-4 py-3 first:border-t-0"
                >
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span
                            :class="[
                                'rounded-xs px-2 py-0.5 text-[11px] font-bold tracking-[0.06em] uppercase',
                                f.status === 'confirmed'
                                    ? 'bg-brand text-white'
                                    : f.status === 'rejected'
                                      ? 'bg-chip text-subtle'
                                      : 'bg-amber-bg text-amber-ink',
                            ]"
                            >{{
                                f.status === 'confirmed'
                                    ? 'Kept together'
                                    : f.status === 'rejected'
                                      ? 'Kept apart'
                                      : 'Suggested'
                            }}</span
                        >
                        <span class="font-semibold">
                            <Link v-if="f.login" :href="f.login.url">{{
                                f.login.name
                            }}</Link>
                            <template v-else>Login</template>
                        </span>
                        <span class="font-mono text-xs text-subtle">{{
                            f.ref
                        }}</span>
                    </div>
                    <p class="m-0 text-[13px] text-subtle">
                        <template v-for="(g, i) in f.groups" :key="g.uid"
                            ><template v-if="i">, </template>{{ g.name
                            }}<template v-if="g.isLead">
                                (lead)</template
                            ></template
                        >
                    </p>
                    <div class="flex flex-wrap gap-1">
                        <button
                            v-if="f.status !== 'confirmed'"
                            type="button"
                            class="min-h-10 rounded px-3 text-[13px] font-semibold text-link"
                            @click="fold(f, 'confirmed')"
                        >
                            Keep together
                        </button>
                        <button
                            v-if="f.status !== 'rejected'"
                            type="button"
                            class="min-h-10 rounded px-3 text-[13px] font-semibold text-link"
                            @click="fold(f, 'rejected')"
                        >
                            Keep apart
                        </button>
                    </div>
                </li>
            </ul>
        </section>

        <section aria-labelledby="review-stats" class="flex flex-col gap-3">
            <h2 id="review-stats" :class="sectionHeading">
                Character Statistics rows ({{ waiting }} to check)
            </h2>
            <div
                class="flex flex-wrap gap-1"
                role="group"
                aria-label="Show rows"
            >
                <button
                    type="button"
                    :aria-pressed="show === 'review' ? 'true' : 'false'"
                    :class="filterButton(show === 'review')"
                    @click="show = 'review'"
                >
                    To check
                </button>
                <button
                    type="button"
                    :aria-pressed="show === 'decided' ? 'true' : 'false'"
                    :class="filterButton(show === 'decided')"
                    @click="show = 'decided'"
                >
                    Decided
                </button>
                <button
                    type="button"
                    :aria-pressed="show === 'all' ? 'true' : 'false'"
                    :class="filterButton(show === 'all')"
                    @click="show = 'all'"
                >
                    All {{ statistics.length }}
                </button>
            </div>
            <p
                v-if="statsShown.length === 0"
                class="m-0 rounded border border-line bg-surface p-5 text-subtle"
            >
                Nothing here.
            </p>
            <ul
                v-else
                class="m-0 list-none rounded border border-line bg-surface p-0"
            >
                <MatchRow
                    v-for="m in statsShown"
                    :key="m.id"
                    :match="m"
                    list-id="all-characters"
                    :characters="characters"
                    :detail="statsDetail(m)"
                    name-toggle
                />
            </ul>
        </section>

        <section aria-labelledby="review-bios" class="flex flex-col gap-3">
            <h2 id="review-bios" :class="sectionHeading">
                Bio threads to check ({{ bioThreads.length }})
            </h2>
            <p class="m-0 text-sm text-subtle">
                Threads in Biographies &amp; Backstory posted by no character,
                or one of several by the same character (often NPC bios). A
                character links its oldest; confirm another to link that one
                instead, or set NPC bios aside.
            </p>
            <ul
                v-if="bioThreads.length"
                class="m-0 list-none rounded border border-line bg-surface p-0"
            >
                <MatchRow
                    v-for="m in bioThreads"
                    :key="m.id"
                    :match="m"
                    list-id="all-characters"
                    :characters="characters"
                    :link="(m.data?.url as string | undefined) ?? null"
                />
            </ul>
        </section>

        <section aria-labelledby="review-nobio" class="flex flex-col gap-3">
            <h2 id="review-nobio" :class="sectionHeading">
                Characters with no bio thread ({{ withoutBio.length }})
            </h2>
            <p
                v-if="withoutBio.length === 0"
                class="m-0 rounded border border-line bg-surface p-5 text-subtle"
            >
                Every character has one.
            </p>
            <p v-else class="m-0 text-[15px] leading-relaxed">
                <template v-for="(c, i) in withoutBio" :key="c.id"
                    ><template v-if="i">, </template
                    ><Link :href="c.url">{{ c.name }}</Link></template
                >
            </p>
        </section>
    </div>
</template>
