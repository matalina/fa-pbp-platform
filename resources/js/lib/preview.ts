import { requestJson } from '@/lib/http';

/**
 * The live preview: s9e/TextFormatter's JavaScript port renders the post
 * in the browser exactly as the server will, then the character tags get
 * their speech colours, like the server's finishing step.
 */
type Formatter = { preview: (text: string, target: HTMLElement) => void };
type Flavour = 'mixed' | 'mybb';

declare global {
    interface Window {
        s9e?: { TextFormatter?: Formatter };
    }
}

const formatters: Partial<Record<Flavour, Promise<Formatter>>> = {};

export function loadFormatter(flavour: Flavour): Promise<Formatter> {
    // The script sets one global, so flavours load one after another.
    const previous = Object.values(formatters).at(-1) ?? Promise.resolve(null);

    return (formatters[flavour] ??= previous.then(
        () =>
            new Promise<Formatter>((resolve, reject) => {
                const script = document.createElement('script');
                script.src = `/forums/formatter/${flavour}.js`;
                script.async = true;
                script.onload = () => {
                    const formatter = window.s9e?.TextFormatter;

                    if (!formatter) {
                        reject(new Error('The preview could not start.'));

                        return;
                    }

                    resolve({ preview: formatter.preview.bind(formatter) });
                };
                script.onerror = () =>
                    reject(new Error('The preview could not load.'));
                document.head.appendChild(script);
            }),
    ));
}

/**
 * Renders a preview into an element. Browsers that still have XSLT run
 * s9e/TextFormatter's JavaScript port right here; the others (current
 * Chrome, Firefox and Safari have removed XSLT) ask the server, which
 * renders exactly what the post will show.
 */
let previewRequest = 0;

export async function previewInto(
    target: HTMLElement,
    text: string,
    flavour: Flavour,
    characterId: number | null,
): Promise<void> {
    if (typeof XSLTProcessor !== 'undefined') {
        const formatter = await loadFormatter(flavour);
        formatter.preview(text, target);

        return;
    }

    const request = ++previewRequest;

    if (text.trim() === '') {
        target.innerHTML = '';

        return;
    }

    const result = await requestJson<{ html: string }>(
        'POST',
        '/forums/preview',
        {
            message: text,
            format: flavour,
            character_id: characterId,
        },
    );

    // Only the newest answer counts, if several were on their way.
    if (request === previewRequest) {
        // Rendered and cleaned by the server's formatter.
        target.innerHTML = result.html;
    }
}

export type Colours = {
    id: number;
    name: string;
    light: string | null;
    dark: string | null;
};

const lookups = new Map<string, Colours | null>();

async function lookup(names: string[]): Promise<void> {
    const missing = names.filter((name) => !lookups.has(name));

    if (missing.length === 0) {
        return;
    }

    const query = missing
        .map((name) => `who[]=${encodeURIComponent(name)}`)
        .join('&');

    try {
        const found = await requestJson<Record<string, Colours | null>>(
            'GET',
            `/forums/characters/colours?${query}`,
        );

        for (const name of missing) {
            lookups.set(name, found[name] ?? null);
        }
    } catch {
        // Leave them uncoloured; the post still renders.
    }
}

function paint(
    el: HTMLElement,
    colours: Colours | null,
    darkOnly: boolean,
): void {
    el.style.removeProperty('--fa-cl');
    el.style.removeProperty('--fa-cd');

    if (!colours) {
        return;
    }

    // The main (dark) colour serves light mode too unless a light one is set.
    const light = colours.light ?? colours.dark;

    if (light && !darkOnly) {
        el.style.setProperty('--fa-cl', light);
    }

    if (colours.dark) {
        el.style.setProperty('--fa-cd', colours.dark);
    }
}

/**
 * Colours the character tags in a rendered preview. "poster" is whoever
 * the post is being written as.
 */
export async function finishPreview(
    root: HTMLElement,
    poster: { name: string; colours: Colours | null },
): Promise<void> {
    const tags = [...root.querySelectorAll<HTMLElement>('[data-fa-char]')];
    const names = tags
        .map((el) => el.dataset.faWho ?? '')
        .filter((who) => who !== '');

    await lookup([...new Set(names)]);

    for (const el of tags) {
        const who = el.dataset.faWho ?? '';
        const scroll = el.classList.contains('fa-scroll-who');
        const colours =
            who === '' ? poster.colours : (lookups.get(who) ?? null);

        paint(el, colours, scroll);

        if (who !== '') {
            el.title = colours
                ? `Matched ${colours.name}`
                : `No character called “${who}”`;
        }

        if (scroll && el.textContent === '') {
            el.textContent = who === '' ? poster.name : (colours?.name ?? who);
        }
    }

    for (const el of root.querySelectorAll<HTMLElement>('[data-fa-upload]')) {
        if (el.textContent === '') {
            el.textContent = `Attachment ${el.dataset.faUpload}`;
        }
    }
}
