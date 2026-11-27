<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ForumActions from '@/components/forums/ForumActions.vue';
import ForumHead from '@/components/forums/ForumHead.vue';
import ForumSection from '@/components/forums/ForumSection.vue';
import type { ForumCategory } from '@/types/forums';

defineProps<{ categories: ForumCategory[] }>();

const page = usePage<{ site: { gameYear: number } }>();
const year = computed(() => page.props.site.gameYear);
</script>

<template>
    <ForumHead title="Forums" />

    <div class="flex flex-col gap-8">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-col gap-1">
                <span class="fa-kicker">IC date · {{ year }} · Moscow</span>
                <h1 class="fa-heading m-0 text-[44px] leading-none">Forums</h1>
            </div>
            <ForumActions />
        </div>

        <p
            v-if="categories.length === 0"
            class="rounded border border-line bg-surface p-5"
        >
            There are no forums you can see yet.
        </p>

        <ForumSection
            v-for="category in categories"
            :key="category.id"
            :title="category.name"
            :kind="category.kind"
            :forums="category.forums"
        />
    </div>
</template>
