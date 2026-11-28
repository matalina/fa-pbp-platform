<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AvatarPicker from '@/components/characters/AvatarPicker.vue';
import SpeechColours from '@/components/characters/SpeechColours.vue';
import PostEditor from '@/components/editor/PostEditor.vue';
import PageHead from '@/components/PageHead.vue';
import type {
    CharacterStatus,
    ClaimedGod,
    ListOption,
    ProfileForm,
} from '@/types/characters';
import { STATUS_LABELS } from '@/types/characters';

const props = defineProps<{
    character: {
        id: number;
        name: string;
        url: string;
        status: CharacterStatus;
        isShared: boolean;
    } | null;
    form: ProfileForm;
    lists: {
        talents: ListOption[];
        loyalties: ListOption[];
        levels: { value: string; label: string }[];
    };
    claimedGods: ClaimedGod[];
    limits: { signature: number };
}>();

const page = usePage();
const canUpload = computed(
    () => page.props.auth.user?.approval_status === 'approved',
);

const form = useForm<ProfileForm>(
    // A plain copy: props are reactive proxies, which structuredClone refuses.
    JSON.parse(JSON.stringify(props.form)) as ProfileForm,
);
const errors = computed(() => form.errors as Record<string, string>);

const fullName = computed(() => `${form.first_name} ${form.last_name}`.trim());
const initials = computed(
    () =>
        fullName.value
            .split(/\s+/)
            .slice(0, 2)
            .map((w) => w.charAt(0).toUpperCase())
            .join('') || '?',
);

function godKey(god: string, pantheon: string): string {
    const tidy = (v: string) => v.trim().replace(/\s+/g, ' ');

    return `${tidy(god)}|${tidy(pantheon)}`.toLowerCase();
}

function claimedBy(god: { god: string; pantheon: string }): ClaimedGod[] {
    if (!god.god.trim()) {
        return [];
    }

    const key = godKey(god.god, god.pantheon);

    return props.claimedGods.filter((c) => c.key === key);
}

function loyaltyIndex(id: number): number {
    return form.loyalties.findIndex((l) => l.id === id);
}

function toggleLoyalty(id: number, on: boolean): void {
    const i = loyaltyIndex(id);

    if (on && i === -1) {
        form.loyalties.push({ id, detail: '' });
    } else if (!on && i !== -1) {
        form.loyalties.splice(i, 1);
    }
}

function save(): void {
    const options = { preserveScroll: true };

    if (props.character) {
        form.put(`/characters/${props.character.id}`, options);
    } else {
        form.post('/characters', options);
    }
}

function submit(): void {
    if (!props.character) {
        return;
    }

    // Save first, then send it to the queue.
    form.put(`/characters/${props.character.id}`, {
        preserveScroll: true,
        onSuccess: () =>
            router.post(`/characters/${props.character!.id}/submit`),
    });
}

function discard(): void {
    if (
        props.character &&
        window.confirm(`Delete the draft of ${props.character.name}?`)
    ) {
        router.delete(`/characters/${props.character.id}`);
    }
}

const canSubmit = computed(
    () =>
        props.character !== null &&
        ['draft', 'rejected'].includes(props.character.status),
);

const input =
    'min-h-11 w-full rounded border border-line bg-ground px-3 text-ink';
const area =
    'w-full rounded border border-line bg-ground p-3 text-[15px] leading-relaxed text-ink';
const labelClass = 'text-[13px] font-semibold text-subtle';
const fieldsetClass =
    'flex min-w-0 flex-col gap-4 rounded border border-line bg-surface p-4 sm:p-6';
const legendClass =
    'px-1 font-display text-lg font-semibold tracking-[0.12em] text-subtle uppercase';
const small =
    'min-h-10 rounded px-3 text-[13px] font-semibold text-link hover:text-link-hover';
</script>

