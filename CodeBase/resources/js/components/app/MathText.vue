<script setup lang="ts">
import { renderMath } from '@/lib/math';
import { onMounted, ref, watch } from 'vue';

/**
 * Plain (escaped) text that may contain LaTeX. The text is written with
 * textContent, never as HTML, and KaTeX then typesets it in place.
 */
const props = defineProps<{ text: string | null | undefined }>();

const element = ref<HTMLElement | null>(null);

function render() {
    if (!element.value) {
        return;
    }

    element.value.textContent = props.text ?? '';
    renderMath(element.value);
}

onMounted(render);
watch(() => props.text, render);
</script>

<template>
    <span ref="element" class="whitespace-pre-line break-words" />
</template>
