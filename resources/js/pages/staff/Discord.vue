<script setup lang="ts">
import PageHead from '@/components/PageHead.vue';
import DiscordChannelForm from '@/components/staff/DiscordChannelForm.vue';
import type { DiscordChannelRow, DiscordForum } from '@/types/discord';

defineProps<{ channels: DiscordChannelRow[]; forums: DiscordForum[] }>();
</script>

<template>
    <PageHead title="Discord" />

    <div class="flex max-w-3xl flex-col gap-6">
        <div>
            <p class="fa-kicker">Staff</p>
            <h1
                class="font-display text-[44px] leading-none font-bold tracking-[0.03em] uppercase"
            >
                Discord
            </h1>
            <p class="mt-2 text-subtle">
                New threads and replies from the forums you pick are posted to
                Discord with their title, who posted them and a link (never the
                post itself). Use one channel per Discord channel, for example
                IC activity and OOC activity.
            </p>
        </div>

        <section
            v-for="channel in channels"
            :key="channel.id"
            :aria-label="channel.name"
            class="flex flex-col gap-2"
        >
            <h2
                class="m-0 font-display text-xl font-semibold tracking-[0.08em] uppercase"
            >
                {{ channel.name }}
                <span
                    v-if="!channel.isActive"
                    class="text-sm text-subtle normal-case"
                    >(paused)</span
                >
            </h2>
            <DiscordChannelForm :channel="channel" :forums="forums" />
        </section>

        <section aria-labelledby="discord-new" class="flex flex-col gap-2">
            <h2
                id="discord-new"
                class="m-0 font-display text-xl font-semibold tracking-[0.08em] uppercase"
            >
                Add a channel
            </h2>
            <DiscordChannelForm :channel="null" :forums="forums" />
        </section>
    </div>
</template>
