<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import ProfileFacts from '@/components/characters/ProfileFacts.vue';
import PageHead from '@/components/PageHead.vue';
import { Button } from '@/components/ui/button';
import { useDates } from '@/composables/useDates';
import type { CharacterProfile } from '@/types/characters';

type PendingAccount = {
    id: number;
    name: string;
    email: string;
    age: number | null;
    joined: string;
    rulesVersion: string | null;
    termsVersion: string | null;
};

type PendingCharacter = {
    profile: CharacterProfile;
    owner: { name: string; url: string } | null;
    submittedAt: string | null;
    submitNote: string | null;
    earlier: {
        action: string;
        note: string | null;
        by: string | null;
        at: string | null;
    }[];
};

type ClaimItem = {
    id: number;
    member: { name: string; url: string | null };
    characterName: string;
    note: string | null;
    at: string | null;
    found: {
        id: number;
        name: string;
        url: string;
        owner: string | null;
        wholeLogin: boolean;
    } | null;
};

defineProps<{
    accounts: PendingAccount[] | null;
    characters: PendingCharacter[] | null;
    claims: ClaimItem[] | null;
}>();

const claimIds = reactive<Record<number, string>>({});
const claimNotes = reactive<Record<number, string>>({});

function moveClaim(item: ClaimItem): void {
    router.post(
        `/staff/approvals/claims/${item.id}/move`,
        { character_id: Number(claimIds[item.id] ?? item.found?.id ?? 0) },
        { preserveScroll: true },
    );
}

function declineClaim(item: ClaimItem): void {
    router.post(
        `/staff/approvals/claims/${item.id}/decline`,
        { note: claimNotes[item.id] ?? '' },
        { preserveScroll: true },
    );
}

const notes = reactive<Record<number, string>>({});
const characterNotes = reactive<Record<number, string>>({});
const characterErrors = reactive<Record<number, string>>({});
const busy = ref<number | null>(null);

function approve(account: PendingAccount): void {
    router.post(
        `/staff/approvals/${account.id}/approve`,
        {},
        { preserveScroll: true },
    );
}

function reject(account: PendingAccount): void {
    router.post(
        `/staff/approvals/${account.id}/reject`,
        { note: notes[account.id] ?? '' },
        { preserveScroll: true },
    );
}

function decide(item: PendingCharacter, decision: 'approve' | 'reject'): void {
    const id = item.profile.id;
    busy.value = id;
    delete characterErrors[id];

    router.post(
        `/staff/approvals/characters/${id}/${decision}`,
        { note: characterNotes[id] ?? '' },
        {
            preserveScroll: true,
            onError: (errors) => {
                characterErrors[id] = errors.note ?? errors.status ?? '';
            },
            onFinish: () => (busy.value = null),
        },
    );
}

const { format: joined } = useDates();

const sectionHeading =
    'm-0 font-display text-2xl font-semibold tracking-[0.12em] text-subtle uppercase';
</script>