<template>
    <PageHead :title="character ? `Edit ${character.name}` : 'New character'" />

    <form class="flex flex-col gap-6" novalidate @submit.prevent="save">
        <div class="flex flex-col gap-2">
            <p class="fa-kicker">
                {{
                    character
                        ? STATUS_LABELS[character.status]
                        : 'Character application'
                }}
            </p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                {{ character ? character.name : 'New character' }}
            </h1>
            <p class="m-0 max-w-[70ch] text-subtle">
                This profile is the application. Save it as a draft as often as
                you like; submit it when it’s ready and staff will approve it or
                send it back with notes. Only the name is required.
                <Link v-if="character" :href="character.url"
                    >View the profile</Link
                >
            </p>
        </div>

        <fieldset :class="fieldsetClass">
            <legend :class="legendClass">Name</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="flex flex-col gap-1.5">
                    <label for="first_name" :class="labelClass"
                        >First name</label
                    >
                    <input
                        id="first_name"
                        v-model="form.first_name"
                        required
                        maxlength="60"
                        autocomplete="off"
                        :aria-invalid="errors.first_name ? 'true' : undefined"
                        aria-describedby="name-help"
                        :class="input"
                    />
                    <p
                        v-if="errors.first_name"
                        class="m-0 text-sm text-destructive"
                    >
                        {{ errors.first_name }}
                    </p>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="last_name" :class="labelClass">Last name</label>
                    <input
                        id="last_name"
                        v-model="form.last_name"
                        maxlength="60"
                        autocomplete="off"
                        :class="input"
                    />
                </div>
            </div>
            <p id="name-help" class="m-0 text-[13px] text-subtle">
                The full name must be unique; sharing a first or last name is
                fine.
            </p>
        </fieldset>

        <fieldset :class="fieldsetClass">
            <legend :class="legendClass">Basics</legend>
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="flex flex-col gap-1.5">
                    <label for="age" :class="labelClass">Age</label>
                    <input
                        id="age"
                        v-model="form.age"
                        maxlength="60"
                        :class="input"
                    />
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="origin" :class="labelClass">Origin</label>
                    <input
                        id="origin"
                        v-model="form.origin"
                        maxlength="120"
                        :class="input"
                    />
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="occupation" :class="labelClass"
                        >Occupation</label
                    >
                    <input
                        id="occupation"
                        v-model="form.occupation"
                        maxlength="120"
                        :class="input"
                    />
                </div>
            </div>
            <div
                role="radiogroup"
                aria-labelledby="life-label"
                class="flex flex-wrap items-center gap-4"
            >
                <span id="life-label" :class="labelClass">Status</span>
                <label class="flex min-h-11 items-center gap-2">
                    <input
                        v-model="form.is_deceased"
                        type="radio"
                        name="is_deceased"
                        :value="false"
                        class="size-5"
                    />
                    Alive
                </label>
                <label class="flex min-h-11 items-center gap-2">
                    <input
                        v-model="form.is_deceased"
                        type="radio"
                        name="is_deceased"
                        :value="true"
                        class="size-5"
                    />
                    Deceased
                </label>
            </div>
        </fieldset>

        <fieldset :class="fieldsetClass">
            <legend :class="legendClass">Description</legend>
            <div class="flex flex-col gap-1.5">
                <label for="physical" :class="labelClass"
                    >Physical description</label
                >
                <textarea
                    id="physical"
                    v-model="form.physical_description"
                    rows="5"
                    :class="area"
                />
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="psychological" :class="labelClass"
                    >Psychological description</label
                >
                <textarea
                    id="psychological"
                    v-model="form.psychological_description"
                    rows="5"
                    :class="area"
                />
            </div>
        </fieldset>

        <fieldset :class="fieldsetClass">
            <legend :class="legendClass">Powers and talents</legend>
            <div class="flex flex-col gap-1.5">
                <label for="powers" :class="labelClass"
                    >Powers and supernatural abilities</label
                >
                <textarea
                    id="powers"
                    v-model="form.powers"
                    rows="5"
                    :class="area"
                />
            </div>
            <fieldset class="flex flex-col gap-2">
                <legend :class="labelClass">Talents and abilities</legend>
                <div class="flex flex-wrap gap-2">
                    <label
                        v-for="talent in lists.talents"
                        :key="talent.id"
                        class="flex min-h-11 cursor-pointer items-center gap-2 rounded border border-line px-3 has-[:checked]:border-brand has-[:checked]:bg-chip"
                    >
                        <input
                            v-model="form.talents"
                            type="checkbox"
                            :value="talent.id"
                            class="size-4"
                        />
                        {{ talent.name }}
                    </label>
                </div>
            </fieldset>
            <div class="flex flex-col gap-1.5">
                <label for="talents_other" :class="labelClass"
                    >Other talents, not on the list</label
                >
                <input
                    id="talents_other"
                    v-model="form.talents_other"
                    maxlength="500"
                    placeholder="For example: Ta'veren, Earth Singing"
                    aria-describedby="talents-other-help"
                    :class="input"
                />
                <p id="talents-other-help" class="m-0 text-[13px] text-subtle">
                    Separate them with commas.
                </p>
            </div>
        </fieldset>

        <fieldset v-if="form.secrets !== undefined" :class="fieldsetClass">
            <legend :class="legendClass">Secrets</legend>
            <div class="flex flex-col gap-1.5">
                <label for="secrets" :class="labelClass"
                    >What only you should know</label
                >
                <textarea
                    id="secrets"
                    v-model="form.secrets"
                    rows="5"
                    aria-describedby="secrets-help"
                    :class="area"
                />
                <p id="secrets-help" class="m-0 text-[13px] text-subtle">
                    Only you can see this: not other members, not visitors, not
                    staff. It isn’t part of the application and isn’t kept in
                    the edit history.
                </p>
            </div>
        </fieldset>

        <fieldset :class="fieldsetClass">
            <legend :class="legendClass">Loyalty</legend>
            <ul class="m-0 flex list-none flex-col gap-2 p-0">
                <li
                    v-for="loyalty in lists.loyalties"
                    :key="loyalty.id"
                    class="flex flex-wrap items-center gap-x-4 gap-y-2"
                >
                    <label
                        class="flex min-h-11 min-w-40 cursor-pointer items-center gap-2"
                    >
                        <input
                            type="checkbox"
                            class="size-4"
                            :checked="loyaltyIndex(loyalty.id) !== -1"
                            @change="
                                toggleLoyalty(
                                    loyalty.id,
                                    ($event.target as HTMLInputElement).checked,
                                )
                            "
                        />
                        {{ loyalty.name }}
                    </label>
                    <template v-if="loyaltyIndex(loyalty.id) !== -1">
                        <label :for="`loyalty-${loyalty.id}`" class="sr-only"
                            >Detail for {{ loyalty.name }}</label
                        >
                        <input
                            :id="`loyalty-${loyalty.id}`"
                            v-model="
                                form.loyalties[loyaltyIndex(loyalty.id)].detail
                            "
                            maxlength="80"
                            placeholder="Detail, e.g. police (optional)"
                            class="min-h-11 min-w-0 flex-1 rounded border border-line bg-ground px-3 text-ink sm:max-w-80"
                        />
                    </template>
                </li>
            </ul>
        </fieldset>

        <fieldset :class="fieldsetClass">
            <legend :class="legendClass">Reborn</legend>
            <label class="flex min-h-11 items-center gap-2">
                <input
                    v-model="form.is_reborn"
                    type="checkbox"
                    class="size-5"
                />
                This character is a reborn god
            </label>
            <template v-if="form.is_reborn">
                <div
                    v-for="(god, i) in form.gods"
                    :key="i"
                    class="flex flex-col gap-2 rounded border border-line p-3"
                >
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="flex min-w-40 flex-1 flex-col gap-1.5">
                            <label :for="`god-${i}`" :class="labelClass"
                                >God</label
                            >
                            <input
                                :id="`god-${i}`"
                                v-model="god.god"
                                maxlength="80"
                                placeholder="Hades"
                                :aria-describedby="`god-${i}-claim`"
                                :class="input"
                            />
                        </div>
                        <div class="flex min-w-40 flex-1 flex-col gap-1.5">
                            <label :for="`pantheon-${i}`" :class="labelClass"
                                >Pantheon</label
                            >
                            <input
                                :id="`pantheon-${i}`"
                                v-model="god.pantheon"
                                maxlength="80"
                                placeholder="Greek"
                                :class="input"
                            />
                        </div>
                        <button
                            type="button"
                            :class="small"
                            @click="form.gods.splice(i, 1)"
                        >
                            Remove
                        </button>
                    </div>
                    <p
                        :id="`god-${i}-claim`"
                        aria-live="polite"
                        class="m-0 text-sm"
                    >
                        <span
                            v-if="claimedBy(god).length"
                            class="rounded-xs bg-amber-bg px-2 py-1 text-amber-ink"
                            >Already claimed by
                            {{
                                claimedBy(god)
                                    .map((c) => c.character)
                                    .join(', ')
                            }}. Check with staff before taking the same
                            god.</span
                        >
                    </p>
                </div>
                <div>
                    <button
                        type="button"
                        class="min-h-11 rounded border border-line bg-surface px-4 text-sm font-semibold"
                        @click="form.gods.push({ god: '', pantheon: '' })"
                    >
                        Add a god
                    </button>
                </div>
            </template>

            <fieldset class="flex flex-col gap-2">
                <legend :class="labelClass">Other lives</legend>
                <div
                    v-for="(life, i) in form.other_lives"
                    :key="i"
                    class="flex flex-wrap items-end gap-3"
                >
                    <div class="flex min-w-40 flex-1 flex-col gap-1.5">
                        <label :for="`life-${i}`" :class="labelClass"
                            >Name</label
                        >
                        <input
                            :id="`life-${i}`"
                            v-model="life.name"
                            maxlength="120"
                            :class="input"
                        />
                    </div>
                    <div class="flex w-40 flex-col gap-1.5">
                        <label :for="`life-age-${i}`" :class="labelClass"
                            >Age</label
                        >
                        <input
                            :id="`life-age-${i}`"
                            v-model="life.age_label"
                            maxlength="40"
                            placeholder="2nd Age"
                            :class="input"
                        />
                    </div>
                    <button
                        type="button"
                        :class="small"
                        @click="form.other_lives.splice(i, 1)"
                    >
                        Remove
                    </button>
                </div>
                <div>
                    <button
                        type="button"
                        class="min-h-11 rounded border border-line bg-surface px-4 text-sm font-semibold"
                        @click="
                            form.other_lives.push({ name: '', age_label: '' })
                        "
                    >
                        Add a life
                    </button>
                </div>
            </fieldset>
        </fieldset>

        <fieldset :class="fieldsetClass">
            <legend :class="legendClass">Channeler</legend>
            <label class="flex min-h-11 items-center gap-2">
                <input
                    v-model="form.is_channeler"
                    type="checkbox"
                    class="size-5"
                />
                This character can channel
            </label>
            <div v-if="form.is_channeler" class="grid gap-4 sm:grid-cols-3">
                <div class="flex flex-col gap-1.5">
                    <label for="current_strength" :class="labelClass"
                        >Current strength</label
                    >
                    <input
                        id="current_strength"
                        v-model.number="form.current_strength"
                        type="number"
                        min="0"
                        max="999"
                        inputmode="numeric"
                        :class="input"
                    />
                    <p
                        v-if="errors.current_strength"
                        class="m-0 text-sm text-destructive"
                    >
                        {{ errors.current_strength }}
                    </p>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="potential_strength" :class="labelClass"
                        >Potential strength</label
                    >
                    <input
                        id="potential_strength"
                        v-model.number="form.potential_strength"
                        type="number"
                        min="0"
                        max="999"
                        inputmode="numeric"
                        :class="input"
                    />
                    <p
                        v-if="errors.potential_strength"
                        class="m-0 text-sm text-destructive"
                    >
                        {{ errors.potential_strength }}
                    </p>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="channeler_level" :class="labelClass"
                        >Experience level</label
                    >
                    <select
                        id="channeler_level"
                        v-model="form.channeler_level"
                        :class="input"
                    >
                        <option :value="null">Not set</option>
                        <option
                            v-for="level in lists.levels"
                            :key="level.value"
                            :value="level.value"
                        >
                            {{ level.label }}
                        </option>
                    </select>
                </div>
            </div>
        </fieldset>

        <fieldset :class="fieldsetClass">
            <legend :class="legendClass">Avatar and signature</legend>
            <AvatarPicker
                id="avatar"
                v-model="form.avatar"
                :initials="initials"
                :can-upload="canUpload"
                :error="errors.avatar"
            />
            <PostEditor
                id="signature"
                v-model="form.signature"
                label="Signature"
                flavour="mybb"
                :rows="4"
                :poster="{
                    name: fullName,
                    colours: {
                        id: character?.id ?? 0,
                        name: fullName,
                        light: form.speech_color_light,
                        dark: form.speech_color_dark,
                    },
                }"
                :error="errors.signature"
            />
            <p class="-mt-2 text-[13px] text-subtle">
                Up to {{ limits.signature.toLocaleString() }} characters, shown
                under this character’s posts.
            </p>
        </fieldset>

        <fieldset :class="fieldsetClass">
            <legend :class="legendClass">Speech colours</legend>
            <p class="m-0 text-[13px] text-subtle">
                Used by [speech], [text], [letter] and [scroll] in posts written
                as this character. One colour works for both modes; add a
                light-mode one only if it’s hard to read on light backgrounds.
            </p>
            <SpeechColours
                id="speech"
                v-model:light="form.speech_color_light"
                v-model:dark="form.speech_color_dark"
                :name="fullName"
                :errors="{
                    light: errors.speech_color_light,
                    dark: errors.speech_color_dark,
                }"
            />
        </fieldset>

        <fieldset :class="fieldsetClass">
            <legend :class="legendClass">Biography</legend>
            <p class="m-0 text-subtle">
                The free-form bio page (written like a wiki page, with images
                and columns) arrives with the wiki. Until then, the profile
                links your character’s bio thread.
            </p>
        </fieldset>

        <div
            v-if="Object.keys(errors).length"
            role="alert"
            class="rounded border border-destructive p-4 text-sm text-destructive"
        >
            Some fields need attention: {{ Object.values(errors).join(' ') }}
        </div>

        <div
            class="sticky bottom-0 z-10 -mx-4 flex flex-wrap gap-3 border-t border-line bg-ground/95 px-4 py-3 sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:p-0"
        >
            <button
                type="submit"
                :disabled="form.processing"
                class="min-h-11 rounded border border-line bg-surface px-5 font-semibold text-ink"
            >
                {{
                    character &&
                    !['draft', 'rejected'].includes(character.status)
                        ? 'Save changes'
                        : 'Save draft'
                }}
            </button>
            <button
                v-if="canSubmit"
                type="button"
                :disabled="form.processing || !canUpload"
                class="min-h-11 rounded bg-action px-5 font-semibold text-white disabled:opacity-60"
                @click="submit"
            >
                Submit for approval
            </button>
            <button
                v-if="character?.status === 'draft'"
                type="button"
                :class="small"
                @click="discard"
            >
                Delete draft
            </button>
            <p
                v-if="canSubmit && !canUpload"
                class="m-0 self-center text-[13px] text-subtle"
            >
                You can submit once staff approve your account.
            </p>
        </div>
    </form>
</template>
