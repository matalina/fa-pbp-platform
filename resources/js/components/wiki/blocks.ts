import { Node } from '@tiptap/core';
import type { Extensions } from '@tiptap/core';
import { TableKit } from '@tiptap/extension-table';
import { Placeholder } from '@tiptap/extensions';
import StarterKit from '@tiptap/starter-kit';
import { VueNodeViewRenderer } from '@tiptap/vue-3';
import CalloutView from '@/components/wiki/views/CalloutView.vue';
import CoverView from '@/components/wiki/views/CoverView.vue';
import EmbedView from '@/components/wiki/views/EmbedView.vue';
import GalleryView from '@/components/wiki/views/GalleryView.vue';
import HtmlView from '@/components/wiki/views/HtmlView.vue';
import ImageView from '@/components/wiki/views/ImageView.vue';
import QuickFactsView from '@/components/wiki/views/QuickFactsView.vue';

/**
 * The block editor's blocks: Tiptap's open-source StarterKit and tables,
 * plus our own image, gallery, cover, columns, callout, Quick facts,
 * YouTube embed and (for Wiki editors) HTML blocks. Each reads and writes
 * the same HTML the server cleans and renders (App\Wiki\WikiHtml).
 */

export type GalleryImage = { src: string; alt: string };
export type FactRow = { label: string; value: string };

const attr = (el: HTMLElement, name: string): string =>
    el.getAttribute(name) ?? '';

export const ImageFigure = Node.create({
    name: 'imageFigure',
    group: 'block',
    atom: true,
    draggable: true,

    addAttributes() {
        return {
            src: { default: null },
            alt: { default: '' },
            caption: { default: '' },
            unsplashName: { default: null },
            unsplashUser: { default: null },
            unsplashPhoto: { default: null },
        };
    },

    parseHTML() {
        return [
            {
                tag: 'figure[data-type="image"]',
                getAttrs: (el: HTMLElement) => {
                    const img = el.querySelector('img');

                    return img
                        ? {
                              src: img.getAttribute('src'),
                              alt: img.getAttribute('alt') ?? '',
                              caption:
                                  el
                                      .querySelector('figcaption')
                                      ?.textContent?.trim() ?? '',
                              unsplashName:
                                  el.getAttribute('data-unsplash-name'),
                              unsplashUser:
                                  el.getAttribute('data-unsplash-user'),
                              unsplashPhoto: el.getAttribute(
                                  'data-unsplash-photo',
                              ),
                          }
                        : false;
                },
            },
            {
                tag: 'img[src]',
                priority: 40,
                getAttrs: (el: HTMLElement) => ({
                    src: el.getAttribute('src'),
                    alt: el.getAttribute('alt') ?? '',
                }),
            },
        ];
    },

    renderHTML({ node }) {
        const a = node.attrs;
        const figure: Record<string, string> = { 'data-type': 'image' };

        if (a.unsplashName) {
            figure['data-unsplash-name'] = a.unsplashName;
            figure['data-unsplash-user'] = a.unsplashUser ?? '';
            figure['data-unsplash-photo'] = a.unsplashPhoto ?? '';
        }

        return [
            'figure',
            figure,
            ['img', { src: a.src ?? '', alt: a.alt ?? '' }],
            ...(a.caption ? [['figcaption', {}, a.caption]] : []),
        ];
    },

    addNodeView() {
        return VueNodeViewRenderer(ImageView);
    },
});

export const Gallery = Node.create({
    name: 'gallery',
    group: 'block',
    atom: true,
    draggable: true,

    addAttributes() {
        return { images: { default: [] as GalleryImage[] } };
    },

    parseHTML() {
        return [
            {
                tag: 'div[data-type="gallery"]',
                getAttrs: (el: HTMLElement) => ({
                    images: Array.from(el.querySelectorAll('img')).map(
                        (img) => ({
                            src: img.getAttribute('src') ?? '',
                            alt: img.getAttribute('alt') ?? '',
                        }),
                    ),
                }),
            },
        ];
    },

    renderHTML({ node }) {
        return [
            'div',
            { 'data-type': 'gallery' },
            ...(node.attrs.images as GalleryImage[]).map((img) => [
                'img',
                { src: img.src, alt: img.alt },
            ]),
        ];
    },

    addNodeView() {
        return VueNodeViewRenderer(GalleryView);
    },
});

export const Cover = Node.create({
    name: 'cover',
    group: 'block',
    atom: true,
    draggable: true,

    addAttributes() {
        return {
            src: { default: null },
            alt: { default: '' },
            position: { default: null },
        };
    },

    parseHTML() {
        return [
            {
                tag: 'div[data-type="cover"]',
                getAttrs: (el: HTMLElement) => ({
                    src: el.querySelector('img')?.getAttribute('src') ?? null,
                    alt: el.querySelector('img')?.getAttribute('alt') ?? '',
                    position: el.getAttribute('data-position'),
                }),
            },
        ];
    },

    renderHTML({ node }) {
        const a = node.attrs;

        return [
            'div',
            {
                'data-type': 'cover',
                ...(a.position ? { 'data-position': a.position } : {}),
            },
            ...(a.src ? [['img', { src: a.src, alt: a.alt ?? '' }]] : []),
        ];
    },

    addNodeView() {
        return VueNodeViewRenderer(CoverView);
    },
});

