<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { browserTimezone } from '@/composables/useDates';
import { store } from '@/routes/register';

defineProps<{
    passwordRules: string;
    minimumAge: number;
    latestBirthdate: string;
}>();

defineOptions({
    layout: {
        title: 'Join The First Age',
        description:
            'Create your account. Staff approve new accounts before they can post.',
    },
});

// Pre-filled from the browser; members can change it later in settings.
const timezone = browserTimezone();

const checkbox =
    'mt-0.5 size-5 flex-none rounded border-line accent-[var(--fa-action)]';
</script>

<template>
    <PageHead
        title="Join"
        description="Join The First Age, a play-by-post role-play in near-future Moscow."
    />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="name">Username</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    v-focus
                    autocomplete="username"
                    name="name"
                    minlength="2"
                    maxlength="30"
                    aria-describedby="name-help"
                />
                <p id="name-help" class="text-sm text-subtle">
                    Your account name, shown when you post as yourself rather
                    than a character. Letters, numbers, spaces and . _ - '
                </p>
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    autocomplete="email"
                    name="email"
                    placeholder="email@example.com"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    required
                    autocomplete="new-password"
                    name="password"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirm password</Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    autocomplete="new-password"
                    name="password_confirmation"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <div class="grid gap-2">
                <Label for="birthdate">Date of birth</Label>
                <Input
                    id="birthdate"
                    type="date"
                    required
                    autocomplete="bday"
                    name="birthdate"
                    min="1900-01-02"
                    :max="latestBirthdate"
                    aria-describedby="birthdate-help"
                />
                <p id="birthdate-help" class="text-sm text-subtle">
                    You must be {{ minimumAge }} or older to join. Only staff
                    can see your date of birth.
                </p>
                <InputError :message="errors.birthdate" />
            </div>

            <fieldset class="grid gap-3">
                <legend class="sr-only">Agreements</legend>
                <div>
                    <label class="flex items-start gap-3">
                        <input
                            type="checkbox"
                            name="rules"
                            value="1"
                            required
                            :class="checkbox"
                        />
                        <span>
                            I have read the
                            <a href="/rules" target="_blank" rel="noopener"
                                >rules</a
                            >
                        </span>
                    </label>
                    <InputError :message="errors.rules" />
                </div>
                <div>
                    <label class="flex items-start gap-3">
                        <input
                            type="checkbox"
                            name="terms"
                            value="1"
                            required
                            :class="checkbox"
                        />
                        <span>
                            I agree to the
                            <a href="/terms" target="_blank" rel="noopener"
                                >Terms of Service</a
                            >
                        </span>
                    </label>
                    <InputError :message="errors.terms" />
                </div>
            </fieldset>

            <input type="hidden" name="timezone" :value="timezone" />

            <!-- Left empty by people; bots fill it in. -->
            <div class="absolute -left-[9999px]" aria-hidden="true">
                <label for="homepage">Leave this empty</label>
                <input
                    id="homepage"
                    type="text"
                    name="homepage"
                    tabindex="-1"
                    autocomplete="off"
                />
            </div>

            <Button
                type="submit"
                class="mt-2 min-h-11 w-full"
                :disabled="processing"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                Create account
            </Button>
        </div>

        <div class="text-center text-sm text-subtle">
            Already have an account?
            <TextLink :href="login()" class="underline underline-offset-4"
                >Log in</TextLink
            >
        </div>
    </Form>
</template>
