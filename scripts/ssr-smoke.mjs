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
    site: { gameYear: 2047 },
    staff: null,
    errors: {},
};

const pages = [
    { component: 'Welcome', props: {}, url: '/', expect: 'THE FIRST AGE' },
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
