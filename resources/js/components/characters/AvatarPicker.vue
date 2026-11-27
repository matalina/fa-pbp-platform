<script setup lang="ts">
import { ref } from 'vue';
import { requestJson } from '@/lib/http';

/**
 * Picks an avatar from the shared uploads library: one of your uploads,
 * or a new one. Avatars show whole in a 2:3 frame.
 */
type UploadCard = { id: number; name: string; url: string; isImage: boolean };

const model = defineModel<string | null>({ required: true });

const props = defineProps<{
    id: string;
    initials: string;
    canUpload: boolean;
    error?: string;
}>();

const choosing = ref(false);
const uploads = ref<UploadCard[] | null>(null);
const busy = ref(false);
const problem = ref<string | null>(null);
const fileInput = ref<HTMLInputElement | null>(null);

async function openLibrary(): Promise<void> {
    choosing.value = !choosing.value;

    if (choosing.value && uploads.value === null) {
        try {
            const all = await requestJson<UploadCard[]>('GET', '/uploads/mine');
            uploads.value = all.filter((u) => u.isImage);
        } catch (e) {
            problem.value = (e as Error).message;
            uploads.value = [];
        }
    }
}

function pick(upload: UploadCard): void {
    model.value = upload.url;
    choosing.value = false;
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
        } else {
            model.value = card.url;
            uploads.value = uploads.value ? [card, ...uploads.value] : null;
        }
    } catch (e) {
        problem.value = (e as Error).message;
    } finally {
        busy.value = false;

        if (fileInput.value) {
            fileInput.value.value = '';
        }
    }
}
</script>

<template>
    <div class="flex flex-wrap items-start gap-4">
        <img
            v-if="model"
            :src="model"
            alt="Current avatar"
            width="120"
            height="180"
            class="aspect-[2/3] w-[120px] flex-none rounded border border-line bg-chip object-contain"
        />
        <div
            v-else
            aria-hidden="true"
            class="flex aspect-[2/3] w-[120px] flex-none items-center justify-center rounded bg-chip font-display text-4xl font-bold text-subtle"
        >
            {{ props.initials }}
        </div>

        <div class="flex min-w-0 flex-1 flex-col gap-2">
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    :aria-expanded="choosing ? 'true' : 'false'"
                    :aria-controls="`${props.id}-library`"
                    class="min-h-11 rounded border border-line bg-surface px-4 text-sm font-semibold text-ink"
                    @click="openLibrary"
                >
                    Choose from your uploads
                </button>
                <label
                    v-if="canUpload"
                    :class="[
                        'flex min-h-11 cursor-pointer items-center rounded border border-line bg-surface px-4 text-sm font-semibold text-ink',
                        busy ? 'opacity-60' : '',
                    ]"
                >
                    {{ busy ? 'Uploading…' : 'Upload an image' }}
                    <input
                        ref="fileInput"
                        type="file"
                        accept="image/*"
                        class="sr-only"
                        :disabled="busy"
                        @change="upload"
                    />
                </label>
                <button
                    v-if="model"
                    type="button"
                    class="min-h-11 rounded px-3 text-sm font-semibold text-link"
                    @click="model = null"
                >
                    Remove
                </button>
            </div>
            <p class="m-0 text-[13px] text-subtle">
                Shown whole in a tall 2:3 frame; 200 × 300 pixels or larger
                works best.
                <template v-if="!canUpload"
                    >Uploading opens once staff approve your account.</template
                >
            </p>
            <p
                v-if="problem || error"
                role="alert"
                class="m-0 text-sm text-destructive"
            >
                {{ problem ?? error }}
            </p>

            <div
                v-if="choosing"
                :id="`${props.id}-library`"
                class="flex flex-wrap gap-2 rounded border border-line p-2"
            >
                <p v-if="uploads === null" class="m-0 text-sm text-subtle">
                    Loading…
                </p>
                <p
                    v-else-if="uploads.length === 0"
                    class="m-0 text-sm text-subtle"
                >
                    You haven’t uploaded any images yet.
                </p>
                <button
                    v-for="u in uploads ?? []"
                    :key="u.id"
                    type="button"
                    :aria-label="`Use ${u.name}`"
                    :aria-pressed="model === u.url ? 'true' : 'false'"
                    :class="[
                        'rounded border-2 p-0.5',
                        model === u.url ? 'border-brand' : 'border-transparent',
                    ]"
                    @click="pick(u)"
                >
                    <img
                        :src="u.url"
                        alt=""
                        class="aspect-[2/3] w-16 rounded bg-chip object-contain"
                        loading="lazy"
                    />
                </button>
            </div>
        </div>
    </div>
</template>
