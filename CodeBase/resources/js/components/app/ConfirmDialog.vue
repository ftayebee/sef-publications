<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { LoaderCircle } from 'lucide-vue-next';

withDefaults(
    defineProps<{
        open: boolean;
        title: string;
        description?: string;
        confirmLabel?: string;
        cancelLabel?: string;
        destructive?: boolean;
        processing?: boolean;
    }>(),
    { confirmLabel: 'Confirm', cancelLabel: 'Cancel', destructive: false, processing: false },
);

const emit = defineEmits<{ 'update:open': [value: boolean]; confirm: [] }>();
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription class="text-[0.9375rem] leading-6">
                    <slot>{{ description }}</slot>
                </DialogDescription>
            </DialogHeader>
            <slot name="body" />
            <DialogFooter class="gap-2 sm:gap-2">
                <Button type="button" variant="outline" :disabled="processing" @click="emit('update:open', false)">{{ cancelLabel }}</Button>
                <Button type="button" :variant="destructive ? 'destructive' : 'default'" :disabled="processing" @click="emit('confirm')">
                    <LoaderCircle v-if="processing" class="animate-spin" aria-hidden="true" />
                    {{ confirmLabel }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
