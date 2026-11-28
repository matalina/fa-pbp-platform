<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import InputError from '@/components/InputError.vue';
import TimezoneSelect from '@/components/TimezoneSelect.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

defineProps<{
    settings: {
        game_year: number;
        appearance: 'dark' | 'light' | 'system';
        timezone: string;
        unsplash_enabled: boolean;
        current_events_forum: number;
    };
    forums: { id: number; name: string }[];
    unsplashHasKey: boolean;
    yearRange: [number, number];
    timezones: Record<string, string[]>;
}>();

const modes = [
    { value: 'dark', label: 'Dark' },
    { value: 'light', label: 'Light' },
    { value: 'system', label: "Match the visitor's device" },
] as const;
</script>

<template>
    <PageHead title="Site settings" />

    <div class="flex max-w-xl flex-col gap-6">
        <div>
            <p class="fa-kicker">Admin</p>
            <h1
                class="font-display text-[44px] leading-none font-bold tracking-[0.03em] uppercase"
            >
                Site settings
            </h1>
        </div>

        <Form
            action="/admin/settings"
            method="put"
            class="flex flex-col gap-6 rounded border border-line bg-surface p-5 sm:p-8"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="game_year">In-game year</Label>
                <input
                    id="game_year"
                    name="game_year"
                    type="number"
                    inputmode="numeric"
                    required
                    :min="yearRange[0]"
                    :max="yearRange[1]"
                    :value="settings.game_year"
                    aria-describedby="game-year-help"
                    class="min-h-11 w-40 rounded border border-line bg-ground px-3 font-mono text-ink"
                />
                <p id="game-year-help" class="text-sm text-subtle">
                    The year the story is in, shown on the home page and in the
                    footer. Change it when the story moves on.
                </p>
                <InputError :message="errors.game_year" />
            </div>

            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-semibold">
                    Default light or dark mode
                </legend>
                <label
                    v-for="mode in modes"
                    :key="mode.value"
                    class="flex min-h-11 cursor-pointer items-center gap-3 rounded border border-line bg-ground px-4 has-checked:border-link"
                >
                    <input
                        type="radio"
                        name="appearance"
                        :value="mode.value"
                        :checked="settings.appearance === mode.value"
                        class="size-4 accent-[var(--fa-action)]"
                    />
                    <span>{{ mode.label }}</span>
                </label>
                <p class="text-sm text-subtle">
                    For visitors and members who haven't picked their own.
                </p>
                <InputError :message="errors.appearance" />
            </fieldset>

            <div class="grid gap-2">
                <Label for="timezone">Default time zone</Label>
                <TimezoneSelect
                    id="timezone"
                    name="timezone"
                    :zones="timezones"
                    :model-value="settings.timezone"
                />
                <p class="text-sm text-subtle">
                    For visitors and members who haven't set their own.
                </p>
                <InputError :message="errors.timezone" />
            </div>

            <div class="grid gap-2">
                <Label for="current_events_forum">Current Events forum</Label>
                <select
                    id="current_events_forum"
                    name="current_events_forum"
                    aria-describedby="current-events-help"
                    class="min-h-11 w-full rounded border border-line bg-ground px-3 text-ink"
                >
                    <option
                        v-for="forum in forums"
                        :key="forum.id"
                        :value="forum.id"
                        :selected="forum.id === settings.current_events_forum"
                    >
                        {{ forum.name }}
                    </option>
                </select>
                <p id="current-events-help" class="text-sm text-subtle">
                    Its newest threads are the home page’s In Game Current
                    Events.
                </p>
                <InputError :message="errors.current_events_forum" />
            </div>

            <div class="grid gap-2">
                <input type="hidden" name="unsplash_enabled" value="0" />
                <label
                    class="flex min-h-11 items-center gap-3 text-sm font-semibold"
                >
                    <input
                        type="checkbox"
                        name="unsplash_enabled"
                        value="1"
                        :checked="settings.unsplash_enabled"
                        :disabled="!unsplashHasKey"
                        class="size-4"
                    />
                    Unsplash photos in the image picker
                </label>
                <p class="text-sm text-subtle">
                    {{
                        unsplashHasKey
                            ? 'Editors can search Unsplash’s free photos. They load from Unsplash’s servers, with a credit.'
                            : 'Needs an Unsplash app key (UNSPLASH_ACCESS_KEY) in the server’s private settings first.'
                    }}
                </p>
            </div>

            <div>
                <Button type="submit" class="min-h-11" :disabled="processing"
                    >Save settings</Button
                >
            </div>
        </Form>
    </div>
</template>
