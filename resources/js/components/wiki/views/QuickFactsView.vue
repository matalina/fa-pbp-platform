<script setup lang="ts">
import { NodeViewWrapper, nodeViewProps } from '@tiptap/vue-3';
import { computed } from 'vue';
import type { FactRow } from '@/components/wiki/blocks';
import { pickImage } from '@/components/wiki/pickers';

/**
 * Quick facts: a page's key facts beside the text. Rows can be added,
 * renamed, reordered or removed freely.
 */
const props = defineProps(nodeViewProps);

const list = computed(() => props.node.attrs.rows as FactRow[]);

const rows = (): FactRow[] =>
    (props.node.attrs.rows as FactRow[]).map((r) => ({ ...r }));

function set(index: number, key: keyof FactRow, value: string): void {
    const next = rows();
    next[index][key] = value;
    props.updateAttributes({ rows: next });
}

function add(): void {
    props.updateAttributes({ rows: [...rows(), { label: '', value: '' }] });
}

function remove(index: number): void {
    const next = rows();
    next.splice(index, 1);
    props.updateAttributes({ rows: next });
}

function move(index: number, by: number): void {
    const next = rows();
    const [row] = next.splice(index, 1);
    next.splice(Math.max(0, Math.min(next.length, index + by)), 0, row);
    props.updateAttributes({ rows: next });
}

async function chooseImage(): Promise<void> {
    const image = await pickImage();

    if (image) {
        props.updateAttributes({ image: image.src });
    }
}

const input =
    'min-h-9 min-w-0 rounded border border-line bg-ground px-2 text-[13px] text-ink';
const small =
    'min-h-8 rounded px-2 text-[12px] font-semibold text-link hover:text-link-hover';
</script>

<template>
    <NodeViewWrapper
        class="wiki-facts flex flex-col gap-2"
        contenteditable="false"
    >
        <span class="text-[12px] font-semibold text-subtle"
            >Quick facts (shown beside the text)</span
        >
        <input
            :value="node.attrs.title"
            placeholder="Title (the page title if empty)"
            aria-label="Quick facts title"
            :class="input"
            @input="
                updateAttributes({
                    title: ($event.target as HTMLInputElement).value,
                })
            "
        />
        <div class="flex flex-wrap items-center gap-2">
            <img
                v-if="node.attrs.image"
                :src="node.attrs.image"
                alt=""
                class="h-24 w-auto rounded"
            />
            <button type="button" :class="small" @click="chooseImage">
                {{ node.attrs.image ? 'Replace image' : 'Add an image' }}
            </button>
            <button
                v-if="node.attrs.image"
                type="button"
                :class="small"
                @click="updateAttributes({ image: null })"
            >
                Remove image
            </button>
        </div>
        <ul class="m-0 flex list-none flex-col gap-1.5 p-0">
            <li
                v-for="(row, i) in list"
                :key="i"
                class="flex flex-wrap items-center gap-1"
            >
                <input
                    :value="row.label"
                    placeholder="Label"
                    :aria-label="`Row ${i + 1} label`"
                    :class="[input, 'flex-[1_1_90px] font-semibold']"
                    @input="
                        set(
                            i,
                            'label',
                            ($event.target as HTMLInputElement).value,
                        )
                    "
                />
                <input
                    :value="row.value"
                    placeholder="Value"
                    :aria-label="`Row ${i + 1} value`"
                    :class="[input, 'flex-[2_1_120px]']"
                    @input="
                        set(
                            i,
                            'value',
                            ($event.target as HTMLInputElement).value,
                        )
                    "
                />
                <button
                    type="button"
                    :class="small"
                    :aria-label="`Move row ${i + 1} up`"
                    @click="move(i, -1)"
                >
                    ↑
                </button>
                <button
                    type="button"
                    :class="small"
                    :aria-label="`Remove row ${i + 1}`"
                    @click="remove(i)"
                >
                    ✕
                </button>
            </li>
        </ul>
        <div class="flex gap-1">
            <button type="button" :class="small" @click="add">Add a row</button>
            <button type="button" :class="small" @click="deleteNode()">
                Remove Quick facts
            </button>
        </div>
    </NodeViewWrapper>
</template>
