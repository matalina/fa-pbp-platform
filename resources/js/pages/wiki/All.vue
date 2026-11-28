<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageHead from '@/components/PageHead.vue';

/** Every wiki page, A to Z. */
const props = defineProps<{
    pages: { title: string; url: string; isPastLife: boolean }[];
}>();

const groups = computed(() => {
    const out = new Map<string, typeof props.pages>();

    for (const page of props.pages) {
        const first = page.title
            .normalize('NFD')
            .replace(/[̀-ͯ]/g, '')
            .charAt(0)
            .toUpperCase();
        const letter = /[A-Z]/.test(first) ? first : '#';
        out.set(letter, [...(out.get(letter) ?? []), page]);
    }

    return [...out.entries()];
});
</script>

<template>
    <PageHead
        title="Every wiki page"
        description="Every page of The First Age wiki, A to Z."
    />

    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-2 border-b-2 border-brand pb-4">
            <nav aria-label="Breadcrumb" class="text-[13px] text-subtle">
                <Link href="/wiki">Wiki</Link> › Every page
            </nav>
            <h1 class="fa-heading m-0 text-[48px] leading-none">Every page</h1>
            <nav aria-label="Letters" class="flex flex-wrap gap-1 pt-2">
                <a
                    v-for="[letter] in groups"
                    :key="letter"
                    :href="`#letter-${letter}`"
                    class="flex size-9 items-center justify-center rounded bg-chip font-semibold text-ink no-underline"
                    >{{ letter }}</a
                >
            </nav>
        </div>
        <section
            v-for="[letter, list] in groups"
            :id="`letter-${letter}`"
            :key="letter"
            class="flex flex-col gap-2"
        >
            <h2 class="fa-heading m-0 text-[28px]">{{ letter }}</h2>
            <ul
                class="m-0 grid list-none gap-x-6 gap-y-1 p-0 sm:grid-cols-2 lg:grid-cols-3"
            >
                <li v-for="p in list" :key="p.url">
                    <Link :href="p.url">{{ p.title }}</Link>
                    <span v-if="p.isPastLife" class="text-[12px] text-subtle">
                        · past life</span
                    >
                </li>
            </ul>
        </section>
    </div>
</template>
