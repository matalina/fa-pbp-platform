<script setup lang="ts">
import { computed, ref } from 'vue';
import { MINIMUM, worstAgainst } from '@/lib/contrast';
import { colourToHex } from '@/lib/cssColours';

/**
 * A character's speech colour: one main colour, used in dark mode and,
 * unless a light-mode colour is added, in light mode too. Names
 * (lightgreen) and codes (#5AD, #55AADD) both work. Contrast is a warning
 * only; the preview always shows the real colour so players can judge.
 */
const light = defineModel<string | null>('light', { required: true });
const dark = defineModel<string | null>('dark', { required: true });

const props = defineProps<{
    id: string;
    name: string;
    errors?: { light?: string; dark?: string };
}>();

type Mode = 'light' | 'dark';

const BG: Record<Mode, string> = { light: '#F4F2EE', dark: '#141517' };
const TEXT: Record<Mode, string> = { light: '#1A1B1D', dark: '#ECEAE6' };
const MUTED: Record<Mode, string> = { light: '#5B5E63', dark: '#A7AAAF' };

const addingLight = ref(Boolean(light.value));

const mainHex = computed(() => colourToHex(dark.value));
const lightHex = computed(() => colourToHex(light.value));
/** What light mode actually shows: its own colour, else the main one. */
const effectiveLight = computed(() =>
    light.value ? lightHex.value : mainHex.value,
);

type Check = { kind: 'ok' | 'warn' | 'invalid'; message: string };

function check(
    value: string | null,
    hex: string | null,
    mode: Mode,
): Check | null {
    if (!value) {
        return null;
    }

    if (!hex) {
        return {
            kind: 'invalid',
            message:
                'Not a colour: use a name such as lightgreen, or a code such as #5AD.',
        };
    }

    const r = worstAgainst(hex, mode);

    return r >= MINIMUM
        ? {
              kind: 'ok',
              message: `Reads well on ${mode} backgrounds (${r.toFixed(1)}:1).`,
          }
        : {
              kind: 'warn',
              message: `Hard to read on ${mode} backgrounds (${r.toFixed(1)}:1; easy reading is ${MINIMUM}:1). You can still use it.`,
          };
}

const mainCheck = computed(() => check(dark.value, mainHex.value, 'dark'));
const lightCheck = computed(() =>
    light.value
        ? check(light.value, lightHex.value, 'light')
        : mainHex.value
          ? check(dark.value, mainHex.value, 'light')
          : null,
);

function set(which: Mode, value: string): void {
    const next = value.trim() === '' ? null : value.trim();

    if (which === 'light') {
        light.value = next;
    } else {
        dark.value = next;
    }
}

function removeLight(): void {
    light.value = null;
    addingLight.value = false;
}

const tone = (c: Check | null | undefined): string =>
    c?.kind === 'invalid'
        ? 'text-destructive'
        : c?.kind === 'warn'
          ? 'text-amber-ink'
          : 'text-subtle';

const previews = computed(() => [
    { mode: 'dark' as Mode, label: 'Dark mode', colour: mainHex.value },
    {
        mode: 'light' as Mode,
        label: 'Light mode',
        colour: effectiveLight.value,
    },
]);

const label = 'text-[13px] font-semibold text-subtle';
const field =
    'min-h-11 w-full min-w-0 rounded border border-line bg-ground px-3 font-mono text-ink';
const swatch =
    'h-11 w-14 flex-none cursor-pointer rounded border border-line bg-ground p-1';
