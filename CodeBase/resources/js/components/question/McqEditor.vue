<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { optionLetter } from '@/lib/format';
import { Check, Plus, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';

/**
 * Answer options for a single-answer MCQ: add/remove options within the
 * configured limits and mark exactly one of them as correct.
 */
const props = defineProps<{
    min: number;
    max: number;
    errors: Record<string, string | undefined>;
}>();

const options = defineModel<{ body: string }[]>('options', { required: true });
const correct = defineModel<number | null>('correct', { required: true });

const canAdd = computed(() => options.value.length < props.max);
const canRemove = computed(() => options.value.length > props.min);

function update(index: number, body: string) {
    options.value = options.value.map((option, position) => (position === index ? { body } : option));
}

function add() {
    if (canAdd.value) {
        options.value = [...options.value, { body: '' }];
    }
}

function remove(index: number) {
    if (!canRemove.value) {
        return;
    }

    options.value = options.value.filter((_, position) => position !== index);

    // Keep the answer key pointing at the same option.
    if (correct.value === index) {
        correct.value = null;
    } else if (correct.value !== null && correct.value > index) {
        correct.value -= 1;
    }
}
</script>

<template>
    <fieldset>
        <legend class="text-sm font-medium">Answer options <span class="text-destructive" aria-hidden="true">*</span></legend>
        <p class="mt-1 text-sm text-muted-foreground">Enter each option, then select the one correct answer.</p>

        <p v-if="errors.correct_option" class="mt-2 text-sm text-destructive" role="alert">{{ errors.correct_option }}</p>
        <p v-if="errors.options" class="mt-2 text-sm text-destructive" role="alert">{{ errors.options }}</p>

        <ul class="mt-3 space-y-2.5">
            <li v-for="(option, index) in options" :key="index">
                <div
                    class="flex items-start gap-2 rounded-lg border p-2 transition-colors sm:gap-3 sm:p-2.5"
                    :class="correct === index ? 'border-emerald-600/50 bg-emerald-600/5' : 'bg-card'"
                >
                    <label
                        class="relative mt-0.5 flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-md border text-sm font-semibold transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                        :class="correct === index ? 'border-emerald-700 bg-emerald-700 text-white' : 'border-input bg-card hover:border-emerald-600 hover:text-emerald-700'"
                        :title="correct === index ? `Option ${optionLetter(index)} is the correct answer` : `Mark option ${optionLetter(index)} as correct`"
                    >
                        <input
                            type="radio"
                            name="correct_option"
                            class="sr-only"
                            :value="index"
                            :checked="correct === index"
                            :aria-label="`Option ${optionLetter(index)} is the correct answer`"
                            @change="correct = index"
                        />
                        <Check v-if="correct === index" class="size-4" aria-hidden="true" />
                        <span v-else aria-hidden="true">{{ optionLetter(index) }}</span>
                    </label>

                    <div class="min-w-0 flex-1">
                        <label :for="`option-${index}`" class="sr-only">Option {{ optionLetter(index) }} text</label>
                        <textarea
                            :id="`option-${index}`"
                            :value="option.body"
                            rows="1"
                            class="field-control min-h-10 resize-none [field-sizing:content]"
                            :placeholder="`Option ${optionLetter(index)}`"
                            maxlength="2000"
                            :aria-invalid="!!errors[`options.${index}.body`]"
                            @input="update(index, ($event.target as HTMLTextAreaElement).value)"
                        />
                        <p v-if="errors[`options.${index}.body`]" class="mt-1 text-sm text-destructive" role="alert">{{ errors[`options.${index}.body`] }}</p>
                        <p v-else-if="correct === index" class="mt-1 text-xs font-medium text-emerald-800 dark:text-emerald-300">Correct answer</p>
                    </div>

                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="mt-0.5 shrink-0 text-muted-foreground"
                        :disabled="!canRemove"
                        :aria-label="`Remove option ${optionLetter(index)}`"
                        :title="canRemove ? `Remove option ${optionLetter(index)}` : `An MCQ needs at least ${min} options`"
                        @click="remove(index)"
                    >
                        <Trash2 aria-hidden="true" />
                    </Button>
                </div>
            </li>
        </ul>

        <div class="mt-3 flex flex-wrap items-center gap-3">
            <Button type="button" variant="outline" size="sm" :disabled="!canAdd" @click="add">
                <Plus aria-hidden="true" />
                Add option
            </Button>
            <span class="text-sm text-muted-foreground">{{ options.length }} of {{ max }} options · minimum {{ min }}</span>
        </div>
    </fieldset>
</template>
