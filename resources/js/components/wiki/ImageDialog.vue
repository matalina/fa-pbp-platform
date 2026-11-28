<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { finishImage } from '@/components/wiki/pickers';
import type { PickedImage } from '@/components/wiki/pickers';
import { requestJson } from '@/lib/http';
import type { UploadCard } from '@/types/forums';

/**
 * Choosing an image for the block editor: your uploads (or a new one),
 * an image address, or, when it's turned on, a photo from Unsplash,
 * shown from Unsplash's servers with its credit.
 */
const props = defineProps<{ unsplash: boolean }>();

type UnsplashPhoto = {
    id: string;
    thumb: string;
    src: string;
    alt: string;
    name: string;
    userUrl: string;
    photoUrl: string;
    download: string;
};

const dialog = ref<HTMLDialogElement | null>(null);
const tab = ref<'uploads' | 'address' | 'unsplash'>('uploads');
const uploads = ref<UploadCard[] | null>(null);
const busy = ref(false);
const problem = ref<string | null>(null);
const address = ref('');
const alt = ref('');
const query = ref('');
const photos = ref<UnsplashPhoto[]>([]);
const searched = ref(false);

onMounted(async () => {
    dialog.value?.showModal();

    try {
        uploads.value = (
            await requestJson<UploadCard[]>('GET', '/uploads/mine')
        ).filter((u) => u.isImage);
    } catch {
        uploads.value = [];
    }
});

function done(image: PickedImage | null): void {
    dialog.value?.close();
    finishImage(image);
}

async function upload(event: Event): Promise<void> {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (!file) {
        return;
    }

    busy.value = true;
    problem.value = null;

    try {
        const body = new FormData();
        body.append('file', file);
        const card = await requestJson<UploadCard>('POST', '/uploads', body);

        if (!card.isImage) {
            problem.value = 'That file isn’t an image.';

            return;
        }

        done({ src: card.url, alt: alt.value });
    } catch (e) {
        problem.value = (e as Error).message;
    } finally {
        busy.value = false;
    }
}

function useAddress(): void {
    const value = address.value.trim();

    if (!/^(https?:\/\/|\/)/.test(value)) {
        problem.value = 'Give the full address of the image.';

        return;
    }

    done({ src: value, alt: alt.value });
}

async function search(): Promise<void> {
    if (!query.value.trim()) {
        return;
    }

    busy.value = true;
    problem.value = null;

    try {
        const result = await requestJson<{ results: UnsplashPhoto[] }>(
            'GET',
            `/wiki/unsplash?q=${encodeURIComponent(query.value.trim())}`,
        );
        photos.value = result.results;
        searched.value = true;
    } catch (e) {
        problem.value = (e as Error).message;
    } finally {
        busy.value = false;
    }
}

function useUnsplash(photo: UnsplashPhoto): void {
    // Unsplash asks to be told when a photo is used.
    void requestJson('POST', '/wiki/unsplash/used', {
        download: photo.download,
    }).catch(() => undefined);
    done({
        src: photo.src,
        alt: alt.value || photo.alt,
        unsplash: {
            name: photo.name,
            userUrl: photo.userUrl,
            photoUrl: photo.photoUrl,
        },
    });
}

const tabClass = (active: boolean) => [
    'min-h-10 rounded px-3 text-sm font-semibold text-ink',
    active ? 'bg-chip' : 'bg-transparent hover:bg-chip/60',
];
const input =
    'min-h-11 w-full rounded border border-line bg-ground px-3 text-[15px] text-ink';
const button =
    'min-h-11 rounded bg-action px-4 text-sm font-semibold text-white disabled:opacity-60';
const thumbs = 'grid grid-cols-3 gap-1.5 sm:grid-cols-5';
</script>

