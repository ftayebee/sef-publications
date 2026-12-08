<script setup lang="ts">
import { formatMarks, itemLabel } from '@/lib/format';
import type { PreviewQuestion } from '@/types';
import { Check } from 'lucide-vue-next';
import { computed } from 'vue';
import MathText from './MathText.vue';
import RichContent from './RichContent.vue';

/**
 * Renders a question the way it appears on paper.
 *
 * `showAnswers` is an authoring-only switch: it marks the correct MCQ option
 * and reveals the explanation / marking guidance. Learner-facing surfaces must
 * never pass it (and never receive that data in the first place).
 */
const props = withDefaults(
    defineProps<{
        question: PreviewQuestion;
        number?: number | string | null;
        showAnswers?: boolean;
        /** Marks to print instead of the question's own (set-specific marks). */
        marksOverride?: number | null;
    }>(),
    { number: null, showAnswers: false, marksOverride: null },
);

const hasBody = computed(() => !!props.question.body && props.question.body.replace(/<[^>]*>/g, '').trim() !== '');
const marks = computed(() => props.marksOverride ?? props.question.marks);
const hasNegative = computed(() => props.question.type === 'mcq' && Number(props.question.negative_marks) > 0);
const options = computed(() => props.question.options);
const parts = computed(() => props.question.parts);
</script>

<template>
    <article class="text-[1.0625rem] leading-7 text-foreground" :lang="question.language === 'bn' ? 'bn' : 'en'">
        <div class="flex items-start gap-3">
            <span v-if="number !== null" class="tabular shrink-0 font-semibold">{{ number }}.</span>

            <div class="min-w-0 flex-1">
                <p v-if="question.title" class="mb-1 font-semibold">{{ question.title }}</p>

                <RichContent v-if="hasBody" :html="question.body" />
                <p v-else class="italic text-muted-foreground">The question text will appear here.</p>
            </div>

            <span class="tabular shrink-0 whitespace-nowrap pl-2 text-right text-[0.9375rem] font-semibold" :title="hasNegative ? `Negative marks: ${formatMarks(question.negative_marks)}` : undefined">
                {{ formatMarks(marks) }}
                <span v-if="hasNegative" class="block text-xs font-normal text-muted-foreground">−{{ formatMarks(question.negative_marks) }} if wrong</span>
            </span>
        </div>

        <div :class="number !== null ? 'pl-7' : ''">
            <div v-if="question.images.length" class="mt-4 flex flex-wrap gap-3">
                <img
                    v-for="image in question.images"
                    :key="image.url"
                    :src="image.url"
                    :alt="`Figure for this question: ${image.name}`"
                    class="max-h-72 max-w-full rounded border bg-white object-contain"
                    loading="lazy"
                />
            </div>

            <!-- MCQ options -->
            <ol v-if="question.type === 'mcq' && options.length" class="mt-4 grid gap-x-8 gap-y-2 sm:grid-cols-2">
                <li
                    v-for="(option, index) in options"
                    :key="index"
                    class="flex items-start gap-2.5 rounded-md px-2 py-1"
                    :class="showAnswers && option.is_correct ? 'bg-emerald-600/10 ring-1 ring-emerald-600/30' : ''"
                >
                    <span class="shrink-0 font-medium">({{ itemLabel(index, question.language) }})</span>
                    <MathText v-if="option.body" :text="option.body" class="min-w-0 flex-1" />
                    <span v-else class="flex-1 italic text-muted-foreground">Empty option</span>
                    <span v-if="showAnswers && option.is_correct" class="mt-1 flex shrink-0 items-center gap-1 text-xs font-semibold text-emerald-800 dark:text-emerald-300">
                        <Check class="size-3.5" aria-hidden="true" />
                        Correct
                    </span>
                </li>
            </ol>

            <!-- CQ parts -->
            <ol v-if="question.type === 'cq' && parts.length" class="mt-4 space-y-2.5">
                <li v-for="(part, index) in parts" :key="index" class="flex items-start gap-2.5">
                    <span class="shrink-0 font-medium">({{ itemLabel(index, question.language) }})</span>
                    <MathText v-if="part.body" :text="part.body" class="min-w-0 flex-1" />
                    <span v-else class="flex-1 italic text-muted-foreground">Empty part</span>
                    <span class="tabular shrink-0 pl-2 text-[0.9375rem] font-semibold">{{ formatMarks(part.marks) }}</span>
                </li>
            </ol>

            <!-- Authoring-only material -->
            <div
                v-if="showAnswers && question.explanation"
                class="mt-5 rounded-md border border-dashed border-amber-500/60 bg-amber-500/5 p-4 text-[0.9375rem]"
            >
                <p class="mb-1.5 text-sm font-semibold text-amber-900 dark:text-amber-300">
                    {{ question.type === 'mcq' ? 'Explanation' : 'Answer guidance and marking criteria' }}
                    <span class="font-normal"> · not shown to students</span>
                </p>
                <RichContent :html="question.explanation" />
            </div>
        </div>
    </article>
</template>
