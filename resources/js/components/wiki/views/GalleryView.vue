<script setup lang="ts">
import { NodeViewWrapper, nodeViewProps } from '@tiptap/vue-3';
import { computed } from 'vue';
import type { GalleryImage } from '@/components/wiki/blocks';
import { pickImage } from '@/components/wiki/pickers';

/** A grid of images: add, reorder or remove them. */
const props = defineProps(nodeViewProps);

const list = computed(() => props.node.attrs.images as GalleryImage[]);

const images = (): GalleryImage[] => [
    ...(props.node.attrs.images as GalleryImage[]),
];

async function add(): Promise<void> {
    const image = await pickImage();

    if (image) {
        props.updateAttributes({
            images: [...images(), { src: image.src, alt: image.alt }],
        });
    }
}

function remove(index: number): void {
    const next = images();
    next.splice(index, 1);
    props.updateAttributes({ images: next });
}

function move(index: number, by: number): void {
    const next = images();
    const [item] = next.splice(index, 1);
    next.splice(Math.max(0, Math.min(next.length, index + by)), 0, item);
    props.updateAttributes({ images: next });
}

function setAlt(index: number, alt: string): void {
    const next = images();
    next[index] = { ...next[index], alt };
    props.updateAttributes({ images: next });
}

const small =
    'min-h-8 rounded px-2 text-[12px] font-semibold text-link hover:text-link-hover';
</script>

<template>
    <NodeViewWrapper
        class="flex flex-col gap-2 rounded border border-line p-2"
        contenteditable="false"
    >
        <span class="text-[12px] font-semibold text-subtle">Gallery</span>
        <ul class="m-0 grid list-none grid-cols-2 gap-2 p-0 sm:grid-cols-4">
            <li
                v-for="(image, i) in list"
                :key="`${image.src}-${i}`"
                class="flex flex-col gap-1"
            >
                <img
                    :src="image.src"
                    :alt="image.alt"
                    class="h-28 w-full rounded object-cover"
                />
                <input
                    :value="image.alt"
                    :aria-label="`Alt text for image ${i + 1}`"
                    placeholder="Alt text"
                    class="min-h-8 rounded border border-line bg-ground px-2 text-[12px] text-ink"
                    @input="
                        setAlt(i, ($event.target as HTMLInputElement).value)
                    "
                />
                <div class="flex flex-wrap">
                    <button
                        type="button"
                        :class="small"
                        :aria-label="`Move image ${i + 1} earlier`"
                        @click="move(i, -1)"
                    >
                        ←
                    </button>
                    <button
                        type="button"
                        :class="small"
                        :aria-label="`Move image ${i + 1} later`"
                        @click="move(i, 1)"
                    >
                        →
                    </button>
                    <button type="button" :class="small" @click="remove(i)">
                        Remove
                    </button>
                </div>
            </li>
        </ul>
        <div class="flex gap-1">
            <button type="button" :class="small" @click="add">
                Add an image
            </button>
            <button type="button" :class="small" @click="deleteNode()">
                Remove gallery
            </button>
        </div>
    </NodeViewWrapper>
</template>
