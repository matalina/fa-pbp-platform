<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import CharacterCard from '@/components/characters/CharacterCard.vue';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';
import type { CharacterSummary } from '@/types/characters';

const props = defineProps<{
    member: {
        id: number;
        name: string;
        avatar: string | null;
        initials: string;
        signatureHtml: string | null;
        joinedAt: string | null;
        lastActiveAt: string | null;
        postCount: number;
        allPostCount: number | null;
        groups: { name: string; slug: string }[];
        isAdmin: boolean;
        isSelf: boolean;
    };
    characters: CharacterSummary[] | null;
    staffTools: { bypass: boolean } | null;
    activity: {
        id: number;
        url: string;
        subject: string;
        forum: string | null;
        at: string | null;
    }[];
}>();

const { formatDate, relative } = useDates();

function toggleBypass(): void {
    router.put(
        `/staff/members/${props.member.id}/bypass`,
        { bypass: !props.staffTools?.bypass },
        { preserveScroll: true },
    );
}

const panelHeading =
    'm-0 font-display text-lg font-semibold tracking-[0.12em] text-subtle uppercase';
</script>

<template>
    <PageHead
        :title="member.name"
        :description="`${member.name}, a member of The First Age.`"
    />

    <div class="flex flex-col gap-7">
        <section
            class="flex flex-wrap items-end gap-6 border-b border-line pb-6"
        >
            <img
                v-if="member.avatar"
                :src="member.avatar"
                :alt="`${member.name}’s avatar`"
                width="160"
                height="240"
                class="aspect-[2/3] w-28 flex-none rounded bg-chip object-contain sm:w-40"
            />
            <div
                v-else
                aria-hidden="true"
                class="flex aspect-[2/3] w-28 flex-none items-center justify-center rounded bg-chip font-display text-5xl font-bold text-ink sm:w-40"
            >
                {{ member.initials }}
            </div>
            <div class="flex min-w-0 flex-[999_1_320px] flex-col gap-2.5">
                <span class="fa-kicker">Member</span>
                <h1
                    class="fa-heading m-0 text-[40px] leading-[0.95] break-words sm:text-[56px]"
                >
                    {{ member.name }}
                </h1>
                <ul
                    v-if="member.groups.length"
                    class="m-0 flex list-none flex-wrap gap-2 p-0"
                    aria-label="Groups"
                >
                    <li
                        v-for="group in member.groups"
                        :key="group.slug"
                        class="rounded-xs bg-chip px-2.5 py-1 text-xs font-semibold"
                    >
                        {{ group.name }}
                    </li>
                </ul>
                <Link
                    v-if="member.isSelf"
                    href="/settings/profile"
                    class="self-start text-sm font-semibold"
                    >Edit your avatar and signature</Link
                >
                <div
                    v-if="staffTools"
                    class="flex flex-wrap items-center gap-3 rounded border border-line bg-surface p-3 text-sm"
                >
                    <span class="text-subtle">Staff:</span>
                    <span>{{
                        staffTools.bypass
                            ? 'New characters are approved straight away.'
                            : 'New characters go through the queue.'
                    }}</span>
                    <button
                        type="button"
                        class="min-h-10 rounded border border-line px-3 font-semibold"
                        @click="toggleBypass"
                    >
                        {{
                            staffTools.bypass
                                ? 'Send them through the queue'
                                : 'Let them skip the queue'
                        }}
                    </button>
                </div>
            </div>
        </section>

        <div class="flex flex-wrap items-start gap-7">
            <aside class="flex min-w-0 flex-[1_1_280px] flex-col gap-5">
                <dl
                    class="m-0 grid grid-cols-2 gap-x-4 gap-y-3.5 rounded border border-line bg-surface p-5"
                >
                    <div>
                        <dt class="text-xs text-subtle">Joined</dt>
                        <dd class="m-0 mt-0.5 font-semibold">
                            {{ formatDate(member.joinedAt) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-subtle">Last active</dt>
                        <dd class="m-0 mt-0.5 font-semibold">
                            {{
                                member.lastActiveAt
                                    ? relative(member.lastActiveAt)
                                    : '—'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-subtle">
                            Posts as the account
                        </dt>
                        <dd class="m-0 mt-0.5 font-mono font-semibold">
                            {{ member.postCount.toLocaleString() }}
                        </dd>
                    </div>
                    <div v-if="member.allPostCount !== null">
                        <dt class="text-xs text-subtle">
                            All posts, characters included
                        </dt>
                        <dd class="m-0 mt-0.5 font-mono font-semibold">
                            {{ member.allPostCount.toLocaleString() }}
                        </dd>
                    </div>
                </dl>
                <!-- eslint-disable-next-line vue/no-v-html -- rendered and cleaned on the server -->
                <div
                    v-if="member.signatureHtml"
                    class="fa-post fa-signature rounded border border-line bg-surface p-5 text-[13px] text-subtle"
                    v-html="member.signatureHtml"
                />
            </aside>

            <div class="flex min-w-0 flex-[999_1_520px] flex-col gap-6">
                <section v-if="characters !== null" class="flex flex-col gap-3">
                    <h2 :class="panelHeading">
                        Characters ({{ characters.length }})
                    </h2>
                    <p
                        v-if="characters.length === 0"
                        class="m-0 rounded border border-line bg-surface p-5 text-subtle"
                    >
                        No characters yet.
                    </p>
                    <ul
                        v-else
                        class="m-0 grid list-none gap-3 p-0 sm:grid-cols-2"
                    >
                        <CharacterCard
                            v-for="c in characters"
                            :key="c.id"
                            :character="{ ...c, owner: null }"
                        />
                    </ul>
                </section>

                <section class="flex flex-col gap-3">
                    <h2 :class="panelHeading">Recent posts as the account</h2>
                    <p
                        v-if="activity.length === 0"
                        class="m-0 rounded border border-line bg-surface p-5 text-subtle"
                    >
                        Nothing yet.
                    </p>
                    <ol
                        v-else
                        class="m-0 list-none rounded border border-line bg-surface p-0"
                    >
                        <li
                            v-for="post in activity"
                            :key="post.id"
                            class="flex flex-wrap items-baseline gap-x-4 gap-y-1 border-t border-line px-4 py-3 first:border-t-0"
                        >
                            <Link
                                :href="post.url"
                                class="flex-[999_1_240px] font-semibold no-underline"
                                >{{ post.subject }}</Link
                            >
                            <span class="text-[13px] text-subtle"
                                ><template v-if="post.forum"
                                    >{{ post.forum }} · </template
                                >{{ relative(post.at) }}</span
                            >
                        </li>
                    </ol>
                </section>
            </div>
        </div>
    </div>
</template>
