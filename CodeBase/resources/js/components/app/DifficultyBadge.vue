<script setup lang="ts">
import { difficultyLabels } from '@/lib/format';
import type { Difficulty } from '@/types';

defineProps<{ difficulty: Difficulty }>();

const levels: Record<Difficulty, number> = { easy: 1, medium: 2, hard: 3 };
</script>

<template>
    <span class="inline-flex items-center gap-1.5 whitespace-nowrap text-sm">
        <span class="flex items-end gap-0.5" aria-hidden="true">
            <span
                v-for="level in 3"
                :key="level"
                class="w-1 rounded-sm"
                :class="[level <= levels[difficulty] ? 'bg-foreground/70' : 'bg-input', level === 1 ? 'h-1.5' : level === 2 ? 'h-2.5' : 'h-3.5']"
            />
        </span>
        {{ difficultyLabels[difficulty] }}
    </span>
</template>
