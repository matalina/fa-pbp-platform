<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';

/**
 * Contact staff, for visitors: a short form emailed to the site's admin
 * address. Members who are signed in send a private message instead.
 */
defineProps<{ canSend: boolean }>();

const form = useForm({ name: '', email: '', message: '', website: '' });

function send(): void {
    form.post('/contact-staff', {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

const input =
    'min-h-11 w-full rounded border border-line bg-ground px-3 text-[15px] text-ink';
const labelClass = 'flex flex-col gap-1.5 text-sm font-semibold';
const error = 'm-0 text-sm text-destructive';
</script>

<template>
    <PageHead
        title="Contact staff"
        description="Send a message to The First Age's staff."
    />

    <div class="flex max-w-[640px] flex-col gap-5">
        <div class="flex flex-col gap-2.5 border-b-2 border-brand pb-4">
            <nav aria-label="Breadcrumb" class="text-[13px] text-subtle">
                <Link href="/">Home</Link> ›
                <Link href="/community">Community</Link>
            </nav>
            <h1 class="fa-heading m-0 text-[40px] leading-none sm:text-[56px]">
                Contact staff
            </h1>
            <p class="m-0 text-lg leading-relaxed text-subtle">
                Questions about joining or anything else? Write to us here.
                Members can
                <Link href="/login">log in</Link> and send a private message
                instead.
            </p>
        </div>

        <p
            v-if="!canSend"
            role="status"
            class="m-0 rounded border border-line bg-amber-bg p-3 text-amber-ink"
        >
            The contact form isn't set up yet. Please try again later.
        </p>

        <form v-else class="flex flex-col gap-4" @submit.prevent="send">
            <label :class="labelClass"
                >Your name
                <input
                    v-model="form.name"
                    required
                    maxlength="100"
                    autocomplete="name"
                    :class="input"
                />
            </label>
            <p v-if="form.errors.name" :class="error">{{ form.errors.name }}</p>

            <label :class="labelClass"
                >Your email (so we can reply)
                <input
                    v-model="form.email"
                    type="email"
                    required
                    maxlength="191"
                    autocomplete="email"
                    :class="input"
                />
            </label>
            <p v-if="form.errors.email" :class="error">
                {{ form.errors.email }}
            </p>

            <label :class="labelClass"
                >Message
                <textarea
                    v-model="form.message"
                    required
                    rows="7"
                    maxlength="5000"
                    class="w-full rounded border border-line bg-ground p-3 text-[15px] text-ink"
                />
            </label>
            <p v-if="form.errors.message" :class="error">
                {{ form.errors.message }}
            </p>

            <!-- Left empty by people; bots fill it in. -->
            <div class="absolute -left-[9999px]" aria-hidden="true">
                <label
                    >Website
                    <input
                        v-model="form.website"
                        tabindex="-1"
                        autocomplete="off"
                /></label>
            </div>

            <p class="m-0 text-[13px] text-subtle">
                Your message is emailed to staff and not kept on the site.
            </p>
            <div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="min-h-11 rounded bg-action px-6 text-sm font-semibold text-white disabled:opacity-60"
                >
                    Send message
                </button>
            </div>
        </form>
    </div>
</template>
