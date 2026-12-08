<script setup lang="ts">
import { formatBytes } from '@/lib/format';
import type { Attachment } from '@/types';
import axios from 'axios';
import { FileText, ImagePlus, LoaderCircle, Paperclip, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

export type WizardAttachment = Attachment & { fresh?: boolean };

/**
 * Uploads question images or teacher reference files.
 *
 * Files go to a private disk through an authenticated endpoint. The server
 * decides the type from the file contents, so the checks here only exist to
 * give faster feedback.
 */
const props = defineProps<{
    kind: 'image' | 'reference';
    limits: { mimes: string[]; max_kb: number };
    /** Remaining slots across all attachment kinds. */
    remaining: number;
    inputId: string;
}>();

const attachments = defineModel<WizardAttachment[]>({ required: true });

const mine = computed(() => attachments.value.filter((attachment) => attachment.kind === props.kind));
const uploading = ref(false);
const progress = ref(0);
const error = ref('');
const input = ref<HTMLInputElement | null>(null);

const accept = computed(() => props.limits.mimes.map((extension) => `.${extension}`).join(','));
const formats = computed(() => [...new Set(props.limits.mimes.map((extension) => (extension === 'jpeg' ? 'jpg' : extension).toUpperCase()))].join(', '));
const maxSize = computed(() => formatBytes(props.limits.max_kb * 1024));

async function upload(file: File) {
    error.value = '';

    const extension = file.name.split('.').pop()?.toLowerCase() ?? '';

    if (!props.limits.mimes.includes(extension)) {
        error.value = `“${file.name}” is not a supported file. Use ${formats.value}.`;

        return;
    }

    if (file.size > props.limits.max_kb * 1024) {
        error.value = `“${file.name}” is ${formatBytes(file.size)}. The limit is ${maxSize.value}.`;

        return;
    }

    const data = new FormData();
    data.append('kind', props.kind);
    data.append('file', file);

    uploading.value = true;
    progress.value = 0;

    try {
        const response = await axios.post<Attachment>(route('question-attachments.store'), data, {
            headers: { Accept: 'application/json' },
            onUploadProgress: (event) => (progress.value = event.total ? Math.round((event.loaded / event.total) * 100) : 0),
        });

        attachments.value = [...attachments.value, { ...response.data, fresh: true }];
    } catch (exception) {
        const response = axios.isAxiosError(exception) ? exception.response : undefined;

        if (response?.status === 422) {
            error.value = response.data?.errors?.file?.[0] ?? response.data?.message ?? 'This file was rejected.';
        } else if (response?.status === 413) {
            error.value = `The file is too large for the server to accept. The limit is ${maxSize.value}.`;
        } else if (response?.status === 429) {
            error.value = 'Too many uploads in a short time. Wait a minute and try again.';
        } else if (response?.status === 419) {
            error.value = 'Your session has expired. Save your work elsewhere, reload the page and sign in again.';
        } else {
            error.value = 'The upload failed. Check your connection and try again.';
        }
    } finally {
        uploading.value = false;
    }
}

async function onSelect(event: Event) {
    const files = Array.from((event.target as HTMLInputElement).files ?? []);

    for (const file of files.slice(0, Math.max(props.remaining, 0))) {
        await upload(file);
    }

    if (files.length > props.remaining) {
        error.value = 'Some files were not uploaded because the attachment limit for a question was reached.';
    }

    if (input.value) {
        input.value.value = '';
    }
}

function remove(attachment: WizardAttachment) {
    attachments.value = attachments.value.filter((item) => item.id !== attachment.id);

    // A file uploaded in this session that is no longer wanted is deleted right away.
    // Files already saved with the question are removed when the question is saved.
    if (attachment.fresh) {
        axios.delete(route('question-attachments.destroy', attachment.id)).catch(() => undefined);
    }
}
</script>

<template>
    <div>
        <ul v-if="mine.length" class="mb-3 grid gap-3" :class="kind === 'image' ? 'grid-cols-2 sm:grid-cols-3' : ''">
            <li v-for="attachment in mine" :key="attachment.id" class="relative">
                <figure v-if="kind === 'image'" class="overflow-hidden rounded-lg border bg-muted/40">
                    <img :src="attachment.url" :alt="attachment.name" class="h-32 w-full object-contain" />
                    <figcaption class="truncate border-t bg-card px-2 py-1.5 text-xs text-muted-foreground" :title="attachment.name">
                        {{ attachment.name }} · {{ formatBytes(attachment.size) }}
                    </figcaption>
                </figure>
                <div v-else class="flex items-center gap-3 rounded-lg border bg-card py-2 pl-3 pr-10 text-sm">
                    <FileText class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <a :href="attachment.url" target="_blank" rel="noopener" class="min-w-0 flex-1 truncate font-medium underline-offset-4 hover:underline">{{ attachment.name }}</a>
                    <span class="shrink-0 text-muted-foreground">{{ formatBytes(attachment.size) }}</span>
                </div>
                <button
                    type="button"
                    class="absolute right-1.5 top-1.5 flex size-7 items-center justify-center rounded-full border bg-card text-muted-foreground shadow-sm transition-colors hover:text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :aria-label="`Remove ${attachment.name}`"
                    @click="remove(attachment)"
                >
                    <X class="size-3.5" aria-hidden="true" />
                </button>
            </li>
        </ul>

        <label
            :for="inputId"
            class="flex cursor-pointer items-center gap-3 rounded-lg border border-dashed border-input px-4 py-3 text-sm transition-colors hover:border-brand hover:bg-brand/5 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
            :class="{ 'pointer-events-none opacity-60': uploading || remaining <= 0 }"
        >
            <LoaderCircle v-if="uploading" class="size-5 shrink-0 animate-spin text-primary" aria-hidden="true" />
            <component :is="kind === 'image' ? ImagePlus : Paperclip" v-else class="size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
            <span class="min-w-0">
                <span class="block font-medium">
                    <template v-if="uploading">Uploading… {{ progress }}%</template>
                    <template v-else-if="remaining <= 0">Attachment limit reached</template>
                    <template v-else>{{ kind === 'image' ? 'Add an image or diagram' : 'Add a reference file' }}</template>
                </span>
                <span class="block text-muted-foreground">{{ formats }} · up to {{ maxSize }} each</span>
            </span>
            <input
                :id="inputId"
                ref="input"
                type="file"
                class="sr-only"
                :accept="accept"
                :multiple="remaining > 1"
                :disabled="uploading || remaining <= 0"
                @change="onSelect"
            />
        </label>

        <p v-if="error" class="mt-2 text-sm text-destructive" role="alert">{{ error }}</p>
    </div>
</template>
