<script setup lang="ts">
import { statusLabels } from '@/lib/format';
import type { ContentStatus } from '@/types';
import { computed } from 'vue';
import Badge, { type BadgeTone } from './Badge.vue';

const props = defineProps<{ status: ContentStatus; archived?: boolean }>();

const tones: Record<ContentStatus, BadgeTone> = {
    draft: 'neutral',
    pending: 'warning',
    approved: 'success',
    rejected: 'danger',
};

const tone = computed<BadgeTone>(() => (props.archived ? 'neutral' : tones[props.status]));
</script>

<template>
    <span class="inline-flex flex-wrap items-center gap-1">
        <Badge :tone="tone" dot>{{ statusLabels[status] }}</Badge>
        <Badge v-if="archived" tone="neutral">Archived</Badge>
    </span>
</template>