<template>
    <PageHead title="Approval queue" />

    <div class="flex flex-col gap-8">
        <div>
            <p class="fa-kicker">Staff</p>
            <h1
                class="font-display text-[44px] leading-none font-bold tracking-[0.03em] uppercase"
            >
                Approval queue
            </h1>
            <p class="mt-2 max-w-[70ch] text-subtle">
                New accounts and characters waiting for staff, oldest first.
                Notes on characters are shown to the player.
            </p>
        </div>

        <section
            v-if="characters !== null"
            aria-labelledby="queue-characters"
            class="flex flex-col gap-4"
        >
            <h2 id="queue-characters" :class="sectionHeading">
                Characters ({{ characters.length }})
            </h2>
            <p
                v-if="characters.length === 0"
                class="m-0 rounded border border-line bg-surface p-5"
            >
                No characters are waiting.
            </p>
            <ul v-else class="m-0 flex list-none flex-col gap-4 p-0">
                <li
                    v-for="item in characters"
                    :key="item.profile.id"
                    class="flex flex-col gap-4 rounded border border-line bg-surface p-5"
                >
                    <div class="flex flex-wrap items-start gap-4">
                        <img
                            v-if="item.profile.avatar"
                            :src="item.profile.avatar"
                            alt=""
                            class="aspect-[2/3] w-16 flex-none rounded bg-chip object-contain"
                        />
                        <div class="flex min-w-0 flex-1 flex-col gap-1">
                            <h3
                                class="m-0 font-display text-2xl font-semibold tracking-[0.02em] uppercase"
                            >
                                <Link
                                    :href="item.profile.url"
                                    class="text-ink no-underline hover:text-link"
                                    >{{ item.profile.name }}</Link
                                >
                            </h3>
                            <span class="text-[13px] text-subtle">
                                <template v-if="item.owner"
                                    >by
                                    <Link :href="item.owner.url">{{
                                        item.owner.name
                                    }}</Link>
                                    ·
                                </template>
                                submitted {{ joined(item.submittedAt) }}
                            </span>
                        </div>
                    </div>

                    <p
                        v-if="item.submitNote"
                        class="m-0 rounded bg-chip px-3 py-2 text-[15px] whitespace-pre-line"
                    >
                        <span class="font-semibold">Player’s note:</span>
                        {{ item.submitNote }}
                    </p>

                    <ul
                        v-if="item.earlier.length"
                        class="m-0 flex list-none flex-col gap-1 p-0 text-[13px] text-subtle"
                    >
                        <li v-for="(e, i) in item.earlier" :key="i">
                            Earlier:
                            {{
                                e.action === 'rejected'
                                    ? 'sent back'
                                    : 'approved'
                            }}
                            by {{ e.by ?? 'staff' }}, {{ joined(e.at)
                            }}<template v-if="e.note"
                                >: “{{ e.note }}”</template
                            >
                        </li>
                    </ul>

                    <details class="rounded border border-line">
                        <summary
                            class="min-h-11 cursor-pointer px-4 py-3 text-sm font-semibold"
                        >
                            Read the profile
                        </summary>
                        <div class="border-t border-line p-4">
                            <ProfileFacts :profile="item.profile" />
                            <p
                                v-if="item.profile.bioThread"
                                class="mt-3 mb-0 text-sm"
                            >
                                Bio thread:
                                <Link :href="item.profile.bioThread.url">{{
                                    item.profile.bioThread.subject
                                }}</Link>
                            </p>
                        </div>
                    </details>

                    <div class="grid gap-2">
                        <label
                            :for="`cnote-${item.profile.id}`"
                            class="text-sm font-semibold text-subtle"
                            >Note to the player (required to send it
                            back)</label
                        >
                        <textarea
                            :id="`cnote-${item.profile.id}`"
                            v-model="characterNotes[item.profile.id]"
                            rows="3"
                            maxlength="5000"
                            :aria-describedby="
                                characterErrors[item.profile.id]
                                    ? `cnote-${item.profile.id}-error`
                                    : undefined
                            "
                            class="rounded border border-line bg-ground p-3 text-ink"
                        />
                        <p
                            v-if="characterErrors[item.profile.id]"
                            :id="`cnote-${item.profile.id}-error`"
                            role="alert"
                            class="m-0 text-sm text-destructive"
                        >
                            {{ characterErrors[item.profile.id] }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <Button
                            class="min-h-11"
                            :disabled="busy === item.profile.id"
                            @click="decide(item, 'approve')"
                            >Approve {{ item.profile.name }}</Button
                        >
                        <Button
                            variant="outline"
                            class="min-h-11"
                            :disabled="busy === item.profile.id"
                            @click="decide(item, 'reject')"
                            >Send back with notes</Button
                        >
                    </div>
                </li>
            </ul>
        </section>

        <section
            v-if="claims !== null && claims.length"
            aria-labelledby="queue-claims"
            class="flex flex-col gap-4"
        >
            <h2 id="queue-claims" :class="sectionHeading">
                Characters to move ({{ claims.length }})
            </h2>
            <p class="m-0 text-sm text-subtle">
                Returning members who lost an old account’s password. Check it’s
                theirs, then move the character. When nobody uses its old login
                and it holds only this character, the whole login (posts and
                subscriptions) moves and closes.
            </p>
            <ul class="m-0 flex list-none flex-col gap-4 p-0">
                <li
                    v-for="item in claims"
                    :key="item.id"
                    class="flex flex-col gap-3 rounded border border-line bg-surface p-5"
                >
                    <p class="m-0">
                        <Link v-if="item.member.url" :href="item.member.url">{{
                            item.member.name
                        }}</Link>
                        <template v-else>{{ item.member.name }}</template>
                        asks for <strong>{{ item.characterName }}</strong>
                        <span class="text-[13px] text-subtle">
                            · {{ joined(item.at) }}</span
                        >
                    </p>
                    <p
                        v-if="item.note"
                        class="m-0 rounded bg-chip px-3 py-2 text-[15px] whitespace-pre-line"
                    >
                        {{ item.note }}
                    </p>
                    <p v-if="item.found" class="m-0 text-sm">
                        Found
                        <Link :href="item.found.url">{{
                            item.found.name
                        }}</Link>
                        (id {{ item.found.id
                        }}<template v-if="item.found.owner"
                            >, on {{ item.found.owner }}</template
                        >).
                        {{
                            item.found.wholeLogin
                                ? 'Its old login is unused and moves with it.'
                                : 'Only the character and its posts move.'
                        }}
                    </p>
                    <p v-else class="m-0 text-sm text-subtle">
                        No character by that name: enter its id below.
                    </p>
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="flex flex-col gap-1.5">
                            <label
                                :for="`claim-id-${item.id}`"
                                class="text-sm font-semibold text-subtle"
                                >Character id</label
                            >
                            <input
                                :id="`claim-id-${item.id}`"
                                v-model="claimIds[item.id]"
                                inputmode="numeric"
                                :placeholder="
                                    item.found ? String(item.found.id) : ''
                                "
                                class="min-h-11 w-32 rounded border border-line bg-ground px-3 text-ink"
                            />
                        </div>
                        <Button class="min-h-11" @click="moveClaim(item)"
                            >Move to {{ item.member.name }}</Button
                        >
                    </div>
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                            <label
                                :for="`claim-note-${item.id}`"
                                class="text-sm font-semibold text-subtle"
                                >Note to the member if declining
                                (optional)</label
                            >
                            <input
                                :id="`claim-note-${item.id}`"
                                v-model="claimNotes[item.id]"
                                maxlength="2000"
                                class="min-h-11 rounded border border-line bg-ground px-3 text-ink"
                            />
                        </div>
                        <Button
                            variant="outline"
                            class="min-h-11"
                            @click="declineClaim(item)"
                            >Decline</Button
                        >
                    </div>
                </li>
            </ul>
        </section>

        <section
            v-if="accounts !== null"
            aria-labelledby="queue-accounts"
            class="flex flex-col gap-4"
        >
            <h2 id="queue-accounts" :class="sectionHeading">
                New accounts ({{ accounts.length }})
            </h2>
            <p class="m-0 text-sm text-subtle">
                Accounts that have confirmed their email. Approving one emails
                the member; rejecting keeps it out until it is cleaned up after
                30 days.
            </p>

            <p
                v-if="accounts.length === 0"
                class="m-0 rounded border border-line bg-surface p-5"
            >
                Nobody is waiting.
            </p>

            <ul v-else class="m-0 flex list-none flex-col gap-4 p-0">
                <li
                    v-for="account in accounts"
                    :key="account.id"
                    class="flex flex-col gap-4 rounded border border-line bg-surface p-5"
                >
                    <div
                        class="flex flex-wrap items-baseline justify-between gap-2"
                    >
                        <h3
                            class="m-0 font-display text-2xl font-semibold tracking-[0.02em] uppercase"
                        >
                            {{ account.name }}
                        </h3>
                        <span class="font-mono text-xs text-subtle">
                            Joined {{ joined(account.joined) }}
                        </span>
                    </div>
                    <dl
                        class="m-0 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-[auto_1fr]"
                    >
                        <dt class="text-subtle">Email</dt>
                        <dd class="m-0 break-all">{{ account.email }}</dd>
                        <dt class="text-subtle">Age</dt>
                        <dd class="m-0">{{ account.age ?? 'Not given' }}</dd>
                        <dt class="text-subtle">Rules / Terms</dt>
                        <dd class="m-0 font-mono">
                            {{ account.rulesVersion }} /
                            {{ account.termsVersion }}
                        </dd>
                    </dl>
                    <div class="grid gap-2">
                        <label
                            :for="`note-${account.id}`"
                            class="text-sm font-semibold text-subtle"
                            >Note to the member if rejecting (optional)</label
                        >
                        <textarea
                            :id="`note-${account.id}`"
                            v-model="notes[account.id]"
                            rows="2"
                            maxlength="2000"
                            class="rounded border border-line bg-ground p-3 text-ink"
                        />
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <Button class="min-h-11" @click="approve(account)"
                            >Approve {{ account.name }}</Button
                        >
                        <Button
                            variant="outline"
                            class="min-h-11"
                            @click="reject(account)"
                            >Reject</Button
                        >
                    </div>
                </li>
            </ul>
        </section>
    </div>
</template>
