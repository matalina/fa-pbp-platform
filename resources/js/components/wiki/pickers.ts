import { reactive } from 'vue';

/**
 * The image and link pickers, shared by the editor's toolbar and its
 * blocks (each block's view asks here; the editor shows the dialog).
 */
export type PickedImage = {
    src: string;
    alt: string;
    unsplash?: { name: string; userUrl: string; photoUrl: string } | null;
};

type Pending<T> = {
    open: boolean;
    resolve: ((value: T | null) => void) | null;
};

export const imagePicker = reactive<
    Pending<PickedImage> & { multiple: boolean }
>({
    open: false,
    resolve: null,
    multiple: false,
});

export function pickImage(): Promise<PickedImage | null> {
    imagePicker.resolve?.(null);

    return new Promise((resolve) => {
        imagePicker.resolve = resolve;
        imagePicker.open = true;
    });
}

export function finishImage(image: PickedImage | null): void {
    const resolve = imagePicker.resolve;
    imagePicker.open = false;
    imagePicker.resolve = null;
    resolve?.(image);
}

export type PickedLink = { href: string; label: string | null };

export const linkPicker = reactive<
    Pending<PickedLink> & { text: string; current: string }
>({
    open: false,
    resolve: null,
    text: '',
    current: '',
});

export function pickLink(
    text: string,
    current = '',
): Promise<PickedLink | null> {
    linkPicker.resolve?.(null);

    return new Promise((resolve) => {
        linkPicker.text = text;
        linkPicker.current = current;
        linkPicker.resolve = resolve;
        linkPicker.open = true;
    });
}

export function finishLink(link: PickedLink | null): void {
    const resolve = linkPicker.resolve;
    linkPicker.open = false;
    linkPicker.resolve = null;
    resolve?.(link);
}

/** A YouTube video id from the addresses people paste. */
export function youtubeId(value: string): string | null {
    const m = value.match(
        /(?:youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/|v\/)|youtu\.be\/)([-\w]{11})/,
    );

    if (m) {
        return m[1];
    }

    return /^[-\w]{11}$/.test(value.trim()) ? value.trim() : null;
}
