<script setup lang="ts">
import { computed } from 'vue';
import { isHex, MINIMUM, worstAgainst } from '@/lib/contrast';

/**
 * Speech colours for light and dark mode, each checked for readable
 * contrast, with a preview of the character tags in both modes.
 */
const light = defineModel<string | null>('light', { required: true });
const dark = defineModel<string | null>('dark', { required: true });

const props = defineProps<{
    id: string;
    name: string;
    errors?: { light?: string; dark?: string };
}>();

type Mode = 'light' | 'dark';

const modes: { mode: Mode; label: string; bg: string; text: string }[] = [
    { mode: 'light', label: 'Light mode', bg: '#F4F2EE', text: '#1A1B1D' },
    { mode: 'dark', label: 'Dark mode', bg: '#141517', text: '#ECEAE6' },
];

function value(mode: Mode): string | null {
    return mode === 'light' ? light.value : dark.value;
}

function set(mode: Mode, colour: string | null): void {
    const next = colour === '' ? null : colour;

    if (mode === 'light') {
        light.value = next;
    } else {
        dark.value = next;
    }
}

function check(mode: Mode): { ok: boolean; message: string } | null {
    const colour = value(mode);

    if (colour === null || colour === '') {
        return null;
    }

    if (!isHex(colour)) {
        return { ok: false, message: 'Use the form #RRGGBB.' };
    }

    const r = worstAgainst(colour, mode);

    return r >= MINIMUM
        ? { ok: true, message: `Readable (${r.toFixed(1)}:1).` }
        : {
              ok: false,
              message: `Too faint to read (${r.toFixed(1)}:1; needs ${MINIMUM}:1).`,
          };
}

const checks = computed(() => ({ light: check('light'), dark: check('dark') }));

function shown(mode: Mode, fallback: string): string {
    const colour = value(mode);

    return isHex(colour) && checks.value[mode]?.ok ? colour : fallback;
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <div v-for="m in modes" :key="m.mode" class="flex flex-col gap-1.5">
                <label
                    :for="`${props.id}-${m.mode}`"
                    class="text-[13px] font-semibold text-subtle"
                    >{{ m.label }} colour</label
                >
                <div class="flex items-center gap-2">
                    <input
                        type="color"
                        :value="isHex(value(m.mode)) ? value(m.mode) : m.text"
                        :aria-label="`${m.label} colour picker`"
                        class="h-11 w-14 flex-none cursor-pointer rounded border border-line bg-ground p-1"
                        @input="
                            set(
                                m.mode,
                                (
                                    $event.target as HTMLInputElement
                                ).value.toUpperCase(),
                            )
                        "
                    />
                    <input
                        :id="`${props.id}-${m.mode}`"
                        :value="value(m.mode) ?? ''"
                        placeholder="Theme text colour"
                        maxlength="7"
                        spellcheck="false"
                        :aria-describedby="`${props.id}-${m.mode}-check`"
                        class="min-h-11 w-full min-w-0 rounded border border-line bg-ground px-3 font-mono text-ink uppercase"
                        @input="
                            set(
                                m.mode,
                                ($event.target as HTMLInputElement).value,
                            )
                        "
                    />
                    <button
                        v-if="value(m.mode)"
                        type="button"
                        class="min-h-11 flex-none rounded px-2 text-[13px] font-semibold text-link"
                        @click="set(m.mode, null)"
                    >
                        Clear
                    </button>
                </div>
                <p
                    :id="`${props.id}-${m.mode}-check`"
                    aria-live="polite"
                    :class="[
                        'm-0 text-[13px]',
                        checks[m.mode]?.ok === false
                            ? 'text-destructive'
                            : 'text-subtle',
                    ]"
                >
                    {{
                        errors?.[m.mode] ??
                        checks[m.mode]?.message ??
                        'Empty: uses the theme’s text colour.'
                    }}
                </p>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2" aria-label="Preview">
            <div
                v-for="m in modes"
                :key="m.mode"
                class="flex flex-col gap-2 rounded border border-line p-4 text-[15px]"
                :style="{ background: m.bg, color: m.text }"
            >
                <span
                    class="font-mono text-[11px] tracking-[0.12em] uppercase"
                    :style="{
                        color: m.mode === 'light' ? '#5B5E63' : '#A7AAAF',
                    }"
                    >{{ m.label }} preview</span
                >
                <p class="m-0">
                    [speech]
                    <span :style="{ color: shown(m.mode, m.text) }"
                        >“We should not be here,”
                        {{ name || 'they' }} said.</span
                    >
                </p>
                <p class="m-0">
                    [text]
                    <span
                        class="font-mono text-[0.92em]"
                        :style="{ color: shown(m.mode, m.text) }"
                        >meet me at the metro. 23:00</span
                    >
                </p>
                <div
                    class="rounded border border-[#1f3d1f] bg-[#050805] px-3 py-2 font-mono text-[0.9em] text-[#39ff6a]"
                >
                    <div class="font-semibold">
                        &gt;
                        <span :style="{ color: shown('dark', '#39ff6a') }">{{
                            name || 'handle'
                        }}</span>
                    </div>
                    <div>[scroll] signal lost near Kitay-gorod</div>
                </div>
            </div>
        </div>
    </div>
</template>
