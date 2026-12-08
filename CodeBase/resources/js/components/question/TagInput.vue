<script setup lang="ts">
import { X } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps<{ id: string; max: number; maxLength: number; invalid?: boolean }>();
const tags = defineModel<string[]>({ required: true });

const draft = ref('');

function commit() {
    const value = draft.value.replace(/,/g, ' ').replace(/\s+/g, ' ').trim().slice(0, props.maxLength);
    draft.value = '';

    if (value === '' || tags.value.length >= props.max) {
        return;
    }

    if (!tags.value.some((tag) => tag.toLowerCase() === value.toLowerCase())) {
        tags.value = [...tags.value, value];
    }
}

function remove(index: number) {
    tags.value = tags.value.filter((_, position) => position !== index);
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Enter' || event.key === ',') {
        event.preventDefault();
        commit();
    } else if (event.key === 'Backspace' && draft.value === '' && tags.value.length) {
        remove(tags.value.length - 1);
    }
}
</script>

<template>
    <div
        class="field-control flex h-auto min-h-10 flex-wrap items-center gap-1.5 px-2 py-1.5 focus-within:border-brand focus-within:ring-2 focus-within:ring-ring/30"
        :aria-invalid="invalid"
    >
        <span v-for="(tag, index) in tags" :key="tag" class="inline-flex items-center gap-1 rounded-full bg-secondary py-0.5 pl-2.5 pr-1 text-sm">
            {{ tag }}
            <button
                type="button"
                class="rounded-full p-0.5 text-muted-foreground hover:bg-background hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                :aria-label="`Remove tag ${tag}`"
                @click="remove(index)"
            >
                <X class="size-3" aria-hidden="true" />
            </button>
        </span>
        <input
            :id="id"
            v-model="draft"
            type="text"
            class="min-w-32 flex-1 border-0 bg-transparent p-1 text-[0.9375rem] outline-none placeholder:text-muted-foreground/80 focus:ring-0"
            :placeholder="tags.length >= max ? `Maximum of ${max} tags` : tags.length ? 'Add another…' : 'Type a tag and press Enter'"
            :maxlength="maxLength"
            :disabled="tags.length >= max"
            autocomplete="off"
            @keydown="onKeydown"
            @blur="commit"
        />
    </div>
</template>
