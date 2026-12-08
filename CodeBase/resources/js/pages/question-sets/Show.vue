<script setup lang="ts">
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import FormField from '@/components/app/FormField.vue';
import QuestionPreview from '@/components/app/QuestionPreview.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, formatMarks } from '@/lib/format';
import type { BreadcrumbItem, PreviewQuestion, QuestionDetail, QuestionSetSummary, Ref, SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, Eye, EyeOff, Layers, LoaderCircle, Pencil, Printer, Send, Trash2, XCircle } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface SetItem {
    id: number;
    question_id: number;
    marks: number | null;
    published: boolean;
    question: QuestionDetail | { id: number; code: string; hidden: true };
}

const props = defineProps<{
    set: QuestionSetSummary & {
        description: string | null;
        review_feedback: string | null;
        reviewer: Ref | null;
        reviewed_at: string | null;
        items: SetItem[];
    };
}>();

const page = usePage<SharedData>();
const isAdmin = computed(() => page.props.auth.user.role === 'admin');
const showAnswers = ref(false);

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Question Sets', href: '/question-sets' },
    { title: props.set.code, href: '#' },
]);

const isHidden = (question: SetItem['question']): question is { id: number; code: string; hidden: true } => 'hidden' in question;

function toPreview(question: QuestionDetail): PreviewQuestion {
    return {
        type: question.type,
        language: question.language,
        title: question.title,
        body: question.body,
        options: question.options,
        parts: question.parts,
        marks: question.marks,
        negative_marks: question.negative_marks,
        explanation: question.explanation,
        images: question.attachments.filter((attachment) => attachment.kind === 'image').map((attachment) => ({ url: attachment.url, name: attachment.name })),
    };
}

const counts = computed(() => {
    const visible = props.set.items.filter((item) => !isHidden(item.question)).map((item) => item.question as QuestionDetail);

    return { mcq: visible.filter((question) => question.type === 'mcq').length, cq: visible.filter((question) => question.type === 'cq').length };
});

const unpublished = computed(() => props.set.items.filter((item) => !item.published));

/* ---- Actions ---------------------------------------------------------- */

const processing = ref<string | null>(null);
const confirmDelete = ref(false);

function post(name: 'question-sets.submit' | 'question-sets.approve') {
    router.post(route(name, props.set.id), {}, { preserveScroll: true, onStart: () => (processing.value = name), onFinish: () => (processing.value = null) });
}

function destroy() {
    router.delete(route('question-sets.destroy', props.set.id), {
        onStart: () => (processing.value = 'delete'),
        onFinish: () => (processing.value = null),
    });
}

const rejecting = ref(false);
const rejectForm = useForm({ feedback: '' });

function reject() {
    rejectForm.post(route('question-sets.reject', props.set.id), {
        preserveScroll: true,
        onSuccess: () => {
            rejecting.value = false;
            rejectForm.reset();
        },
    });
}

const print = () => window.print();
</script>

