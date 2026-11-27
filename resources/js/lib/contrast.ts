/**
 * WCAG contrast checks, matching App\Support\Contrast on the server: a
 * speech colour must reach 4.5:1 on both of a mode's backgrounds.
 */
export const BACKGROUNDS: Record<'light' | 'dark', string[]> = {
    light: ['#F4F2EE', '#FFFFFF'],
    dark: ['#141517', '#1D1F22'],
};

export const MINIMUM = 4.5;

export function isHex(colour: string | null | undefined): colour is string {
    return typeof colour === 'string' && /^#[0-9a-fA-F]{6}$/.test(colour);
}

function luminance(hex: string): number {
    const channels = [1, 3, 5].map((i) => {
        const c = parseInt(hex.slice(i, i + 2), 16) / 255;

        return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
}

export function ratio(a: string, b: string): number {
    const la = luminance(a);
    const lb = luminance(b);

    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

export function worstAgainst(colour: string, mode: 'light' | 'dark'): number {
    return Math.min(...BACKGROUNDS[mode].map((bg) => ratio(colour, bg)));
}
