<script setup lang="ts">
import { Form, useForm, usePage } from '@inertiajs/vue3';
import AvatarPicker from '@/components/characters/AvatarPicker.vue';
import PostEditor from '@/components/editor/PostEditor.vue';
import PageHead from '@/components/PageHead.vue';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import Heading from '@/components/Heading.vue';
import TimezoneSelect from '@/components/TimezoneSelect.vue';
import { useDates } from '@/composables/useDates';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

const page = usePage();
const user = computed(() => page.props.auth.user);
const { formatDate, format } = useDates();
const nextRenameAt = computed(() =>
    page.props.nextRenameAt
        ? formatDate(String(page.props.nextRenameAt))
        : null,
);
const now = format(new Date(), { timeStyle: 'short' });
const zones = computed(() => page.props.timezones as Record<string, string[]>);

type Look = { avatar: string | null; signature: string; signatureMax: number };
const look = page.props.look as Look;
const lookForm = useForm({ avatar: look.avatar, signature: look.signature });
const initials = computed(
    () =>
        (user.value?.name ?? '?')
            .split(/\s+/)
            .slice(0, 2)
            .map((w: string) => w.charAt(0).toUpperCase())
            .join('') || '?',
);
const canUpload = computed(() => user.value?.approval_status === 'approved');

function saveLook(): void {
    lookForm.put('/settings/profile/look', { preserveScroll: true });
}
</script>

<template>
    <PageHead title="Profile settings" />

    <h1 class="sr-only">Profile settings</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Profile"
            description="Update your account name, email address and time zone"
        />

        <Form
            v-bind="ProfileController.update.form()"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">Account name</Label>
                <Input
                    id="name"
                    class="mt-1 block w-full"
                    name="name"
                    :default-value="user.name"
                    required
                    autocomplete="nickname"
                    placeholder="Account name"
                    aria-describedby="name-help"
                />
                <p id="name-help" class="text-sm text-muted-foreground">
                    Shown when you post as yourself rather than a character. You
                    can change it once a month<template v-if="nextRenameAt"
                        >; your next change is possible from
                        {{ nextRenameAt }}</template
                    >.
                </p>
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    name="email"
                    :default-value="user.email"
                    required
                    autocomplete="username"
                    placeholder="Email address"
                />
                <InputError class="mt-2" :message="errors.email" />
            </div>

            <div v-if="page.props.mustVerifyEmail && !user.email_verified_at">
                <p class="-mt-4 text-sm text-muted-foreground">
                    Your email address is unverified.
                    <Link
                        :href="send()"
                        as="button"
                        class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                    >
                        Click here to re-send the verification email.
                    </Link>
                </p>

                <div
                    v-if="page.props.status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-green-600"
                >
                    A new verification link has been sent to your email address.
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="timezone">Time zone</Label>
                <TimezoneSelect
                    id="timezone"
                    name="timezone"
                    :zones="zones"
                    :model-value="user.timezone ?? null"
                    :default-label="`Site default (${page.props.siteTimezone})`"
                    aria-describedby="timezone-help"
                />
                <p id="timezone-help" class="text-sm text-muted-foreground">
                    Every date and time on the site shows in this zone. It is
                    {{ now }} there now.
                </p>
                <InputError class="mt-2" :message="errors.timezone" />
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing" data-test="update-profile-button"
                    >Save</Button
                >
            </div>
        </Form>
    </div>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Avatar and signature"
            description="Shown on your account page and on posts you make as your account, not as a character"
        />
        <form class="space-y-6" @submit.prevent="saveLook">
            <AvatarPicker
                id="account-avatar"
                v-model="lookForm.avatar"
                :initials="initials"
                :can-upload="canUpload"
                :error="lookForm.errors.avatar"
            />
            <PostEditor
                id="account-signature"
                v-model="lookForm.signature"
                label="Signature"
                flavour="mybb"
                :rows="4"
                :poster="{ name: user.name, colours: null }"
                :error="lookForm.errors.signature"
            />
            <p class="-mt-4 text-sm text-muted-foreground">
                Up to {{ look.signatureMax.toLocaleString() }} characters.
                <a :href="`/members/${user.id}`">See your account page</a>.
            </p>
            <Button :disabled="lookForm.processing"
                >Save avatar and signature</Button
            >
        </form>
    </div>

    <DeleteUser />
</template>
