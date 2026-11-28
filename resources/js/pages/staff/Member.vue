<script setup lang="ts">
import { Form, Link, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PageHead from '@/components/PageHead.vue';
import { useDates } from '@/composables/useDates';

type Suspension = {
    id: number;
    scopes: string[];
    until: string | null;
    reason: string | null;
    by: string;
    at: string | null;
    active: boolean;
    lifted: string | null;
};

const props = defineProps<{
    member: {
        id: number;
        name: string;
        profileUrl: string;
        email: string | null;
        status: string;
        approvalNote: string | null;
        isAdmin: boolean;
        isStaff: boolean;
        bypass: boolean;
        mybbUid: number | null;
        joined: string | null;
        lastActive: string | null;
        birthdate: string | null;
        banned: { at: string; reason: string | null } | null;
        deleted: boolean;
    };
    characters: { id: number; name: string; status: string; url: string }[];
    groups: { id: number; name: string }[];
    allGroups: { id: number; name: string }[] | null;
    suspensions: Suspension[];
    posts: {
        id: number;
        url: string;
        thread: string | null;
        as: string | null;
        at: string | null;
        hidden: boolean;
    }[];
    log: {
        id: number;
        action: string;
        by: string;
        at: string | null;
        reason: string | null;
    }[];
    refusal: string | null;
    lengths: string[];
    can: { bypass: boolean; groups: boolean; merge: boolean; approve: boolean };
}>();

const base = `/staff/members/${props.member.id}`;

const statusLabel: Record<string, string> = {
    pending: 'Waiting for approval',
    approved: 'Approved',
    rejected: 'Not approved',
    banned: 'Banned',
    deleted: 'Deleted member',
};

const scopeLabel: Record<string, string> = {
    posting: 'Posting',
    chat: 'Chat',
    messages: 'Private messages',
};

const lengthLabel: Record<string, string> = {
    '1': '1 day',
    '3': '3 days',
    '7': '1 week',
    '14': '2 weeks',
    '30': '30 days',
    lifted: 'Until lifted',
};

const { format } = useDates();

const banForm = useForm({ reason: '' });

function ban(): void {
    if (
        !window.confirm(
            `Ban ${props.member.name}? They are signed out and can’t sign in until the ban is lifted.`,
        )
    ) {
        return;
    }

    banForm.post(`${base}/ban`, { preserveScroll: true });
}

const field =
    'min-h-11 w-full rounded border border-line bg-ground px-3 text-ink';
const button =
    'min-h-11 rounded border border-line bg-surface px-4 font-semibold disabled:opacity-50';
const card =
    'flex flex-col gap-4 rounded border border-line bg-surface p-5 sm:p-6';
</script>

<template>
    <PageHead :title="member.name" />

    <div class="flex flex-col gap-6">
        <div>
            <p class="fa-kicker">
                <Link href="/staff/members">Members</Link>
            </p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                {{ member.name }}
            </h1>
            <p class="mt-2 flex flex-wrap gap-2 text-sm">
                <span class="rounded bg-chip px-2 py-0.5">{{
                    statusLabel[member.status] ?? member.status
                }}</span>
                <span v-if="member.isAdmin" class="rounded bg-chip px-2 py-0.5"
                    >Admin</span
                >
                <span v-if="member.isStaff" class="rounded bg-chip px-2 py-0.5"
                    >Staff</span
                >
                <Link :href="member.profileUrl">Account page</Link>
            </p>
        </div>

        <section :class="card" aria-labelledby="account-h">
            <h2 id="account-h" class="m-0 text-lg font-semibold">Account</h2>
            <dl
                class="m-0 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]"
            >
                <template v-if="member.email">
                    <dt class="text-subtle">Email</dt>
                    <dd class="m-0 font-mono">{{ member.email }}</dd>
                </template>
                <dt class="text-subtle">Joined</dt>
                <dd class="m-0">{{ format(member.joined) }}</dd>
                <dt class="text-subtle">Last active</dt>
                <dd class="m-0">
                    {{
                        member.lastActive ? format(member.lastActive) : 'Never'
                    }}
                </dd>
                <dt class="text-subtle">Birthdate</dt>
                <dd class="m-0">{{ member.birthdate ?? 'Not given' }}</dd>
                <template v-if="member.mybbUid">
                    <dt class="text-subtle">Old forum account</dt>
                    <dd class="m-0">#{{ member.mybbUid }}</dd>
                </template>
                <dt class="text-subtle">Admin rights</dt>
                <dd class="m-0">
                    {{ member.isAdmin ? 'Yes' : 'No' }}
                    <span class="text-subtle"
                        >· set on the server, not here</span
                    >
                </dd>
                <template v-if="member.approvalNote">
                    <dt class="text-subtle">Approval note</dt>
                    <dd class="m-0">{{ member.approvalNote }}</dd>
                </template>
            </dl>
            <p
                v-if="member.status === 'pending' && can.approve"
                class="m-0 text-sm"
            >
                <Link href="/staff/approvals">Open the approval queue</Link>
            </p>

            <Form
                v-if="!member.deleted"
                :action="`${base}/name`"
                method="put"
                class="flex flex-wrap items-end gap-3"
                v-slot="{ errors, processing }"
            >
                <div class="flex min-w-0 flex-[1_1_220px] flex-col gap-1.5">
                    <label for="rename" class="text-[13px] font-semibold"
                        >Account name</label
                    >
                    <input
                        id="rename"
                        name="name"
                        :value="member.name"
                        maxlength="30"
                        required
                        :class="field"
                    />
                    <InputError :message="errors.name" />
                </div>
                <button type="submit" :class="button" :disabled="processing">
                    Rename
                </button>
            </Form>

            <Form
                v-if="can.bypass && !member.deleted"
                :action="`${base}/bypass`"
                method="put"
                class="flex flex-wrap items-center gap-3"
                v-slot="{ processing }"
            >
                <input
                    type="hidden"
                    name="bypass"
                    :value="member.bypass ? 0 : 1"
                />
                <p class="m-0 text-sm">
                    {{
                        member.bypass
                            ? 'New characters are approved straight away.'
                            : 'New characters go through the approval queue.'
                    }}
                </p>
                <button type="submit" :class="button" :disabled="processing">
                    {{
                        member.bypass
                            ? 'Use the queue'
                            : 'Let them skip the queue'
                    }}
                </button>
            </Form>

            <p v-if="can.merge && !member.deleted" class="m-0 text-sm">
                <Link
                    :href="`/admin/merge?source=${encodeURIComponent(member.name)}`"
                    >Merge this account into another</Link
                >
            </p>
        </section>

        <section :class="card" aria-labelledby="chars-h">
            <h2 id="chars-h" class="m-0 text-lg font-semibold">
                Characters ({{ characters.length }})
            </h2>
            <p v-if="characters.length === 0" class="m-0 text-sm text-subtle">
                None.
            </p>
            <ul v-else class="m-0 flex list-none flex-wrap gap-x-4 gap-y-1 p-0">
                <li v-for="c in characters" :key="c.id">
                    <Link :href="c.url">{{ c.name }}</Link>
                    <span
                        v-if="c.status !== 'approved'"
                        class="text-xs text-subtle"
                    >
                        ({{ c.status }})</span
                    >
                </li>
            </ul>
        </section>

        <section :class="card" aria-labelledby="groups-h">
            <h2 id="groups-h" class="m-0 text-lg font-semibold">Groups</h2>
            <p v-if="groups.length === 0" class="m-0 text-sm text-subtle">
                Not in any group.
            </p>
            <ul v-else class="m-0 flex list-none flex-col gap-2 p-0">
                <li
                    v-for="g in groups"
                    :key="g.id"
                    class="flex flex-wrap items-center gap-3"
                >
                    <Link v-if="can.groups" :href="`/admin/groups/${g.id}`">{{
                        g.name
                    }}</Link>
                    <span v-else>{{ g.name }}</span>
                    <Form
                        v-if="can.groups"
                        :action="`${base}/groups/${g.id}`"
                        method="delete"
                        v-slot="{ processing }"
                    >
                        <button
                            type="submit"
                            class="text-sm text-link underline"
                            :disabled="processing"
                        >
                            Take out
                        </button>
                    </Form>
                </li>
            </ul>
            <Form
                v-if="can.groups && allGroups && !member.deleted"
                :action="`${base}/groups`"
                method="post"
                class="flex flex-wrap items-end gap-3"
                v-slot="{ errors, processing }"
            >
                <div class="flex flex-col gap-1.5">
                    <label for="add-group" class="text-[13px] font-semibold"
                        >Add to a group</label
                    >
                    <select id="add-group" name="group_id" :class="field">
                        <option
                            v-for="g in allGroups.filter(
                                (a) => !groups.some((m) => m.id === a.id),
                            )"
                            :key="g.id"
                            :value="g.id"
                        >
                            {{ g.name }}
                        </option>
                    </select>
                    <InputError :message="errors.group_id" />
                </div>
                <button type="submit" :class="button" :disabled="processing">
                    Add
                </button>
            </Form>
        </section>

        <section :class="card" aria-labelledby="suspend-h">
            <h2 id="suspend-h" class="m-0 text-lg font-semibold">
                Suspensions and ban
            </h2>
            <p
                v-if="member.banned"
                class="m-0 rounded bg-amber-bg px-3 py-2 text-sm text-amber-ink"
            >
                Banned {{ format(member.banned.at) }}.
                <template v-if="member.banned.reason"
                    >Reason: {{ member.banned.reason }}</template
                >
            </p>
            <p v-if="refusal" class="m-0 text-sm text-subtle">{{ refusal }}</p>

            <ul
                v-if="suspensions.length"
                class="m-0 flex list-none flex-col gap-2 p-0"
            >
                <li
                    v-for="s in suspensions"
                    :key="s.id"
                    class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm"
                >
                    <span :class="s.active ? 'font-semibold' : 'text-subtle'">{{
                        s.scopes.map((x) => scopeLabel[x] ?? x).join(', ')
                    }}</span>
                    <span class="text-subtle">
                        {{
                            s.until
                                ? `until ${format(s.until)}`
                                : 'until lifted'
                        }}
                        · by {{ s.by }}, {{ format(s.at) }}
                        <template v-if="s.lifted">
                            · lifted {{ format(s.lifted) }}</template
                        >
                        <template v-else-if="!s.active"> · ran out</template>
                    </span>
                    <span v-if="s.reason">“{{ s.reason }}”</span>
                    <Form
                        v-if="s.active && !refusal"
                        :action="`${base}/suspensions/${s.id}/lift`"
                        method="post"
                        v-slot="{ processing }"
                    >
                        <button
                            type="submit"
                            class="text-link underline"
                            :disabled="processing"
                        >
                            Lift
                        </button>
                    </Form>
                </li>
            </ul>

            <Form
                v-if="!refusal"
                :action="`${base}/suspensions`"
                method="post"
                class="flex flex-col gap-3"
                v-slot="{ errors, processing }"
            >
                <fieldset class="m-0 flex flex-wrap gap-4 border-0 p-0">
                    <legend class="mb-2 text-[13px] font-semibold">
                        Suspend from
                    </legend>
                    <label
                        v-for="(label, value) in scopeLabel"
                        :key="value"
                        class="flex min-h-11 items-center gap-2"
                    >
                        <input
                            type="checkbox"
                            name="scopes[]"
                            :value="value"
                            class="size-4"
                        />
                        {{ label }}
                    </label>
                </fieldset>
                <InputError :message="errors.scopes" />
                <div class="flex flex-wrap gap-3">
                    <div class="flex flex-col gap-1.5">
                        <label for="length" class="text-[13px] font-semibold"
                            >For</label
                        >
                        <select id="length" name="length" :class="field">
                            <option v-for="l in lengths" :key="l" :value="l">
                                {{ lengthLabel[l] ?? l }}
                            </option>
                        </select>
                    </div>
                    <div class="flex min-w-0 flex-[1_1_260px] flex-col gap-1.5">
                        <label
                            for="suspend-reason"
                            class="text-[13px] font-semibold"
                            >Reason (staff only)</label
                        >
                        <input
                            id="suspend-reason"
                            name="reason"
                            maxlength="1000"
                            required
                            :class="field"
                        />
                        <InputError :message="errors.reason" />
                    </div>
                </div>
                <div>
                    <button
                        type="submit"
                        :class="button"
                        :disabled="processing"
                    >
                        Suspend
                    </button>
                </div>
            </Form>

            <template v-if="!refusal">
                <Form
                    v-if="member.banned"
                    :action="`${base}/ban`"
                    method="delete"
                    v-slot="{ processing }"
                >
                    <button
                        type="submit"
                        :class="button"
                        :disabled="processing"
                    >
                        Lift the ban
                    </button>
                </Form>
                <form
                    v-else
                    class="flex flex-wrap items-end gap-3 border-t border-line pt-4"
                    @submit.prevent="ban"
                >
                    <div class="flex min-w-0 flex-[1_1_260px] flex-col gap-1.5">
                        <label
                            for="ban-reason"
                            class="text-[13px] font-semibold"
                            >Ban reason (staff only)</label
                        >
                        <input
                            id="ban-reason"
                            v-model="banForm.reason"
                            maxlength="1000"
                            required
                            :class="field"
                        />
                        <InputError :message="banForm.errors.reason" />
                    </div>
                    <button
                        type="submit"
                        :class="button"
                        :disabled="banForm.processing"
                    >
                        Ban
                    </button>
                </form>
            </template>
        </section>

        <section :class="card" aria-labelledby="posts-h">
            <h2 id="posts-h" class="m-0 text-lg font-semibold">Recent posts</h2>
            <p v-if="posts.length === 0" class="m-0 text-sm text-subtle">
                No posts.
            </p>
            <ul v-else class="m-0 flex list-none flex-col gap-1 p-0 text-sm">
                <li v-for="p in posts" :key="p.id">
                    <Link :href="p.url">{{ p.thread ?? 'A post' }}</Link>
                    <span class="text-subtle">
                        · {{ p.as ? `as ${p.as}` : 'as the account' }} ·
                        {{ format(p.at) }}
                        <template v-if="p.hidden"> · hidden</template></span
                    >
                </li>
            </ul>
        </section>

        <section :class="card" aria-labelledby="log-h">
            <h2 id="log-h" class="m-0 text-lg font-semibold">
                Moderation history
            </h2>
            <p v-if="log.length === 0" class="m-0 text-sm text-subtle">
                Nothing logged.
            </p>
            <ul v-else class="m-0 flex list-none flex-col gap-1 p-0 text-sm">
                <li v-for="e in log" :key="e.id">
                    <span class="font-semibold">{{ e.action }}</span>
                    <span class="text-subtle">
                        · by {{ e.by }} · {{ format(e.at) }}</span
                    >
                    <template v-if="e.reason"> · {{ e.reason }}</template>
                </li>
            </ul>
        </section>
    </div>
</template>
