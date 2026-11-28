<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage<{
    site: { gameYear: number };
    auth: { user: unknown };
    online: {
        members: number;
        guests: number;
        bots: number;
        names: { name: string; url: string; hidden: boolean }[] | null;
    } | null;
}>();

// Members online, by name, for signed-in members (hidden ones only to staff).
const names = computed(() => page.props.online?.names ?? null);
const gameYear = computed(() => page.props.site.gameYear);

// Who's online: "12 members, 30 guests, 4 bots" for everyone.
const plural = (n: number, word: string): string =>
    `${n} ${word}${n === 1 ? '' : 's'}`;
const online = computed(() => {
    const counts = page.props.online;

    return counts
        ? [
              plural(counts.members, 'member'),
              plural(counts.guests, 'guest'),
              plural(counts.bots, 'bot'),
          ].join(', ')
        : null;
});

// The pages every visitor should be able to find (site pages staff edit),
// and the way to reach staff.
const links = [
    { href: '/rules', label: 'Rules' },
    { href: '/terms', label: 'Terms of service' },
    { href: '/privacy', label: 'Privacy' },
    { href: '/credits', label: 'Credits' },
    { href: '/contact-staff', label: 'Contact staff' },
];
</script>

<template>
    <footer class="border-t-2 border-brand bg-surface text-sm text-subtle">
        <section
            v-if="online"
            aria-label="Who’s online"
            class="mx-auto flex max-w-[1240px] flex-col gap-1 px-4 py-4 sm:px-6"
        >
            <p
                v-if="names && names.length > 0"
                class="m-0"
                data-test="online-names"
            >
                <span class="sr-only">Members online: </span>
                <template v-for="(member, index) in names" :key="member.url"
                    ><Link
                        :href="member.url"
                        :class="[
                            'font-semibold text-ink underline-offset-4 hover:text-link hover:underline',
                            member.hidden ? 'italic' : '',
                        ]"
                        :title="
                            member.hidden ? 'Hidden from members' : undefined
                        "
                        ><template v-if="member.hidden"
                            ><span aria-hidden="true">[</span>{{ member.name
                            }}<span aria-hidden="true">]</span
                            ><span class="sr-only"> (hidden)</span></template
                        ><template v-else>{{ member.name }}</template></Link
                    ><template v-if="index < names.length - 1"
                        >,
                    </template></template
                >
            </p>
            <p class="m-0" data-test="online-summary">
                Online now: {{ online
                }}<template v-if="page.props.auth.user">
                    ·
                    <Link
                        href="/online"
                        class="font-semibold text-link underline-offset-4 hover:underline"
                        >Who’s online</Link
                    ></template
                >
            </p>
        </section>
        <div :class="online ? 'border-t border-line' : ''">
            <div
                class="mx-auto flex max-w-[1240px] flex-wrap items-center justify-between gap-3 px-4 py-6 sm:px-6"
            >
                <p class="m-0 font-mono text-xs tracking-[0.12em] uppercase">
                    The First Age · Moscow · {{ gameYear }}
                </p>
                <nav aria-label="Site information">
                    <ul
                        class="m-0 flex list-none flex-wrap gap-x-1 gap-y-1 p-0"
                    >
                        <li v-for="link in links" :key="link.href">
                            <Link
                                :href="link.href"
                                class="inline-flex min-h-11 items-center rounded px-2 font-semibold text-link underline-offset-4 hover:text-link-hover hover:underline"
                                >{{ link.label }}</Link
                            >
                        </li>
                    </ul>
                </nav>
            </div>
        </div>
    </footer>
</template>
