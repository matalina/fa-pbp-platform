<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { Button } from '@/components/ui/button';

type PendingAccount = {
    id: number;
    name: string;
    email: string;
    age: number | null;
    joined: string;
    rulesVersion: string | null;
    termsVersion: string | null;
};

defineProps<{ accounts: PendingAccount[] }>();

const notes = reactive<Record<number, string>>({});

function approve(account: PendingAccount): void {
    router.post(
        `/staff/approvals/${account.id}/approve`,
        {},
        {
            preserveScroll: true,
        },
    );
}

function reject(account: PendingAccount): void {
    router.post(
        `/staff/approvals/${account.id}/reject`,
        { note: notes[account.id] ?? '' },
        { preserveScroll: true },
    );
}

const joined = (iso: string): string =>
    new Date(iso).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
</script>

<template>
    <Head title="Approval queue" />

    <div class="flex flex-col gap-6">
        <div>
            <p class="fa-kicker">Staff</p>
            <h1
                class="font-display text-[44px] leading-none font-bold tracking-[0.03em] uppercase"
            >
                Approval queue
            </h1>
            <p class="mt-2 text-subtle">
                New accounts that have confirmed their email. Approving one
                emails the member; rejecting keeps it out until it is cleaned up
                after 30 days.
            </p>
        </div>

        <p
            v-if="accounts.length === 0"
            class="rounded border border-line bg-surface p-5"
        >
            Nobody is waiting.
        </p>

        <ul v-else class="flex flex-col gap-4">
            <li
                v-for="account in accounts"
                :key="account.id"
                class="flex flex-col gap-4 rounded border border-line bg-surface p-5"
            >
                <div
                    class="flex flex-wrap items-baseline justify-between gap-2"
                >
                    <h2
                        class="font-display text-2xl font-semibold tracking-[0.02em] uppercase"
                    >
                        {{ account.name }}
                    </h2>
                    <span class="font-mono text-xs text-subtle">
                        Joined {{ joined(account.joined) }}
                    </span>
                </div>
                <dl
                    class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-[auto_1fr]"
                >
                    <dt class="text-subtle">Email</dt>
                    <dd class="break-all">{{ account.email }}</dd>
                    <dt class="text-subtle">Age</dt>
                    <dd>{{ account.age ?? 'Not given' }}</dd>
                    <dt class="text-subtle">Rules / Terms</dt>
                    <dd class="font-mono">
                        {{ account.rulesVersion }} / {{ account.termsVersion }}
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
    </div>
</template>
