/**
 * Boots the server-rendering bundle and renders a few pages, failing if
 * any page throws or comes back without its text. Run after
 * `npm run build:ssr`:  node scripts/ssr-smoke.mjs
 */
import { existsSync } from 'node:fs';
import { pathToFileURL } from 'node:url';

const bundle = ['bootstrap/ssr/ssr.js', 'bootstrap/ssr/ssr.mjs'].find((path) =>
    existsSync(path),
);

if (!bundle) {
    console.error(
        'No SSR bundle in bootstrap/ssr: run npm run build:ssr first.',
    );
    process.exit(1);
}

const shared = {
    name: 'The First Age',
    auth: { user: null },
    appearance: { mode: 'dark', preference: null, siteDefault: 'dark' },
    timezone: 'UTC',
    site: { gameYear: 2047, url: 'https://new.thefirstage.org' },
    staff: null,
    sitePages: false,
    errors: {},
};

const sitePage = (title, slug, extra = {}) => ({
    id: 1,
    title,
    slug,
    url: `/${slug}`,
    summary: null,
    description: `${title} on The First Age`,
    html: `<p>${title} text</p>`,
    toc: [],
    facts: null,
    cover: null,
    categories: [],
    crumbs: [],
    updatedAt: '2026-11-28T12:00:00+00:00',
    editedBy: null,
    revisions: 1,
    isDraft: false,
    isPastLife: false,
    pastLifeOf: null,
    avatar: null,
    section: null,
    sectionTitle: null,
    sectionUrl: null,
    historyUrl: `/pages/${slug}/history`,
    editUrl: `/pages/${slug}/edit`,
    ...extra,
});

const pages = [
    {
        component: 'Welcome',
        props: {
            intro: 'A play-by-post role-play.',
            cover: null,
            sections: [
                {
                    slug: 'setting',
                    title: 'Setting',
                    text: 'Moscow.',
                    url: '/setting',
                },
            ],
            currentEvents: {
                forum: { name: 'Current Events', url: '/forums/9' },
                threads: [
                    {
                        id: 1,
                        title: 'The Snow Cataclysm',
                        url: '/forums/t/1',
                        by: 'Ascendancy',
                        at: '2026-01-20T10:00:00+00:00',
                        excerpt: 'Moscow was struck by snow.',
                        replies: 2,
                    },
                ],
            },
            latestThreads: [],
            latestWiki: [],
            inChat: null,
            editUrl: null,
        },
        url: '/',
        expect: 'The Snow Cataclysm',
    },
    {
        component: 'site/Show',
        props: {
            page: sitePage('Credits', 'credits'),
            isSection: false,
            sectionPages: [],
            software: [
                {
                    name: 'laravel/framework',
                    licence: 'MIT',
                    url: null,
                    kind: 'PHP',
                },
            ],
            canEdit: false,
        },
        url: '/credits',
        expect: 'Bumbayo Font Fabrik',
    },
    {
        component: 'site/Show',
        props: {
            page: sitePage('Get started', 'get-started'),
            isSection: true,
            sectionPages: [
                {
                    title: 'Rules',
                    url: '/rules',
                    summary: null,
                    isDraft: false,
                },
            ],
            software: null,
            canEdit: false,
        },
        url: '/get-started',
        expect: 'href="https://new.thefirstage.org/get-started"',
    },
    {
        component: 'auth/Login',
        props: { canResetPassword: true, canRegister: true, status: null },
        url: '/login',
        expect: 'Log in',
    },
    {
        component: 'forums/Index',
        props: { categories: [] },
        url: '/forums',
        expect: 'noindex',
    },
];

const { default: render } = await import(pathToFileURL(bundle).href);
let failed = false;

for (const page of pages) {
    try {
        const result = await render({
            component: page.component,
            props: { ...shared, ...page.props },
            url: page.url,
            version: null,
        });
        const html = `${result.head.join('')}${result.body}`;

        if (!html.includes(page.expect)) {
            throw new Error(`"${page.expect}" not in the rendered page`);
        }

        console.log(`ok   ${page.url}`);
    } catch (error) {
        failed = true;
        console.error(`FAIL ${page.url}: ${error?.message ?? error}`);
    }
}

process.exit(failed ? 1 : 0);
