<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import SpeechColours from '@/components/characters/SpeechColours.vue';
import PageHead from '@/components/PageHead.vue';
import TimezoneSelect from '@/components/TimezoneSelect.vue';

type WelcomeCharacter = {
    id: number;
    name: string;
    formerName: string | null;
    url: string;
    status: string;
    avatar: string | null;
    initials: string;
    light: string | null;
    dark: string | null;
    missing: string[];
};

const props = defineProps<{
    required: { done: boolean; hasBirthdate: boolean; minimumAge: number };
    account: { name: string; renamed: boolean };
    characters: WelcomeCharacter[];
    requests: {
        id: number;
        name: string;
        status: string;
        note: string | null;
    }[];
    settings: {
        timezone: string | null;
        appearance: string | null;
        subscribeOnPost: boolean;
    };
    timezones: Record<string, string[]>;
    siteTimezone: string;
    siteAppearance: string;
    welcomed: boolean;
    links: { rules: string; terms: string };
}>();

const steps = [
    { key: 'required', title: 'Birthdate and the rules', required: true },
    { key: 'name', title: 'Your account name' },
    { key: 'characters', title: 'Check your characters' },
    { key: 'colours', title: 'Speech colours' },
    { key: 'google', title: 'Sign in with Google' },
    { key: 'settings', title: 'Your settings' },
    { key: 'fields', title: 'Anything else new' },
] as const;

const step = ref(props.required.done ? 1 : 0);
const heading = ref<HTMLElement | null>(null);

async function go(to: number): Promise<void> {
    step.value = Math.max(0, Math.min(steps.length - 1, to));
    await nextTick();
    heading.value?.focus();
}

// 1. Required
const requiredForm = useForm({ birthdate: '', rules: false, terms: false });
function saveRequired(): void {
    requiredForm.post('/welcome/required', {
        preserveScroll: true,
        onSuccess: () => go(1),
    });
}

// 2. Account name
const nameForm = useForm({ name: props.account.name });
function saveName(): void {
    if (nameForm.name.trim() === props.account.name) {
        void go(2);

        return;
    }

    nameForm.post('/welcome/name', {
        preserveScroll: true,
        onSuccess: () => go(2),
    });
}

// 3. Characters
const claimForm = useForm({ claim_name: '', claim_password: '' });
function claim(): void {
    claimForm.post('/welcome/claim', {
        preserveScroll: true,
        onSuccess: () => claimForm.reset(),
    });
}
const asking = ref(false);
const requestForm = useForm({ character_name: '', note: '' });
function askStaff(): void {
    requestForm.post('/welcome/claim-request', {
        preserveScroll: true,
        onSuccess: () => {
            requestForm.reset();
            asking.value = false;
        },
    });
}

// 4. Colours
const colours = reactive<
    Record<number, { light: string | null; dark: string | null }>
>(
    Object.fromEntries(
        props.characters.map((c) => [c.id, { light: c.light, dark: c.dark }]),
    ),
);
const colourErrors = reactive<
    Record<number, { light?: string; dark?: string }>
>({});
const saved = reactive<Record<number, boolean>>({});
watch(
    () => props.characters,
    (list) =>
        list.forEach(
            (c) => (colours[c.id] ??= { light: c.light, dark: c.dark }),
        ),
);
function saveColours(c: WelcomeCharacter): void {
    delete colourErrors[c.id];
    router.post(
        `/welcome/colours/${c.id}`,
        {
            speech_color_light: colours[c.id].light,
            speech_color_dark: colours[c.id].dark,
        },
        {
            preserveScroll: true,
            onSuccess: () => (saved[c.id] = true),
            onError: (e) =>
                (colourErrors[c.id] = {
                    light: e.speech_color_light,
                    dark: e.speech_color_dark,
                }),
        },
    );
}
const playing = computed(() =>
    props.characters.filter(
        (c) => c.status === 'approved' || c.status === 'retired',
    ),
);

// 6. Settings
const settingsForm = useForm({
    timezone: props.settings.timezone ?? '',
    appearance: props.settings.appearance ?? '',
    subscribe_on_post: props.settings.subscribeOnPost,
});
function saveSettings(): void {
    settingsForm
        .transform((d) => ({
            ...d,
            timezone: d.timezone || null,
            appearance: d.appearance || null,
        }))
        .post('/welcome/settings', {
            preserveScroll: true,
            onSuccess: () => go(6),
        });
}

