<script setup lang="ts">
import { NodeViewWrapper, nodeViewProps } from '@tiptap/vue-3';

/** Custom HTML (Wiki editors only). Scripts and tracking go when you save. */
defineProps(nodeViewProps);
</script>

<template>
    <NodeViewWrapper
        class="flex flex-col gap-2 rounded border border-dashed border-line p-3"
        contenteditable="false"
    >
        <label class="flex flex-col gap-1 text-[12px] font-semibold text-subtle"
            >HTML block (scripts and tracking code are removed when you save)
            <textarea
                :value="node.attrs.source"
                rows="6"
                spellcheck="false"
                class="w-full rounded border border-line bg-ground p-2 font-mono text-[13px] text-ink"
                @input="
                    updateAttributes({
                        source: ($event.target as HTMLTextAreaElement).value,
                    })
                "
            />
        </label>
        <button
            type="button"
            class="min-h-9 self-start rounded px-2.5 text-[13px] font-semibold text-link"
            @click="deleteNode()"
        >
            Remove
        </button>
    </NodeViewWrapper>
</template>