<template>
    <Head :title="set.title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="no-print flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="text-2xl font-semibold tracking-tight">{{ set.title }}</h1>
                    <StatusBadge :status="set.status" />
                </div>
                <p class="mt-1 text-[0.9375rem] text-muted-foreground">
                    <span class="tabular">{{ set.code }}</span> · {{ set.category?.name }} · {{ set.subject?.name }}
                    <template v-if="set.chapter"> · {{ set.chapter.name }}</template>
                    · by {{ set.creator?.name }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" @click="print">
                    <Printer aria-hidden="true" />
                    Print
                </Button>
                <Button v-if="set.can.delete" variant="outline" :disabled="processing !== null" @click="confirmDelete = true">
                    <Trash2 aria-hidden="true" />
                    Delete
                </Button>
                <Button v-if="set.can.update" variant="outline" as-child>
                    <Link :href="route('question-sets.edit', set.id)">
                        <Pencil aria-hidden="true" />
                        Edit
                    </Link>
                </Button>
                <Button v-if="set.can.submit" :disabled="processing !== null || set.items_count === 0 || unpublished.length > 0" @click="post('question-sets.submit')">
                    <LoaderCircle v-if="processing === 'question-sets.submit'" class="animate-spin" aria-hidden="true" />
                    <Send v-else aria-hidden="true" />
                    {{ isAdmin ? 'Approve set' : set.status === 'rejected' ? 'Resubmit for review' : 'Submit for review' }}
                </Button>
            </div>
        </div>

        <div v-if="set.status === 'rejected' && set.review_feedback" class="no-print rounded-lg border border-red-600/30 bg-red-600/5 p-4 md:p-5" role="note">
            <p class="flex items-center gap-2 text-sm font-semibold text-red-800 dark:text-red-300">
                <CircleAlert class="size-4" aria-hidden="true" />
                Rejected by {{ set.reviewer?.name ?? 'a reviewer' }} on {{ formatDateTime(set.reviewed_at) }}
            </p>
            <p class="mt-2 whitespace-pre-line text-[0.9375rem] leading-6">{{ set.review_feedback }}</p>
        </div>

        <div v-if="unpublished.length" class="no-print rounded-lg border border-amber-500/40 bg-amber-500/10 p-4 text-[0.9375rem] leading-6" role="status">
            {{ unpublished.length }} {{ unpublished.length === 1 ? 'question in this set is' : 'questions in this set are' }} no longer approved. Edit the set and remove
            {{ unpublished.length === 1 ? 'it' : 'them' }} before submitting.
        </div>

        <!-- Review decision -->
        <section v-if="set.can.review" class="panel no-print" aria-labelledby="review-heading">
            <header class="border-b px-5 py-4">
                <h2 id="review-heading" class="font-semibold">Review this question set</h2>
                <p class="text-sm text-muted-foreground">Submitted by {{ set.creator?.name }} on {{ formatDateTime(set.submitted_at) }}.</p>
            </header>
            <div class="p-5">
                <div v-if="!rejecting" class="flex flex-col gap-3 sm:flex-row">
                    <Button :disabled="processing !== null" @click="post('question-sets.approve')">
                        <LoaderCircle v-if="processing === 'question-sets.approve'" class="animate-spin" aria-hidden="true" />
                        <CircleCheck v-else aria-hidden="true" />
                        Approve set
                    </Button>
                    <Button variant="outline" class="text-destructive hover:text-destructive" :disabled="processing !== null" @click="rejecting = true">
                        <XCircle aria-hidden="true" />
                        Reject with feedback
                    </Button>
                </div>
                <form v-else class="grid max-w-2xl gap-4" @submit.prevent="reject">
                    <FormField label="Feedback for the author" for="set-feedback" :error="rejectForm.errors.feedback" required>
                        <textarea id="set-feedback" v-model="rejectForm.feedback" rows="3" class="field-control" maxlength="2000" :aria-invalid="!!rejectForm.errors.feedback" autofocus />
                    </FormField>
                    <div class="flex flex-col gap-3 sm:flex-row">
                        <Button type="submit" variant="destructive" :disabled="rejectForm.processing">
                            <LoaderCircle v-if="rejectForm.processing" class="animate-spin" aria-hidden="true" />
                            Reject set
                        </Button>
                        <Button type="button" variant="ghost" @click="rejecting = false">Cancel</Button>
                    </div>
                </form>
            </div>
        </section>

        <!-- The paper -->
        <section class="panel print:border-0 print:shadow-none" aria-labelledby="paper-heading">
            <header class="no-print flex flex-col gap-3 border-b px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="paper-heading" class="font-semibold">Set preview</h2>
                    <p class="tabular text-sm text-muted-foreground">
                        {{ set.items_count }} {{ set.items_count === 1 ? 'question' : 'questions' }} ({{ counts.mcq }} MCQ, {{ counts.cq }} CQ) · {{ formatMarks(set.total_marks) }} marks
                    </p>
                </div>
                <Button variant="outline" size="sm" class="shrink-0" :aria-pressed="showAnswers" @click="showAnswers = !showAnswers">
                    <component :is="showAnswers ? EyeOff : Eye" aria-hidden="true" />
                    {{ showAnswers ? 'Hide answers and notes' : 'Show answers and notes' }}
                </Button>
            </header>

            <div class="mx-auto max-w-4xl px-5 py-6 md:px-10 md:py-10">
                <div class="border-b pb-5 text-center">
                    <p class="text-xl font-semibold tracking-tight">{{ set.title }}</p>
                    <p class="mt-1 text-[0.9375rem] text-muted-foreground">
                        {{ set.subject?.name }}<template v-if="set.chapter"> · {{ set.chapter.name }}</template> · {{ set.category?.name }}
                    </p>
                    <p class="tabular mt-1 text-[0.9375rem] font-medium">Full marks: {{ formatMarks(set.total_marks) }}</p>
                    <p v-if="set.description" class="mx-auto mt-3 max-w-2xl whitespace-pre-line text-[0.9375rem] leading-6 text-muted-foreground">{{ set.description }}</p>
                </div>

                <ol v-if="set.items.length" class="divide-y">
                    <li v-for="(item, index) in set.items" :key="item.id" class="break-inside-avoid py-6">
                        <p v-if="isHidden(item.question)" class="text-[0.9375rem] italic text-muted-foreground">
                            {{ index + 1 }}. {{ item.question.code }} is no longer available and will not appear in this set.
                        </p>
                        <template v-else>
                            <QuestionPreview :question="toPreview(item.question)" :number="index + 1" :show-answers="showAnswers" :marks-override="item.marks" />
                            <p v-if="!item.published" class="no-print mt-2 pl-7 text-sm font-medium text-amber-700 dark:text-amber-300">This question is no longer approved.</p>
                        </template>
                    </li>
                </ol>

                <div v-else class="flex flex-col items-center py-14 text-center">
                    <div class="mb-3 flex size-11 items-center justify-center rounded-full bg-muted text-muted-foreground">
                        <Layers class="size-5" aria-hidden="true" />
                    </div>
                    <p class="font-semibold">This set has no questions yet</p>
                    <Button v-if="set.can.update" as-child class="mt-4">
                        <Link :href="route('question-sets.edit', set.id)">Add questions</Link>
                    </Button>
                </div>
            </div>
        </section>

        <ConfirmDialog v-model:open="confirmDelete" title="Delete this question set?" confirm-label="Delete set" destructive :processing="processing === 'delete'" @confirm="destroy">
            “{{ set.title }}” will be removed. The questions in it stay in the question bank.
        </ConfirmDialog>
    </AppLayout>
</template>
