<script setup lang="ts">
import { typeLabels, typeNames } from '@/lib/format';
import type { QuestionType } from '@/types';
import Badge from './Badge.vue';

defineProps<{ type: QuestionType }>();
</script>

<template>
    <Badge :tone="type === 'mcq' ? 'info' : 'brand'" :title="typeNames[type]">{{ typeLabels[type] }}</Badge>
</template>