// 7. Missing fields
const missing = computed(() =>
    props.characters.filter((c) => c.missing.length),
);

function finish(): void {
    router.post('/welcome/finish');
}

const input =
    'min-h-11 w-full rounded border border-line bg-ground px-3 text-ink';
const labelClass = 'text-[13px] font-semibold text-subtle';
const primary =
    'min-h-11 rounded bg-action px-5 font-semibold text-white disabled:opacity-60';
const secondary =
    'min-h-11 rounded border border-line bg-surface px-4 font-semibold text-ink';
const quiet =
    'min-h-11 rounded px-3 font-semibold text-link hover:text-link-hover';
</script>

<template>
    <PageHead title="Welcome back" />

    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-2">
            <p class="fa-kicker">The First Age has moved</p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                Welcome back
            </h1>
            <p class="m-0 max-w-[70ch] text-subtle">
                The forums, characters and wiki now live on one site with one
                login. The old forum never knew a few things the new one needs,
                so here are a few short steps. Only the first is required; skip
                anything else and finish it later from Settings.
            </p>
        </div>

        <div class="flex flex-wrap items-start gap-6">
            <nav aria-label="Steps" class="w-full md:w-60 md:flex-none">
                <ol
                    class="m-0 flex list-none gap-1 overflow-x-auto p-0 md:flex-col"
                >
                    <li v-for="(s, i) in steps" :key="s.key" class="flex-none">
                        <button
                            type="button"
                            :aria-current="step === i ? 'step' : undefined"
                            :disabled="i > 0 && !required.done"
                            :class="[
                                'flex min-h-11 w-full items-center gap-2 rounded px-3 text-left text-sm font-semibold whitespace-nowrap disabled:opacity-50',
                                step === i
                                    ? 'bg-chip text-ink'
                                    : 'text-subtle hover:bg-chip/60',
                            ]"
                            @click="go(i)"
                        >
                            <span class="font-mono text-xs">{{ i + 1 }}</span>
                            {{ s.title }}
                            <span
                                v-if="'required' in s"
                                class="text-xs font-normal"
                                >(required)</span
                            >
                        </button>
                    </li>
                </ol>
            </nav>

            <section
                class="flex min-w-0 flex-[999_1_420px] flex-col gap-5 rounded border border-line bg-surface p-5 sm:p-6"
                aria-labelledby="step-heading"
            >
                <h2
                    id="step-heading"
                    ref="heading"
                    tabindex="-1"
                    class="fa-heading m-0 text-[26px] focus:outline-none"
                >
                    {{ steps[step].title }}
                </h2>
                <p class="-mt-3 mb-0 font-mono text-xs text-subtle">
                    Step {{ step + 1 }} of {{ steps.length }}
                </p>

                <!-- 1. Required -->
                <form
                    v-if="step === 0"
                    class="flex flex-col gap-4"
                    @submit.prevent="saveRequired"
                >
                    <template v-if="required.done">
                        <p class="m-0">
                            Done: thank you. You’re all set to carry on.
                        </p>
                    </template>
                    <template v-else>
                        <div
                            v-if="!required.hasBirthdate"
                            class="flex flex-col gap-1.5 sm:max-w-xs"
                        >
                            <label for="birthdate" :class="labelClass"
                                >Your birthdate</label
                            >
                            <input
                                id="birthdate"
                                v-model="requiredForm.birthdate"
                                type="date"
                                required
                                autocomplete="bday"
                                aria-describedby="birthdate-help"
                                :class="input"
                            />
                            <p
                                id="birthdate-help"
                                class="m-0 text-[13px] text-subtle"
                            >
                                Private: only staff can see it. Until it’s here,
                                threads and posts marked NSFW stay hidden for
                                you. Members must be
                                {{ required.minimumAge }} or older.
                            </p>
                            <p
                                v-if="requiredForm.errors.birthdate"
                                role="alert"
                                class="m-0 text-sm text-destructive"
                            >
                                {{ requiredForm.errors.birthdate }}
                            </p>
                        </div>
                        <label class="flex min-h-11 items-start gap-3">
                            <input
                                v-model="requiredForm.rules"
                                type="checkbox"
                                class="mt-1 size-5"
                            />
                            <span
                                >I have read
                                <a :href="links.rules" target="_blank"
                                    >the rules</a
                                >.</span
                            >
                        </label>
                        <p
                            v-if="requiredForm.errors.rules"
                            role="alert"
                            class="-mt-3 mb-0 text-sm text-destructive"
                        >
                            {{ requiredForm.errors.rules }}
                        </p>
                        <label class="flex min-h-11 items-start gap-3">
                            <input
                                v-model="requiredForm.terms"
                                type="checkbox"
                                class="mt-1 size-5"
                            />
                            <span
                                >I agree to
                                <a :href="links.terms" target="_blank"
                                    >the Terms of Service</a
                                >.</span
                            >
                        </label>
                        <p
                            v-if="requiredForm.errors.terms"
                            role="alert"
                            class="-mt-3 mb-0 text-sm text-destructive"
                        >
                            {{ requiredForm.errors.terms }}
                        </p>
                    </template>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-if="!required.done"
                            type="submit"
                            :disabled="requiredForm.processing"
                            :class="primary"
                        >
                            Save and continue
                        </button>
                        <button
                            v-else
                            type="button"
                            :class="primary"
                            @click="go(1)"
                        >
                            Continue
                        </button>
                    </div>
                </form>

                <!-- 2. Account name -->
                <form
                    v-else-if="step === 1"
                    class="flex flex-col gap-4"
                    @submit.prevent="saveName"
                >
                    <p class="m-0">
                        Your account is you, not any one character: its name
                        shows on posts you make out of character, on messages
                        and on your account page. Keep the suggested one or pick
                        your own.
                    </p>
                    <div class="flex flex-col gap-1.5 sm:max-w-sm">
                        <label for="account-name" :class="labelClass"
                            >Account name</label
                        >
                        <input
                            id="account-name"
                            v-model="nameForm.name"
                            maxlength="30"
                            autocomplete="nickname"
                            aria-describedby="account-name-help"
                            :class="input"
                        />
                        <p
                            id="account-name-help"
                            class="m-0 text-[13px] text-subtle"
                        >
                            After this you can change it once a month from
                            Settings.
                        </p>
                        <p
                            v-if="nameForm.errors.name"
                            role="alert"
                            class="m-0 text-sm text-destructive"
                        >
                            {{ nameForm.errors.name }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="submit"
                            :disabled="nameForm.processing"
                            :class="primary"
                        >
                            Save and continue
                        </button>
                        <button type="button" :class="quiet" @click="go(2)">
                            Skip
                        </button>
                    </div>
                </form>

                <!-- 3. Characters -->
                <div v-else-if="step === 2" class="flex flex-col gap-5">
                    <p class="m-0">Every character now on your login:</p>
                    <ul class="m-0 grid list-none gap-2 p-0 sm:grid-cols-2">
                        <li
                            v-for="c in characters"
                            :key="c.id"
                            class="flex items-center gap-3 rounded border border-line p-2"
                        >
                            <img
                                v-if="c.avatar"
                                :src="c.avatar"
                                alt=""
                                class="aspect-[2/3] w-9 flex-none rounded bg-chip object-contain"
                            />
                            <span
                                v-else
                                aria-hidden="true"
                                class="flex aspect-[2/3] w-9 flex-none items-center justify-center rounded bg-brand font-display text-sm font-bold text-white"
                                >{{ c.initials }}</span
                            >
                            <span class="min-w-0">
                                <Link :href="c.url" class="font-semibold">{{
                                    c.name
                                }}</Link>
                                <span
                                    v-if="c.formerName"
                                    class="block text-xs text-subtle"
                                    >was {{ c.formerName }} on the old
                                    forum</span
                                >
                            </span>
                        </li>
                    </ul>
                    <p v-if="characters.length === 0" class="m-0 text-subtle">
                        None yet.
                    </p>

                    <form
                        class="flex flex-col gap-3 rounded border border-line p-4"
                        @submit.prevent="claim"
                    >
                        <h3 class="m-0 text-base font-semibold">
                            Is one missing?
                        </h3>
                        <p class="m-0 text-[15px] text-subtle">
                            If you played a character on an old account that was
                            never linked to the others, enter that account’s
                            name and password. The character, its posts and its
                            subscriptions move onto your login.
                        </p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="flex flex-col gap-1.5">
                                <label for="claim-name" :class="labelClass"
                                    >Old account name</label
                                >
                                <input
                                    id="claim-name"
                                    v-model="claimForm.claim_name"
                                    autocomplete="off"
                                    :class="input"
                                />
                            </div>
                            <div class="flex flex-col gap-1.5">
                                <label for="claim-password" :class="labelClass"
                                    >Its password</label
                                >
                                <input
                                    id="claim-password"
                                    v-model="claimForm.claim_password"
                                    type="password"
                                    autocomplete="off"
                                    :class="input"
                                />
                            </div>
                        </div>
                        <p
                            v-if="
                                claimForm.errors.claim_name ||
                                claimForm.errors.claim_password
                            "
                            role="alert"
                            class="m-0 text-sm text-destructive"
                        >
                            {{
                                claimForm.errors.claim_name ??
                                claimForm.errors.claim_password
                            }}
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="submit"
                                :disabled="claimForm.processing"
                                :class="secondary"
                            >
                                Add this character
                            </button>
                            <button
                                type="button"
                                :class="quiet"
                                :aria-expanded="asking ? 'true' : 'false'"
                                @click="asking = !asking"
                            >
                                I’ve lost that password
                            </button>
                        </div>
                    </form>

                    <form
                        v-if="asking"
                        class="flex flex-col gap-3 rounded border border-line p-4"
                        @submit.prevent="askStaff"
                    >
                        <h3 class="m-0 text-base font-semibold">
                            Ask staff to move it
                        </h3>
                        <div class="flex flex-col gap-1.5 sm:max-w-sm">
                            <label for="request-name" :class="labelClass"
                                >The character’s name</label
                            >
                            <input
                                id="request-name"
                                v-model="requestForm.character_name"
                                :class="input"
                            />
                            <p
                                v-if="requestForm.errors.character_name"
                                role="alert"
                                class="m-0 text-sm text-destructive"
                            >
                                {{ requestForm.errors.character_name }}
                            </p>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="request-note" :class="labelClass"
                                >Anything that helps staff check
                                (optional)</label
                            >
                            <textarea
                                id="request-note"
                                v-model="requestForm.note"
                                rows="3"
                                maxlength="2000"
                                class="rounded border border-line bg-ground p-3 text-ink"
                            />
                        </div>
                        <div>
                            <button
                                type="submit"
                                :disabled="requestForm.processing"
                                :class="secondary"
                            >
                                Send to staff
                            </button>
                        </div>
                    </form>

                    <ul
                        v-if="requests.length"
                        class="m-0 flex list-none flex-col gap-1 p-0 text-sm"
                    >
                        <li v-for="r in requests" :key="r.id">
                            Asked staff for {{ r.name }}:
                            <strong>{{
                                r.status === 'pending'
                                    ? 'waiting'
                                    : r.status === 'done'
                                      ? 'moved'
                                      : 'not moved'
                            }}</strong>
                            <template v-if="r.note"> ({{ r.note }})</template>
                        </li>
                    </ul>

                    <div class="flex flex-wrap gap-2">
                        <button type="button" :class="primary" @click="go(3)">
                            Continue
                        </button>
                    </div>
                </div>

                <!-- 4. Speech colours -->
                <div v-else-if="step === 3" class="flex flex-col gap-5">
                    <p class="m-0">
                        Pick a speech colour for each character’s [speech],
                        [text] and [scroll]; add a separate light-mode colour
                        only if it’s hard to read on light backgrounds. Skipped
                        characters use the theme’s text colour; you can change
                        these any time on the character’s profile.
                    </p>
                    <p v-if="playing.length === 0" class="m-0 text-subtle">
                        No characters in play yet.
                    </p>
                    <details
                        v-for="c in playing"
                        :key="c.id"
                        class="rounded border border-line"
                        :open="playing.length <= 3"
                    >
                        <summary
                            class="min-h-11 cursor-pointer px-4 py-3 font-semibold"
                        >
                            {{ c.name }}
                            <span
                                v-if="saved[c.id]"
                                class="ml-2 text-sm font-normal text-subtle"
                                >saved</span
                            >
                        </summary>
                        <div
                            class="flex flex-col gap-3 border-t border-line p-4"
                        >
                            <SpeechColours
                                :id="`colours-${c.id}`"
                                v-model:light="colours[c.id].light"
                                v-model:dark="colours[c.id].dark"
                                :name="c.name"
                                :errors="colourErrors[c.id]"
                            />
                            <div>
                                <button
                                    type="button"
                                    :class="secondary"
                                    @click="saveColours(c)"
                                >
                                    Save {{ c.name }}’s colours
                                </button>
                            </div>
                        </div>
                    </details>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" :class="primary" @click="go(4)">
                            Continue
                        </button>
                    </div>
                </div>

                <!-- 5. Google -->
                <div v-else-if="step === 4" class="flex flex-col gap-4">
                    <p class="m-0">
                        Signing in with a Google account is coming soon. When it
                        arrives you can link it from Settings, Security.
                    </p>
                    <div>
                        <button type="button" :class="primary" @click="go(5)">
                            Continue
                        </button>
                    </div>
                </div>

                <!-- 6. Settings -->
                <form
                    v-else-if="step === 5"
                    class="flex flex-col gap-4"
                    @submit.prevent="saveSettings"
                >
                    <div class="flex flex-col gap-1.5 sm:max-w-sm">
                        <label for="welcome-timezone" :class="labelClass"
                            >Time zone</label
                        >
                        <TimezoneSelect
                            id="welcome-timezone"
                            name="timezone"
                            :zones="timezones"
                            :model-value="settingsForm.timezone || null"
                            :default-label="`Site default (${siteTimezone})`"
                            @change="
                                settingsForm.timezone = (
                                    $event.target as HTMLSelectElement
                                ).value
                            "
                        />
                        <p class="m-0 text-[13px] text-subtle">
                            Every date and time on the site shows in it.
                        </p>
                    </div>
                    <div class="flex flex-col gap-1.5 sm:max-w-sm">
                        <label for="welcome-appearance" :class="labelClass"
                            >Light or dark</label
                        >
                        <select
                            id="welcome-appearance"
                            v-model="settingsForm.appearance"
                            :class="input"
                        >
                            <option value="">
                                Site default ({{ siteAppearance }})
                            </option>
                            <option value="light">Light</option>
                            <option value="dark">Dark</option>
                            <option value="system">Follow my device</option>
                        </select>
                    </div>
                    <label class="flex min-h-11 items-start gap-3">
                        <input
                            v-model="settingsForm.subscribe_on_post"
                            type="checkbox"
                            class="mt-1 size-5"
                        />
                        <span>Subscribe me to threads I post in</span>
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="submit"
                            :disabled="settingsForm.processing"
                            :class="primary"
                        >
                            Save and continue
                        </button>
                        <button type="button" :class="quiet" @click="go(6)">
                            Skip
                        </button>
                    </div>
                </form>

                <!-- 7. Missing profile fields -->
                <div v-else class="flex flex-col gap-4">
                    <p class="m-0">
                        Character profiles now have more fields than the old
                        forum did. These are still empty; fill them in now or
                        whenever you like.
                    </p>
                    <p v-if="missing.length === 0" class="m-0 text-subtle">
                        Nothing missing.
                    </p>
                    <ul v-else class="m-0 flex list-none flex-col gap-2 p-0">
                        <li
                            v-for="c in missing"
                            :key="c.id"
                            class="flex flex-wrap items-baseline gap-x-3 gap-y-1"
                        >
                            <Link
                                :href="`/characters/${c.id}/edit`"
                                class="font-semibold"
                                >{{ c.name }}</Link
                            >
                            <span class="text-[13px] text-subtle">{{
                                c.missing.join(', ')
                            }}</span>
                        </li>
                    </ul>
                </div>

                <div
                    v-if="required.done"
                    class="flex flex-wrap gap-2 border-t border-line pt-4"
                >
                    <button
                        type="button"
                        :class="step === steps.length - 1 ? primary : secondary"
                        @click="finish"
                    >
                        {{
                            step === steps.length - 1
                                ? 'Finish'
                                : 'Skip the rest for now'
                        }}
                    </button>
                    <button
                        v-if="step > 0"
                        type="button"
                        :class="quiet"
                        @click="go(step - 1)"
                    >
                        Back
                    </button>
                </div>
            </section>
        </div>
    </div>
</template>