export const Columns = Node.create({
    name: 'columns',
    group: 'block',
    content: 'column{2,4}',
    defining: true,
    draggable: true,

    parseHTML() {
        return [{ tag: 'div[data-type="columns"]' }];
    },

    renderHTML() {
        return ['div', { 'data-type': 'columns' }, 0];
    },
});

export const Column = Node.create({
    name: 'column',
    content: 'block+',
    isolating: true,

    parseHTML() {
        return [{ tag: 'div[data-type="column"]' }];
    },

    renderHTML() {
        return ['div', { 'data-type': 'column' }, 0];
    },
});

export const Callout = Node.create({
    name: 'callout',
    group: 'block',
    content: 'block+',
    defining: true,
    draggable: true,

    addAttributes() {
        return { label: { default: '' } };
    },

    parseHTML() {
        return [
            {
                tag: 'aside[data-type="callout"]',
                getAttrs: (el: HTMLElement) => ({
                    label: attr(el, 'data-label'),
                }),
            },
        ];
    },

    renderHTML({ node }) {
        return [
            'aside',
            {
                'data-type': 'callout',
                ...(node.attrs.label ? { 'data-label': node.attrs.label } : {}),
            },
            0,
        ];
    },

    addNodeView() {
        return VueNodeViewRenderer(CalloutView);
    },
});

export const QuickFacts = Node.create({
    name: 'quickFacts',
    group: 'block',
    atom: true,
    draggable: true,

    addAttributes() {
        return {
            title: { default: '' },
            image: { default: null },
            rows: { default: [] as FactRow[] },
        };
    },

    parseHTML() {
        return [
            {
                tag: 'div[data-type="quick-facts"]',
                getAttrs: (el: HTMLElement) => {
                    const rows: FactRow[] = [];
                    let label: string | null = null;

                    el.querySelectorAll('dt, dd').forEach((cell) => {
                        const text = (cell.textContent ?? '').trim();

                        if (cell.tagName === 'DT') {
                            label = text;
                        } else if (label !== null) {
                            rows.push({ label, value: text });
                            label = null;
                        }
                    });

                    return {
                        title: attr(el, 'data-title'),
                        image: el.getAttribute('data-image'),
                        rows,
                    };
                },
            },
        ];
    },

    renderHTML({ node }) {
        const a = node.attrs;

        return [
            'div',
            {
                'data-type': 'quick-facts',
                ...(a.title ? { 'data-title': a.title } : {}),
                ...(a.image ? { 'data-image': a.image } : {}),
            },
            [
                'dl',
                {},
                ...(a.rows as FactRow[]).flatMap((row) => [
                    ['dt', {}, row.label],
                    ['dd', {}, row.value],
                ]),
            ],
        ];
    },

    addNodeView() {
        return VueNodeViewRenderer(QuickFactsView);
    },
});

export const Embed = Node.create({
    name: 'embed',
    group: 'block',
    atom: true,
    draggable: true,

    addAttributes() {
        return { provider: { default: 'youtube' }, id: { default: '' } };
    },

    parseHTML() {
        return [
            {
                tag: 'div[data-type="embed"]',
                getAttrs: (el: HTMLElement) => ({
                    provider: attr(el, 'data-provider') || 'youtube',
                    id: attr(el, 'data-id'),
                }),
            },
        ];
    },

    renderHTML({ node }) {
        return [
            'div',
            {
                'data-type': 'embed',
                'data-provider': node.attrs.provider,
                'data-id': node.attrs.id,
            },
        ];
    },

    addNodeView() {
        return VueNodeViewRenderer(EmbedView);
    },
});

/** Custom HTML, for Wiki editors only; the server cleans it on save. */
export const HtmlBlock = Node.create({
    name: 'htmlBlock',
    group: 'block',
    atom: true,
    draggable: true,

    addAttributes() {
        return { source: { default: '' } };
    },

    parseHTML() {
        return [
            {
                tag: 'div[data-type="html"]',
                getAttrs: (el: HTMLElement) => ({ source: el.innerHTML }),
            },
        ];
    },

    renderHTML({ node }) {
        const dom = document.createElement('div');
        dom.setAttribute('data-type', 'html');
        dom.innerHTML = node.attrs.source ?? '';

        return dom;
    },

    addNodeView() {
        return VueNodeViewRenderer(HtmlView);
    },
});

export function blockExtensions(options: {
    allowHtml: boolean;
    placeholder?: string;
}): Extensions {
    return [
        StarterKit.configure({
            heading: { levels: [2, 3, 4] },
            link: {
                openOnClick: false,
                autolink: true,
                HTMLAttributes: { rel: null, target: null },
            },
        }),
        TableKit.configure({ table: { resizable: false } }),
        Placeholder.configure({
            placeholder: options.placeholder ?? 'Write, or add a block…',
        }),
        ImageFigure,
        Gallery,
        Cover,
        Columns,
        Column,
        Callout,
        QuickFacts,
        Embed,
        ...(options.allowHtml ? [HtmlBlock] : []),
    ];
}
