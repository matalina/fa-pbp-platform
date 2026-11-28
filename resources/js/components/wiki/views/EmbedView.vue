<script setup lang="ts">
import { NodeViewWrapper, nodeViewProps } from '@tiptap/vue-3';
import { ref } from 'vue';
import { youtubeId } from '@/components/wiki/pickers';

/** A YouTube video. Readers load it only when they press play. */
const props = defineProps(nodeViewProps);

const address = ref(
    props.node.attrs.id
        ? `https://www.youtube.com/watch?v=${props.node.attrs.id}`
        : '',
);
const problem = ref<string | null>(null);

function apply(): void {
    const id = youtubeId(address.value);
    problem.value = id ? null : 'That isn’t a YouTube address.';

    if (id) {
        props.updateAttributes({ provider: 'youtube', id });
    }
}

const small =
    'min-h-9 rounded px-2.5 text-[13px] font-semibold text-link hover:text-link-hover';
</script>

<template>
    <NodeViewWrapper
        class="flex flex-col gap-2 rounded border border-line p-3"
        contenteditable="false"
    >
        <span class="text-[12px] font-semibold text-subtle">YouTube video</span>
        <p v-if="node.attrs.id" class="m-0 text-[13px]">
            Video {{ node.attrs.id }}: readers press play to load it.
        </p>
        <form class="flex flex-wrap gap-2" @submit.prevent="apply">
            <input
                v-model="address"
                aria-label="YouTube address"
                placeholder="https://www.youtube.com/watch?v=…"
                class="min-h-10 min-w-0 flex-[1_1_240px] rounded border border-line bg-ground px-3 text-sm text-ink"
            />
            <button type="submit" :class="small">Use this video</button>
            <button type="button" :class="small" @click="deleteNode()">
                Remove
            </button>
        </form>
        <p v-if="problem" class="m-0 text-sm text-destructive">
            {{ problem }}
        </p>
    </NodeViewWrapper>
</template>
