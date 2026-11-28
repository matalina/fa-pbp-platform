<script setup lang="ts">
import { computed } from 'vue';
import type { CharacterProfile } from '@/types/characters';

/**
 * Every profile field as a plain list, for staff reading an application.
 */
const props = defineProps<{ profile: CharacterProfile }>();

const rows = computed(() => {
    const p = props.profile;
    const yes = (v: boolean) => (v ? 'Yes' : 'No');

    return [
        ['Age', p.age],
        ['Origin', p.origin],
        ['Occupation', p.occupation],
        ['Status', p.isDeceased ? 'Deceased' : 'Alive'],
        ['Loyalty', p.loyalties.join(', ')],
        ['Talents and abilities', p.talents.join(', ')],
        [
            'Reborn',
            p.isReborn ? p.gods.map((g) => g.label).join(', ') || 'Yes' : 'No',
        ],
        ['Other lives', p.otherLives.join(', ')],
        ['Channeler', yes(p.isChanneler)],
        ...(p.isChanneler
            ? [
                  ['Current strength', p.currentStrength?.toString() ?? null],
                  [
                      'Potential strength',
                      p.potentialStrength?.toString() ?? null,
                  ],
                  ['Experience level', p.channelerLevel],
              ]
            : []),
        ['Physical description', p.physical],
        ['Psychological description', p.psychological],
        ['Powers and supernatural abilities', p.powers],
    ] as [string, string | null][];
});
</script>

<template>
    <dl
        class="m-0 grid gap-x-6 gap-y-2 text-[15px] sm:grid-cols-[minmax(0,14rem)_1fr]"
    >
        <template v-for="[label, value] in rows" :key="label">
            <dt class="text-[13px] font-semibold text-subtle">{{ label }}</dt>
            <dd
                :class="[
                    'm-0 min-w-0 break-words whitespace-pre-line',
                    value ? '' : 'text-subtle',
                ]"
            >
                {{ value || '—' }}
            </dd>
        </template>
    </dl>
</template>
