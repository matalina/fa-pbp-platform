<script setup lang="ts">
import { useDates } from '@/composables/useDates';
import type { HistoryEvent } from '@/types/characters';

/**
 * Every submission, decision, note and change, newest first. Shown to
 * the owner and to staff.
 */
defineProps<{ events: HistoryEvent[] }>();

const { format } = useDates();

const verbs: Record<string, string> = {
    submitted: 'Submitted for approval',
    approved: 'Approved',
    rejected: 'Not approved',
    retired: 'Retired',
    reactivated: 'Back in play',
    edited: 'Profile changed',
    imported: 'Filled in by the import',
    claimed: 'Moved to another login',
};
</script>

<template>
    <details class="rounded border border-line bg-surface">
        <summary
            class="min-h-11 cursor-pointer px-5 py-3 font-display text-lg font-semibold tracking-[0.12em] text-subtle uppercase"
        >
            Edit history ({{ events.length }})
        </summary>
        <p v-if="events.length === 0" class="m-0 px-5 pb-4 text-subtle">
            Nothing yet: the edit history starts when the profile is submitted.
        </p>
        <ol class="m-0 flex list-none flex-col p-0">
            <li
                v-for="event in events"
                :key="event.id"
                class="flex flex-col gap-1 border-t border-line px-5 py-3"
            >
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <span class="font-semibold">{{
                        verbs[event.action] ?? event.action
                    }}</span>
                    <span class="text-[13px] text-subtle"
                        >by {{ event.by }}</span
                    >
                    <span class="font-mono text-xs text-subtle">{{
                        format(event.at)
                    }}</span>
                </div>
                <p
                    v-if="event.note"
                    class="m-0 rounded bg-chip px-3 py-2 text-[15px] whitespace-pre-line"
                >
                    {{ event.note }}
                </p>
                <dl
                    v-if="event.changes.length"
                    class="m-0 grid gap-x-4 gap-y-1 text-[13px] sm:grid-cols-[minmax(0,12rem)_1fr]"
                >
                    <template
                        v-for="change in event.changes"
                        :key="change.field"
                    >
                        <dt class="text-subtle">{{ change.field }}</dt>
                        <dd class="m-0 min-w-0 break-words">
                            <del v-if="change.before" class="text-subtle">{{
                                change.before.slice(0, 200)
                            }}</del>
                            <span v-if="change.before && change.after">
                                →
                            </span>
                            <ins v-if="change.after" class="no-underline">{{
                                change.after.slice(0, 200)
                            }}</ins>
                            <span v-if="!change.after" class="text-subtle">
                                (cleared)</span
                            >
                        </dd>
                    </template>
                </dl>
            </li>
        </ol>
    </details>
</template>
