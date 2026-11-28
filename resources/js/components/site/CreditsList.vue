<script setup lang="ts">
import type { SoftwareCredit } from '@/types/site';

/**
 * The credits the site always gives, under the staff's own thanks on the
 * Credits page: fonts and icons whose licences ask for them, Unsplash,
 * and the software list read from the project's dependencies.
 */
defineProps<{ software: SoftwareCredit[] }>();

const heading =
    'm-0 font-display text-2xl font-semibold tracking-[0.03em] uppercase';
</script>

<template>
    <div class="flex flex-col gap-6 pt-4" data-test="credits">
        <section class="flex flex-col gap-2" aria-labelledby="credits-fonts">
            <h2 id="credits-fonts" :class="heading">Fonts</h2>
            <ul class="m-0 list-disc space-y-1 pl-5">
                <li>
                    <strong>3rd Man</strong> by Bumbayo Font Fabrik, used for
                    the wordmark, under the
                    <a
                        href="https://creativecommons.org/licenses/by-sa/3.0/"
                        rel="license noopener"
                        >Creative Commons Attribution-ShareAlike 3.0</a
                    >
                    licence.
                </li>
                <li>
                    <strong>Barlow Condensed</strong> by Jeremy Tribby,
                    <strong>Inter</strong> by Rasmus Andersson,
                    <strong>JetBrains Mono</strong> by JetBrains and
                    <strong>Caveat</strong> by Impallari Type, under the
                    <a href="https://openfontlicense.org" rel="license noopener"
                        >SIL Open Font License 1.1</a
                    >.
                </li>
            </ul>
        </section>

        <section class="flex flex-col gap-2" aria-labelledby="credits-icons">
            <h2 id="credits-icons" :class="heading">Icons and photos</h2>
            <p class="m-0">
                Icons from
                <a href="https://fontawesome.com" rel="noopener"
                    >Font Awesome Free</a
                >
                by Fonticons, Inc., under the
                <a
                    href="https://creativecommons.org/licenses/by/4.0/"
                    rel="license noopener"
                    >CC BY 4.0</a
                >
                licence. Some photos come from
                <a href="https://unsplash.com" rel="noopener">Unsplash</a>,
                credited where they appear.
            </p>
        </section>

        <section class="flex flex-col gap-2" aria-labelledby="credits-software">
            <h2 id="credits-software" :class="heading">Software</h2>
            <p class="m-0">
                The First Age runs on open-source software. This list is made
                from the project’s own dependencies.
            </p>
            <ul
                class="m-0 grid list-none gap-x-6 gap-y-1 p-0 text-sm sm:grid-cols-2"
            >
                <li
                    v-for="item in software"
                    :key="`${item.kind}:${item.name}`"
                    class="flex flex-wrap items-baseline gap-x-2 border-t border-line py-1.5"
                >
                    <a
                        v-if="item.url"
                        :href="item.url"
                        rel="noopener"
                        class="font-mono text-[13px] break-all"
                        >{{ item.name }}</a
                    >
                    <span v-else class="font-mono text-[13px]">{{
                        item.name
                    }}</span>
                    <span class="text-xs text-subtle"
                        >{{ item.kind }} · {{ item.licence }}</span
                    >
                </li>
            </ul>
        </section>
    </div>
</template>
