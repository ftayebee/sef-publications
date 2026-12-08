<script setup lang="ts">
export type BadgeTone = 'neutral' | 'success' | 'warning' | 'danger' | 'info' | 'brand';

withDefaults(defineProps<{ tone?: BadgeTone; dot?: boolean }>(), { tone: 'neutral', dot: false });

const tones: Record<BadgeTone, string> = {
    neutral: 'bg-secondary text-secondary-foreground',
    success: 'bg-emerald-600/10 text-emerald-800 dark:text-emerald-300',
    warning: 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
    danger: 'bg-red-600/10 text-red-700 dark:text-red-300',
    info: 'bg-sky-600/10 text-sky-800 dark:text-sky-300',
    brand: 'bg-navy text-white dark:bg-secondary',
};

const dots: Record<BadgeTone, string> = {
    neutral: 'bg-slate-400',
    success: 'bg-emerald-600',
    warning: 'bg-amber-500',
    danger: 'bg-red-600',
    info: 'bg-sky-600',
    brand: 'bg-brand',
};
</script>

<template>
    <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium" :class="tones[tone]">
        <span v-if="dot" class="size-1.5 rounded-full" :class="dots[tone]" aria-hidden="true" />
        <slot />
    </span>
</template>