<template>
    <dialog
        ref="dialog"
        aria-labelledby="image-dialog-title"
        class="m-auto w-[min(720px,calc(100vw-24px))] rounded border border-line bg-surface p-0 text-ink backdrop:bg-black/60"
        @cancel.prevent="done(null)"
    >
        <div class="flex max-h-[85vh] flex-col gap-3 overflow-y-auto p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 id="image-dialog-title" class="fa-heading m-0 text-[22px]">
                    Choose an image
                </h2>
                <button
                    type="button"
                    class="min-h-10 rounded px-3 text-sm font-semibold text-link"
                    @click="done(null)"
                >
                    Cancel
                </button>
            </div>
            <div role="tablist" aria-label="Where from" class="flex gap-1">
                <button
                    type="button"
                    role="tab"
                    :aria-selected="tab === 'uploads' ? 'true' : 'false'"
                    :class="tabClass(tab === 'uploads')"
                    @click="tab = 'uploads'"
                >
                    Uploads
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="tab === 'address' ? 'true' : 'false'"
                    :class="tabClass(tab === 'address')"
                    @click="tab = 'address'"
                >
                    Address
                </button>
                <button
                    v-if="props.unsplash"
                    type="button"
                    role="tab"
                    :aria-selected="tab === 'unsplash' ? 'true' : 'false'"
                    :class="tabClass(tab === 'unsplash')"
                    @click="tab = 'unsplash'"
                >
                    Unsplash
                </button>
            </div>

            <label class="flex flex-col gap-1 text-[13px] font-semibold"
                >Alt text: what the image shows, for screen readers
                <input v-model="alt" :class="input" />
            </label>

            <template v-if="tab === 'uploads'">
                <label class="flex flex-col gap-1 text-[13px] font-semibold"
                    >Upload a new image
                    <input
                        type="file"
                        accept="image/*"
                        :disabled="busy"
                        class="text-sm"
                        @change="upload"
                    />
                </label>
                <p v-if="uploads === null" class="m-0 text-sm text-subtle">
                    Loading your uploads…
                </p>
                <p
                    v-else-if="uploads.length === 0"
                    class="m-0 text-sm text-subtle"
                >
                    You haven’t uploaded any images yet.
                </p>
                <div v-else :class="thumbs">
                    <button
                        v-for="u in uploads"
                        :key="u.id"
                        type="button"
                        class="aspect-square overflow-hidden rounded border border-line bg-ground p-0"
                        :aria-label="`Use ${u.name}`"
                        @click="done({ src: u.url, alt })"
                    >
                        <img
                            :src="u.url"
                            alt=""
                            loading="lazy"
                            class="size-full object-cover"
                        />
                    </button>
                </div>
            </template>

            <form
                v-else-if="tab === 'address'"
                class="flex flex-col gap-2"
                @submit.prevent="useAddress"
            >
                <label class="flex flex-col gap-1 text-[13px] font-semibold"
                    >Image address
                    <input
                        v-model="address"
                        type="url"
                        placeholder="https://…"
                        :class="input"
                    />
                </label>
                <button type="submit" :class="[button, 'self-start']">
                    Use this image
                </button>
            </form>

            <template v-else>
                <form class="flex gap-2" @submit.prevent="search">
                    <label for="unsplash-q" class="sr-only"
                        >Search Unsplash</label
                    >
                    <input
                        id="unsplash-q"
                        v-model="query"
                        type="search"
                        placeholder="Search free photos"
                        :class="input"
                    />
                    <button type="submit" :class="button" :disabled="busy">
                        Search
                    </button>
                </form>
                <p
                    v-if="searched && photos.length === 0"
                    class="m-0 text-sm text-subtle"
                >
                    No photos found.
                </p>
                <div :class="thumbs">
                    <button
                        v-for="p in photos"
                        :key="p.id"
                        type="button"
                        class="flex flex-col gap-1 overflow-hidden rounded border border-line bg-ground p-0 text-left"
                        :aria-label="`Use the photo by ${p.name}`"
                        @click="useUnsplash(p)"
                    >
                        <img
                            :src="p.thumb"
                            :alt="p.alt"
                            loading="lazy"
                            class="aspect-square w-full object-cover"
                        />
                        <span
                            class="truncate px-1.5 pb-1 text-[11px] text-subtle"
                            >{{ p.name }}</span
                        >
                    </button>
                </div>
                <p class="m-0 text-[12px] text-subtle">
                    Photos from Unsplash are shown from Unsplash’s servers and
                    carry a credit to the photographer.
                </p>
            </template>

            <p v-if="problem" class="m-0 text-sm text-destructive">
                {{ problem }}
            </p>
        </div>
    </dialog>
</template>
