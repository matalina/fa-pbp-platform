<script setup lang="ts">
import PageHead from '@/components/PageHead.vue';
</script>

<template>
    <PageHead
        title="Credits"
        description="The software, fonts and artwork The First Age is built with, and the people who made it."
    />

    <article class="flex max-w-[70ch] flex-col gap-6">
        <h1
            class="font-display text-[44px] leading-none font-bold tracking-[0.03em] uppercase"
        >
            Credits
        </h1>
        <p class="text-[17px] leading-relaxed">
            The First Age is built with the help of these works. Staff will add
            their own thanks here later.
        </p>

        <section class="flex flex-col gap-2">
            <h2
                class="font-display text-2xl font-semibold tracking-[0.03em] uppercase"
            >
                Fonts
            </h2>
            <ul class="list-disc space-y-1 pl-5">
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
                    <strong>Inter</strong> by Rasmus Andersson and
                    <strong>JetBrains Mono</strong> by JetBrains, under the SIL
                    Open Font License 1.1.
                </li>
            </ul>
        </section>

        <section class="flex flex-col gap-2">
            <h2
                class="font-display text-2xl font-semibold tracking-[0.03em] uppercase"
            >
                Icons
            </h2>
            <p>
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
                licence.
            </p>
        </section>

        <section class="flex flex-col gap-2">
            <h2
                class="font-display text-2xl font-semibold tracking-[0.03em] uppercase"
            >
                Software
            </h2>
            <p>
                Laravel, Vue, Inertia, Tailwind CSS and the other open-source
                packages this site runs on. A full list generated from the
                project's dependencies will follow.
            </p>
        </section>
    </article>
</template>
