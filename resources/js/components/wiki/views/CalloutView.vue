<script setup lang="ts">
import { NodeViewContent, NodeViewWrapper, nodeViewProps } from '@tiptap/vue-3';

/** A callout box with an optional label, holding any blocks. */
defineProps(nodeViewProps);
</script>

<template>
    <NodeViewWrapper as="aside" data-type="callout" class="wiki-callout">
        <input
            :value="node.attrs.label"
            placeholder="Label (optional)"
            aria-label="Callout label"
            contenteditable="false"
            class="wiki-callout-label min-h-8 w-full border-0 bg-transparent p-0 outline-none placeholder:text-subtle placeholder:normal-case"
            @input="
                updateAttributes({
                    label: ($event.target as HTMLInputElement).value,
                })
            "
        />
        <NodeViewContent />
    </NodeViewWrapper>
</template>
