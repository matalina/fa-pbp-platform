<script setup lang="ts">
import { NodeViewWrapper, nodeViewProps } from '@tiptap/vue-3';
import { pickImage } from '@/components/wiki/pickers';

/** An image with its alt text and caption; Unsplash photos keep their credit. */
const props = defineProps(nodeViewProps);

async function replace(): Promise<void> {
    const image = await pickImage();

    if (image) {
        props.updateAttributes({
            src: image.src,
            alt: image.alt || props.node.attrs.alt,
            unsplashName: image.unsplash?.name ?? null,
            unsplashUser: image.unsplash?.userUrl ?? null,
            unsplashPhoto: image.unsplash?.photoUrl ?? null,
        });
    }
}

const input =
    'min-h-10 w-full rounded border border-line bg-ground px-3 text-sm text-ink';
const small =
    'min-h-9 rounded px-2.5 text-[13px] font-semibold text-link hover:text-link-hover';
</script>

<template>
    <NodeViewWrapper
        as="figure"
        data-type="image"
        class="flex flex-col gap-2 rounded border border-line p-2"
        contenteditable="false"
    >
        <img
            v-if="node.attrs.src"
            :src="node.attrs.src"
            :alt="node.attrs.alt"
            class="max-h-[420px] w-auto self-start"
        />
        <button v-else type="button" :class="small" @click="replace">
            Choose an image
        </button>
        <p v-if="node.attrs.unsplashName" class="m-0 text-[13px] text-subtle">
            Photo by {{ node.attrs.unsplashName }} on Unsplash (the credit is
            added for you)
        </p>
        <div class="grid gap-2 sm:grid-cols-2">
            <label
                class="flex flex-col gap-1 text-[12px] font-semibold text-subtle"
                >Alt text (what the image shows)
                <input
                    :value="node.attrs.alt"
                    :class="input"
                    @input="
                        updateAttributes({
                            alt: ($event.target as HTMLInputElement).value,
                        })
                    "
            /></label>
            <label
                class="flex flex-col gap-1 text-[12px] font-semibold text-subtle"
                >Caption
                <input
                    :value="node.attrs.caption"
                    :class="input"
                    @input="
                        updateAttributes({
                            caption: ($event.target as HTMLInputElement).value,
                        })
                    "
            /></label>
        </div>
        <div class="flex gap-1">
            <button type="button" :class="small" @click="replace">
                Replace
            </button>
            <button type="button" :class="small" @click="deleteNode()">
                Remove
            </button>
        </div>
    </NodeViewWrapper>
</template>
