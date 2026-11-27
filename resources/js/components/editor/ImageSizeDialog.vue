<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { requestJson } from '@/lib/http';
import type { UploadCard } from '@/types/forums';

/**
 * The image-size tool (tools.thefirstage.org's ratio tool, in a popup):
 * give an image address, type the width or the height you want, and the
 * other side is worked out in proportion. Inserts [img=WxH]address[/img].
 */
const props = defineProps<{ initialUrl?: string }>();

const emit = defineEmits<{ insert: [code: string]; close: [] }>();

const url = ref(props.initialUrl ?? '');
const natural = ref<{ width: number; height: number } | null>(null);
const width = ref<number | null>(null);
const height = ref<number | null>(null);
const error = ref('');
let token = 0;

// Or pick one of your own uploads.
const mine = ref<UploadCard[]>([]);

onMounted(async () => {
    try {
        const uploads = await requestJson<UploadCard[]>('GET', '/uploads/mine');
        mine.value = uploads.filter((u) => u.isImage).slice(0, 12);
    } catch {
        mine.value = [];
    }
});

function pick(upload: UploadCard): void {
    url.value = new URL(upload.url, window.location.origin).href;
}

watch(
    url,
    (value) => {
        const current = ++token;
        natural.value = null;
        error.value = '';

        if (
            !/^https?:\/\/\S+$/i.test(value.trim()) &&
            !value.trim().startsWith('/')
        ) {
            return;
        }

        const img = new Image();
        img.onload = () => {
            if (current !== token) {
                return;
            }

            natural.value = {
                width: img.naturalWidth,
                height: img.naturalHeight,
            };
            width.value = Math.min(img.naturalWidth, 600);
            height.value = Math.round(
                (width.value * img.naturalHeight) / img.naturalWidth,
            );
        };
        img.onerror = () => {
            if (current === token) {
                error.value =
                    'That image could not be loaded. Check the address.';
            }
        };
        img.src = value.trim();
    },
    { immediate: true },
);

function fromWidth(): void {
    if (natural.value && width.value) {
        height.value = Math.round(
            (width.value * natural.value.height) / natural.value.width,
        );
    }
}

function fromHeight(): void {
    if (natural.value && height.value) {
        width.value = Math.round(
            (height.value * natural.value.width) / natural.value.height,
        );
    }
}

const ready = computed(
    () => natural.value !== null && !!width.value && !!height.value,
);

function insert(): void {
    if (ready.value) {
        emit(
            'insert',
            `[img=${width.value}x${height.value}]${url.value.trim()}[/img]`,
        );
    }
}

const input =
    'min-h-10 w-full rounded border border-line bg-ground px-2.5 text-sm text-ink';
</script>

<template>
    <div
        role="dialog"
        aria-label="Image size"
        class="absolute top-[52px] left-0 z-20 flex w-[min(320px,calc(100vw-48px))] flex-col gap-2.5 rounded border border-line bg-surface p-4 shadow-[0_8px_24px_rgba(0,0,0,0.35)] sm:left-[200px]"
        @keydown.esc="emit('close')"
    >
        <label for="img-url" class="text-[13px] font-semibold"
            >Image address</label
        >
        <input
            id="img-url"
            v-model="url"
            v-focus
            type="url"
            placeholder="https://…"
            :class="input"
        />
        <div v-if="mine.length" class="flex flex-col gap-1.5">
            <span class="text-xs text-subtle">Or pick one of your uploads</span>
            <div class="grid grid-cols-6 gap-1">
                <button
                    v-for="upload in mine"
                    :key="upload.id"
                    type="button"
                    class="aspect-square overflow-hidden rounded border border-line bg-ground p-0"
                    :aria-label="`Use ${upload.name}`"
                    @click="pick(upload)"
                >
                    <img
                        :src="upload.url"
                        alt=""
                        class="size-full object-cover"
                        loading="lazy"
                    />
                </button>
            </div>
        </div>
        <span class="text-[13px] text-subtle" aria-live="polite">
            <template v-if="natural"
                >Original: {{ natural.width }} ×
                {{ natural.height }} px</template
            >
            <template v-else-if="error">{{ error }}</template>
            <template v-else>Paste an image address to see its size.</template>
        </span>
        <div class="flex items-end gap-2">
            <div class="flex flex-1 flex-col gap-1">
                <label for="img-w" class="text-xs text-subtle">Width</label>
                <input
                    id="img-w"
                    v-model.number="width"
                    type="number"
                    min="1"
                    :class="input"
                    @input="fromWidth"
                />
            </div>
            <span class="pb-2.5 text-subtle" aria-hidden="true">×</span>
            <div class="flex flex-1 flex-col gap-1">
                <label for="img-h" class="text-xs text-subtle"
                    >Height (kept in proportion)</label
                >
                <input
                    id="img-h"
                    v-model.number="height"
                    type="number"
                    min="1"
                    :class="input"
                    @input="fromHeight"
                />
            </div>
        </div>
        <div class="flex gap-2">
            <button
                type="button"
                :disabled="!ready"
                class="min-h-10 flex-1 rounded border-0 bg-action text-sm font-semibold text-white disabled:opacity-60"
                @click="insert"
            >
                Insert image
            </button>
            <button
                type="button"
                class="min-h-10 rounded border border-line bg-transparent px-3 text-sm font-semibold text-ink"
                @click="emit('close')"
            >
                Cancel
            </button>
        </div>
    </div>
</template>
