<script setup lang="ts">
import { NodeViewWrapper, nodeViewProps } from '@tiptap/vue-3';
import { computed } from 'vue';
import { pickImage } from '@/components/wiki/pickers';

/** A cover image: as the page's first block it becomes the hero. */
const props = defineProps(nodeViewProps);

async function choose(): Promise<void> {
    const image = await pickImage();

    if (image) {
        props.updateAttributes({ src: image.src, alt: image.alt });
    }
}

const positions = [
    { value: '', label: 'Centre' },
    { value: '50% 20%', label: 'Top' },
    { value: '50% 80%', label: 'Bottom' },
];

const position = computed(() => props.node.attrs.position ?? '');

const small =
    'min-h-9 rounded px-2.5 text-[13px] font-semibold text-link hover:text-link-hover';
</script>

<template>
    <NodeViewWrapper
        class="flex flex-col gap-2 rounded border border-line p-2"
        contenteditable="false"
    >
        <span class="text-[12px] font-semibold text-subtle"
            >Cover image (behind the title when it’s the first block)</span
        >
        <img
            v-if="node.attrs.src"
            :src="node.attrs.src"
            :alt="node.attrs.alt"
            class="h-48 w-full rounded object-cover"
            :style="{ objectPosition: position || '50% 50%' }"
        />
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" :class="small" @click="choose">
                {{ node.attrs.src ? 'Replace' : 'Choose a cover image' }}
            </button>
            <label
                v-if="node.attrs.src"
                class="flex items-center gap-2 text-[13px] text-subtle"
                >Show
                <select
                    :value="position"
                    class="min-h-9 rounded border border-line bg-ground px-2 text-[13px] text-ink"
                    @change="
                        updateAttributes({
                            position:
                                ($event.target as HTMLSelectElement).value ||
                                null,
                        })
                    "
                >
                    <option
                        v-for="p in positions"
                        :key="p.value"
                        :value="p.value"
                    >
                        {{ p.label }}
                    </option>
                </select>
            </label>
            <button type="button" :class="small" @click="deleteNode()">
                Remove
            </button>
        </div>
    </NodeViewWrapper>
</template>
