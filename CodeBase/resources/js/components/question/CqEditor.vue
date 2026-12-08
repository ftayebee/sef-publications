<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { formatMarks, itemLabel } from '@/lib/format';
import { Plus, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';

/**
 * Structured parts of a creative question, e.g. (a) (b) (c) (d), each with
 * its own text and marks. The total is always the sum of the part marks.
 */
const props = defineProps<{
    max: number;
    maxMarks: number;
    language: string;
    errors: Record<string, string | undefined>;
}>();

const parts = defineModel<{ body: string; marks: number | string }[]>({ required: true });

const canAdd = computed(() => parts.value.length < props.max);
const total = computed(() => parts.value.reduce((sum, part) => sum + (Number(part.marks) || 0), 0));

function update(index: number, changes: Partial<{ body: string; marks: number | string }>) {
    parts.value = parts.value.map((part, position) => (position === index ? { ...part, ...changes } : part));
}

function add() {
    if (canAdd.value) {
        parts.value = [...parts.value, { body: '', marks: 1 }];
    }
}

function remove(index: number) {
    parts.value = parts.value.filter((_, position) => position !== index);
}
</script>

<template>
    <fieldset>
        <legend class="text-sm font-medium">Question parts</legend>
        <p class="mt-1 text-sm text-muted-foreground">
            Break the question into parts, each with its own marks. Leave this empty for a single written question and set the total marks in the next step.
        </p>

        <ul v-if="parts.length" class="mt-3 space-y-2.5">
            <li v-for="(part, index) in parts" :key="index" class="rounded-lg border bg-card p-2.5 sm:p-3">
                <div class="flex items-start gap-2 sm:gap-3">
                    <span class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-md bg-muted text-sm font-semibold" aria-hidden="true">
                        {{ itemLabel(index, language) }}
                    </span>

                    <div class="min-w-0 flex-1">
                        <label :for="`part-${index}`" class="sr-only">Text of part {{ index + 1 }}</label>
                        <textarea
                            :id="`part-${index}`"
                            :value="part.body"
                            rows="2"
                            class="field-control min-h-[4.25rem] resize-y [field-sizing:content]"
                            :placeholder="`Part (${itemLabel(index, language)})`"
                            maxlength="5000"
                            :aria-invalid="!!errors[`parts.${index}.body`]"
                            @input="update(index, { body: ($event.target as HTMLTextAreaElement).value })"
                        />
                        <p v-if="errors[`parts.${index}.body`]" class="mt-1 text-sm text-destructive" role="alert">{{ errors[`parts.${index}.body`] }}</p>
                    </div>

                    <div class="w-20 shrink-0">
                        <label :for="`part-marks-${index}`" class="mb-1 block text-xs font-medium text-muted-foreground">Marks</label>
                        <input
                            :id="`part-marks-${index}`"
                            :value="part.marks"
                            type="number"
                            min="0"
                            :max="maxMarks"
                            step="0.5"
                            inputmode="decimal"
                            class="field-control tabular px-2 text-center"
                            :aria-invalid="!!errors[`parts.${index}.marks`]"
                            @input="update(index, { marks: ($event.target as HTMLInputElement).value })"
                        />
                    </div>

                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="mt-5 shrink-0 text-muted-foreground"
                        :aria-label="`Remove part ${index + 1}`"
                        @click="remove(index)"
                    >
                        <Trash2 aria-hidden="true" />
                    </Button>
                </div>
                <p v-if="errors[`parts.${index}.marks`]" class="mt-1.5 pl-11 text-sm text-destructive sm:pl-12" role="alert">{{ errors[`parts.${index}.marks`] }}</p>
            </li>
        </ul>

        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <Button type="button" variant="outline" size="sm" :disabled="!canAdd" @click="add">
                <Plus aria-hidden="true" />
                Add part
            </Button>
            <p v-if="parts.length" class="text-sm" aria-live="polite">
                <span class="text-muted-foreground">Total marks</span>
                <span class="tabular ml-2 text-base font-semibold">{{ formatMarks(total) }}</span>
            </p>
        </div>
    </fieldset>
</template>
