<script lang="ts">
// Shared across layout re-mounts so a flash message survives page changes once.
let lastFlash: object | null = null;
</script>

<script setup lang="ts">
import type { SharedData } from '@/types';
import { router, usePage } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, X } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';

interface Toast {
    id: number;
    tone: 'success' | 'error';
    message: string;
}

const page = usePage<SharedData>();
const toasts = ref<Toast[]>([]);
let nextId = 1;

function push(tone: Toast['tone'], message: string | null | undefined) {
    if (!message) {
        return;
    }

    const id = nextId++;
    toasts.value.push({ id, tone, message });
    // Errors stay longer: they usually need to be read and acted on.
    window.setTimeout(() => dismiss(id), tone === 'error' ? 9000 : 5000);
}

function dismiss(id: number) {
    toasts.value = toasts.value.filter((toast) => toast.id !== id);
}

function readFlash() {
    const flash = page.props.flash;

    // Each visit delivers a new flash object; never show the same one twice.
    if (!flash || flash === lastFlash) {
        return;
    }

    lastFlash = flash;
    push('success', flash.success);
    push('error', flash.error);
}

let stop: (() => void) | undefined;

onMounted(() => {
    readFlash();
    // Flash arrives with each visit, including redirects back to the same page.
    stop = router.on('success', readFlash);
});

onBeforeUnmount(() => stop?.());
</script>

<template>
    <div class="no-print pointer-events-none fixed inset-x-0 bottom-0 z-[60] flex flex-col items-center gap-2 p-4 sm:items-end" aria-live="polite">
        <TransitionGroup
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-for="toast in toasts"
                :key="toast.id"
                class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-lg border bg-popover p-3.5 text-sm text-popover-foreground shadow-lg shadow-slate-900/10"
                :role="toast.tone === 'error' ? 'alert' : 'status'"
            >
                <CircleCheck v-if="toast.tone === 'success'" class="mt-0.5 size-4 shrink-0 text-success" aria-hidden="true" />
                <CircleAlert v-else class="mt-0.5 size-4 shrink-0 text-destructive" aria-hidden="true" />
                <p class="min-w-0 flex-1 leading-5">{{ toast.message }}</p>
                <button
                    type="button"
                    class="-m-1 rounded p-1 text-muted-foreground hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    @click="dismiss(toast.id)"
                >
                    <X class="size-4" aria-hidden="true" />
                    <span class="sr-only">Dismiss</span>
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>
