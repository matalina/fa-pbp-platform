<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import PageHead from '@/components/PageHead.vue';

type Claimant = {
    id: number;
    name: string;
    url: string;
    isDeceased: boolean;
    owner: string | null;
};

defineProps<{
    pantheons: {
        name: string;
        gods: { name: string; characters: Claimant[] }[];
    }[];
    total: number;
}>();
</script>

<template>
    <PageHead
        title="Claimed gods"
        description="Every reborn god claimed by a character in The First Age, by pantheon."
    />

    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-2">
            <p class="fa-kicker">Reborn gods</p>
            <h1 class="fa-heading m-0 text-[36px] leading-none sm:text-[44px]">
                Claimed gods
            </h1>
            <p class="m-0 max-w-[70ch] text-subtle">
                {{ total }} claims, built from approved profiles. Thinking of a
                god someone already claims? Talk to staff first. See also
                <Link href="/characters/statistics">Character statistics</Link>.
            </p>
        </div>

        <p
            v-if="pantheons.length === 0"
            class="m-0 rounded border border-line bg-surface p-5 text-subtle"
        >
            No gods are claimed yet.
        </p>

        <div class="columns-1 gap-5 md:columns-2 xl:columns-3">
            <section
                v-for="pantheon in pantheons"
                :key="pantheon.name"
                :aria-labelledby="`pantheon-${pantheon.name}`"
                class="mb-5 flex break-inside-avoid flex-col gap-2 rounded border border-line bg-surface p-5"
            >
                <h2
                    :id="`pantheon-${pantheon.name}`"
                    class="m-0 font-display text-xl font-semibold tracking-[0.12em] text-subtle uppercase"
                >
                    {{ pantheon.name }}
                </h2>
                <dl class="m-0 flex flex-col gap-2">
                    <div v-for="god in pantheon.gods" :key="god.name">
                        <dt class="font-semibold">{{ god.name }}</dt>
                        <dd class="m-0 text-[15px]">
                            <template
                                v-for="(c, i) in god.characters"
                                :key="c.id"
                                ><template v-if="i > 0">, </template
                                ><Link :href="c.url">{{ c.name }}</Link
                                ><span v-if="c.isDeceased" class="text-subtle">
                                    (deceased)</span
                                ><span
                                    v-if="c.owner"
                                    class="text-[13px] text-subtle"
                                >
                                    · {{ c.owner }}</span
                                ></template
                            >
                        </dd>
                    </div>
                </dl>
            </section>
        </div>
    </div>
</template>
