<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{ icon?: Component; title: string; description?: string }>();
</script>

<template>
    <div class="flex flex-col items-center px-6 py-14 text-center">
        <div v-if="icon" class="mb-4 flex size-11 items-center justify-center rounded-full bg-muted text-muted-foreground">
            <component :is="icon" class="size-5" aria-hidden="true" />
        </div>
        <h2 class="text-base font-semibold">{{ title }}</h2>
        <p v-if="description" class="mt-1 max-w-md text-sm text-muted-foreground">{{ description }}</p>
        <div v-if="$slots.default" class="mt-5 flex flex-wrap justify-center gap-2">
            <slot />
        </div>
    </div>
</template>
