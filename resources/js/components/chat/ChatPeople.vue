<script setup lang="ts">
import { ref } from 'vue';
import ChatAvatar from '@/components/chat/ChatAvatar.vue';
import { useDates } from '@/composables/useDates';
import type { ChatPerson, ChatRestriction, ChatRoster } from '@/types/chat';

/**
 * Who has the channel open, as who they're speaking as. Hidden members
 * show to others only as a count. Moderators can mute or remove someone
 * here, and see the mutes and removals in force.
 */
defineProps<{
    roster: ChatRoster;
    moderator: boolean;
    restrictions: ChatRestriction[];
}>();

const emit = defineEmits<{
    restrict: [
        person: ChatPerson,
        kind: 'mute' | 'remove',
        minutes: number | null,
    ];
    lift: [restriction: ChatRestriction];
}>();

const { format } = useDates();
const open = ref<number | null>(null);

const lengths: { minutes: number; label: string }[] = [
    { minutes: 15, label: '15 minutes' },
    { minutes: 60, label: '1 hour' },
    { minutes: 1440, label: '1 day' },
    { minutes: 10080, label: '1 week' },
];

const menuItem =
    'flex min-h-11 w-full items-center rounded px-3 text-left text-sm text-ink hover:bg-chip';

function pick(
    person: ChatPerson,
    kind: 'mute' | 'remove',
    minutes: number | null,
): void {
    open.value = null;
    emit('restrict', person, kind, minutes);
}
</script>

<template>
    <div class="flex flex-col gap-3">
        <h2
            class="m-0 font-display text-[15px] font-semibold tracking-[0.14em] text-subtle uppercase"
        >
            Here now · {{ roster.people.length + roster.hidden }}
        </h2>
        <ul class="m-0 flex list-none flex-col gap-3 p-0">
            <li
                v-for="person in roster.people"
                :key="person.userId"
                class="relative flex items-center gap-3"
            >
                <span class="relative">
                    <ChatAvatar :who="person.who" size="sm" />
                    <span
                        aria-hidden="true"
                        class="absolute -right-1 -bottom-1 h-2.5 w-2.5 rounded-full border-2 border-ground bg-[#3DBA6A]"
                    />
                </span>
                <span class="flex min-w-0 flex-1 flex-col">
                    <span
                        class="truncate text-sm font-semibold"
                        :class="person.who.kind === 'character' ? 'fa-ct' : ''"
                        :style="person.who.style"
                        >{{ person.who.name }}</span
                    >
                    <span class="truncate text-xs text-subtle">
                        {{
                            person.who.kind === 'character'
                                ? `Played by ${person.account}`
                                : 'Account'
                        }}{{ person.hidden ? ' · hidden' : ''
                        }}{{ person.me ? ' · you' : '' }}
                    </span>
                </span>
                <template v-if="person.canModerate">
                    <button
                        type="button"
                        class="min-h-11 rounded px-2 text-xs text-subtle hover:text-ink"
                        :aria-expanded="open === person.userId"
                        :aria-label="`Moderate ${person.account}`"
                        @click="
                            open = open === person.userId ? null : person.userId
                        "
                    >
                        Moderate
                    </button>
                    <div
                        v-if="open === person.userId"
                        class="absolute top-12 right-0 z-30 w-52 rounded border border-line bg-surface p-1 shadow-lg"
                    >
                        <p
                            class="m-0 px-3 pt-2 pb-1 text-xs font-semibold text-subtle"
                        >
                            Mute {{ person.account }} here for
                        </p>
                        <button
                            v-for="length in lengths"
                            :key="length.minutes"
                            type="button"
                            :class="menuItem"
                            @click="pick(person, 'mute', length.minutes)"
                        >
                            {{ length.label }}
                        </button>
                        <p
                            class="m-0 px-3 pt-2 pb-1 text-xs font-semibold text-subtle"
                        >
                            Remove from this channel
                        </p>
                        <button
                            type="button"
                            :class="menuItem"
                            @click="pick(person, 'remove', 1440)"
                        >
                            For a day
                        </button>
                        <button
                            type="button"
                            :class="menuItem"
                            @click="pick(person, 'remove', null)"
                        >
                            Until lifted
                        </button>
                    </div>
                </template>
            </li>
        </ul>
        <p v-if="roster.hidden > 0" class="m-0 text-sm text-subtle">
            And {{ roster.hidden }} hidden
            {{ roster.hidden === 1 ? 'member' : 'members' }}
        </p>
        <p
            v-if="roster.people.length === 0 && roster.hidden === 0"
            class="m-0 text-sm text-subtle"
        >
            Nobody else is here yet.
        </p>

        <section v-if="moderator && restrictions.length > 0" class="mt-4">
            <h2
                class="m-0 mb-2 font-display text-[15px] font-semibold tracking-[0.14em] text-subtle uppercase"
            >
                Muted and removed
            </h2>
            <ul class="m-0 flex list-none flex-col gap-2 p-0 text-sm">
                <li
                    v-for="r in restrictions"
                    :key="r.id"
                    class="flex flex-wrap items-center gap-x-2"
                >
                    <span class="font-semibold">{{ r.account }}</span>
                    <span class="text-subtle"
                        >{{ r.kind === 'mute' ? 'muted' : 'removed' }}
                        {{
                            r.until
                                ? `until ${format(r.until)}`
                                : 'until lifted'
                        }}</span
                    >
                    <button
                        type="button"
                        class="min-h-11 font-semibold text-link"
                        @click="emit('lift', r)"
                    >
                        Lift
                    </button>
                </li>
            </ul>
        </section>
    </div>
</template>
