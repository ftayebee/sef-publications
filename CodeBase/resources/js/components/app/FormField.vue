<script setup lang="ts">
defineProps<{ label?: string; for?: string; error?: string; hint?: string; required?: boolean; optional?: boolean }>();
</script>

<template>
    <div class="grid gap-1.5">
        <div v-if="label || $slots.label" class="flex items-baseline justify-between gap-3">
            <label :for="$props.for" class="text-sm font-medium">
                <slot name="label">{{ label }}</slot>
                <span v-if="required" class="text-destructive" aria-hidden="true"> *</span>
            </label>
            <span v-if="optional" class="text-xs text-muted-foreground">Optional</span>
        </div>
        <slot />
        <p v-if="error" class="text-sm text-destructive" role="alert">{{ error }}</p>
        <p v-else-if="hint || $slots.hint" class="text-sm text-muted-foreground">
            <slot name="hint">{{ hint }}</slot>
        </p>
    </div>
</template>