const small =
    'min-h-11 flex-none rounded px-2 text-[13px] font-semibold text-link';
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="flex flex-col gap-1.5">
            <label :for="`${props.id}-dark`" :class="label"
                >Speech colour</label
            >
            <div class="flex items-center gap-2">
                <input
                    type="color"
                    :value="mainHex ?? TEXT.dark"
                    aria-label="Speech colour picker"
                    :class="swatch"
                    @input="
                        set(
                            'dark',
                            (
                                $event.target as HTMLInputElement
                            ).value.toUpperCase(),
                        )
                    "
                />
                <input
                    :id="`${props.id}-dark`"
                    :value="dark ?? ''"
                    placeholder="lightgreen, #5AD or #55AADD"
                    maxlength="32"
                    spellcheck="false"
                    autocomplete="off"
                    :aria-describedby="`${props.id}-dark-check`"
                    :aria-invalid="
                        mainCheck?.kind === 'invalid' || errors?.dark
                            ? 'true'
                            : undefined
                    "
                    :class="field"
                    @input="
                        set('dark', ($event.target as HTMLInputElement).value)
                    "
                />
                <button
                    v-if="dark"
                    type="button"
                    :class="small"
                    @click="dark = null"
                >
                    Clear
                </button>
            </div>
            <p
                :id="`${props.id}-dark-check`"
                aria-live="polite"
                :class="[
                    'm-0 text-[13px]',
                    errors?.dark ? 'text-destructive' : tone(mainCheck),
                ]"
            >
                {{
                    errors?.dark ??
                    mainCheck?.message ??
                    'Empty: uses the theme’s text colour.'
                }}
                <template
                    v-if="!light && mainHex && lightCheck?.kind === 'warn'"
                >
                    On light backgrounds it’s harder to read ({{
                        worstAgainst(mainHex, 'light').toFixed(1)
                    }}:1): you can add a light-mode colour below.
                </template>
            </p>
        </div>

        <div v-if="addingLight || light" class="flex flex-col gap-1.5">
            <label :for="`${props.id}-light`" :class="label"
                >Light-mode colour (optional)</label
            >
            <div class="flex items-center gap-2">
                <input
                    type="color"
                    :value="lightHex ?? mainHex ?? TEXT.light"
                    aria-label="Light-mode colour picker"
                    :class="swatch"
                    @input="
                        set(
                            'light',
                            (
                                $event.target as HTMLInputElement
                            ).value.toUpperCase(),
                        )
                    "
                />
                <input
                    :id="`${props.id}-light`"
                    :value="light ?? ''"
                    placeholder="Same as the speech colour"
                    maxlength="32"
                    spellcheck="false"
                    autocomplete="off"
                    :aria-describedby="`${props.id}-light-check`"
                    :aria-invalid="
                        (light && lightCheck?.kind === 'invalid') ||
                        errors?.light
                            ? 'true'
                            : undefined
                    "
                    :class="field"
                    @input="
                        set('light', ($event.target as HTMLInputElement).value)
                    "
                />
                <button type="button" :class="small" @click="removeLight">
                    Remove
                </button>
            </div>
            <p
                :id="`${props.id}-light-check`"
                aria-live="polite"
                :class="[
                    'm-0 text-[13px]',
                    errors?.light
                        ? 'text-destructive'
                        : tone(light ? lightCheck : null),
                ]"
            >
                {{
                    errors?.light ??
                    (light
                        ? lightCheck?.message
                        : 'Empty: light mode uses the speech colour.')
                }}
            </p>
        </div>
        <div v-else>
            <button
                type="button"
                :class="small"
                class="px-0"
                @click="addingLight = true"
            >
                Use a different colour in light mode
            </button>
        </div>

        <div class="grid gap-3 sm:grid-cols-2" aria-label="Preview">
            <div
                v-for="p in previews"
                :key="p.mode"
                class="flex flex-col gap-2 rounded border border-line p-4 text-[15px]"
                :style="{ background: BG[p.mode], color: TEXT[p.mode] }"
            >
                <span
                    class="font-mono text-[11px] tracking-[0.12em] uppercase"
                    :style="{ color: MUTED[p.mode] }"
                    >{{ p.label }} preview</span
                >
                <p class="m-0">
                    [speech]
                    <span :style="{ color: p.colour ?? TEXT[p.mode] }"
                        >“We should not be here,”
                        {{ name || 'they' }} said.</span
                    >
                </p>
                <p class="m-0">
                    [text]
                    <span
                        class="font-mono text-[0.92em]"
                        :style="{ color: p.colour ?? TEXT[p.mode] }"
                        >meet me at the metro. 23:00</span
                    >
                </p>
                <div
                    class="rounded border border-[#1f3d1f] bg-[#050805] px-3 py-2 font-mono text-[0.9em] text-[#39ff6a]"
                >
                    <div class="font-semibold">
                        &gt;
                        <span :style="{ color: mainHex ?? '#39ff6a' }">{{
                            name || 'handle'
                        }}</span>
                    </div>
                    <div>[scroll] signal lost near Kitay-gorod</div>
                </div>
            </div>
        </div>
    </div>
</template>
