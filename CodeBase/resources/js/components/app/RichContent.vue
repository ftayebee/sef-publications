<script setup lang="ts">
import { renderMath } from '@/lib/math';
import { nextTick, onMounted, ref, watch } from 'vue';

/**
 * Renders rich text that was sanitized on the server (App\Support\RichText)
 * and typesets any LaTeX it contains.
 */
const props = defineProps<{ html: string | null | undefined }>();

const element = ref<HTMLElement | null>(null);

async function typeset() {
    await nextTick();
    renderMath(element.value);
}

onMounted(typeset);
watch(() => props.html, typeset);
</script>

<template>
    <div ref="element" class="rich-content" v-html="html ?? ''" />
</template>
