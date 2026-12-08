<script setup lang="ts">
import ActivityFeed from '@/components/app/ActivityFeed.vue';
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import DifficultyBadge from '@/components/app/DifficultyBadge.vue';
import FormField from '@/components/app/FormField.vue';
import QuestionPreview from '@/components/app/QuestionPreview.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import TypeBadge from '@/components/app/TypeBadge.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBytes, formatDateTime, formatMarks } from '@/lib/format';
import type { ActivityEntry, BreadcrumbItem, PreviewQuestion, QuestionDetail, SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Archive, ArchiveRestore, CircleAlert, CircleCheck, Copy, Eye, EyeOff, FileText, LoaderCircle, Pencil, Send, XCircle } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    question: QuestionDetail;
    activities: ActivityEntry[];
    sees_history: boolean;
    set_count: number;
}>();

const page = usePage<SharedData>();
const isAdmin = computed(() => page.props.auth.user.role === 'admin');
const can = computed(() => props.question.can!);

// "Preview as student" from the question bank opens this page in the learner view.
const studentView = ref(new URLSearchParams(window.location.search).get('view') === 'student');

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Question Bank', href: '/questions' },
    { title: props.question.code, href: '#' },
]);

const preview = computed<PreviewQuestion>(() => ({
    type: props.question.type,
    language: props.question.language,
    title: props.question.title,
    body: props.question.body,
    options: props.question.options,
    parts: props.question.parts,
    marks: props.question.marks,
    negative_marks: props.question.negative_marks,
    explanation: props.question.explanation,
    images: props.question.attachments.filter((attachment) => attachment.kind === 'image').map((attachment) => ({ url: attachment.url, name: attachment.name })),
}));

const references = computed(() => props.question.attachments.filter((attachment) => attachment.kind === 'reference'));

/* ---- Actions ---------------------------------------------------------- */

const processing = ref<string | null>(null);
const confirmArchive = ref(false);

function act(name: 'questions.submit' | 'questions.restore' | 'questions.duplicate' | 'questions.archive' | 'questions.approve') {
    router.post(
        route(name, props.question.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (processing.value = name),
            onFinish: () => {
                processing.value = null;
                confirmArchive.value = false;
            },
        },
    );
}

/* ---- Review ----------------------------------------------------------- */

const rejecting = ref(false);
const rejectForm = useForm({ feedback: '' });

function reject() {
    rejectForm.post(route('questions.reject', props.question.id), {
        preserveScroll: true,
        onSuccess: () => {
            rejecting.value = false;
            rejectForm.reset();
        },
    });
}
</script>

<template>
    <Head :title="question.code" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <!-- Header -->
        <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="tabular text-2xl font-semibold tracking-tight">{{ question.code }}</h1>
                    <TypeBadge :type="question.type" />
                    <StatusBadge :status="question.status" :archived="question.archived" />
                </div>
                <p class="mt-1 text-[0.9375rem] text-muted-foreground">
                    {{ question.category?.name }} · {{ question.subject?.name }} · {{ question.chapter?.name }}
                </p>
            </div>

            <div class="no-print flex flex-wrap items-center gap-2">
                <Button v-if="can.duplicate" variant="outline" :disabled="processing !== null" @click="act('questions.duplicate')">
                    <LoaderCircle v-if="processing === 'questions.duplicate'" class="animate-spin" aria-hidden="true" />
                    <Copy v-else aria-hidden="true" />
                    Duplicate
                </Button>
                <Button v-if="can.archive" variant="outline" :disabled="processing !== null" @click="confirmArchive = true">
                    <Archive aria-hidden="true" />
                    Archive
                </Button>
                <Button v-if="can.restore" variant="outline" :disabled="processing !== null" @click="act('questions.restore')">
                    <ArchiveRestore aria-hidden="true" />
                    Restore
                </Button>
                <Button v-if="can.update" variant="outline" as-child>
                    <Link :href="route('questions.edit', question.id)">
                        <Pencil aria-hidden="true" />
                        Edit
                    </Link>
                </Button>
                <Button v-if="can.submit" :disabled="processing !== null" @click="act('questions.submit')">
                    <LoaderCircle v-if="processing === 'questions.submit'" class="animate-spin" aria-hidden="true" />
                    <Send v-else aria-hidden="true" />
                    {{ isAdmin ? 'Publish' : question.status === 'rejected' ? 'Resubmit for review' : 'Submit for review' }}
                </Button>
            </div>
        </div>

        <!-- Reviewer feedback for the author -->
        <div v-if="question.status === 'rejected' && question.review_feedback && sees_history" class="rounded-lg border border-red-600/30 bg-red-600/5 p-4 md:p-5" role="note">
            <p class="flex items-center gap-2 text-sm font-semibold text-red-800 dark:text-red-300">
                <CircleAlert class="size-4" aria-hidden="true" />
                Rejected by {{ question.reviewer?.name ?? 'a reviewer' }} on {{ formatDateTime(question.reviewed_at) }}
            </p>
            <p class="mt-2 whitespace-pre-line text-[0.9375rem] leading-6">{{ question.review_feedback }}</p>
            <p v-if="can.update" class="mt-3 text-sm text-muted-foreground">
                <Link :href="route('questions.edit', question.id)" class="font-medium text-primary underline underline-offset-4">Edit the question</Link>
                to address the feedback, then resubmit it.
            </p>
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0 space-y-6">
                <!-- Preview -->
                <section class="panel" aria-labelledby="preview-heading">
                    <header class="flex flex-col gap-3 border-b px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 id="preview-heading" class="font-semibold">{{ studentView ? 'Student view' : 'Authoring preview' }}</h2>
                            <p class="text-sm text-muted-foreground">
                                {{ studentView ? 'What a learner sees: no answer key, no teacher notes.' : 'Includes the answer key and teacher-only notes.' }}
                            </p>
                        </div>
                        <Button variant="outline" size="sm" class="no-print shrink-0" :aria-pressed="studentView" @click="studentView = !studentView">
                            <component :is="studentView ? Eye : EyeOff" aria-hidden="true" />
                            {{ studentView ? 'Show answers and notes' : 'Switch to student view' }}
                        </Button>
                    </header>
                    <div class="p-5 md:p-8">
                        <QuestionPreview :question="preview" :show-answers="!studentView" />
                    </div>
                </section>

                <!-- Review decision -->
                <section v-if="can.review" class="panel no-print" aria-labelledby="review-heading">
                    <header class="border-b px-5 py-4">
                        <h2 id="review-heading" class="font-semibold">Review this submission</h2>
                        <p class="text-sm text-muted-foreground">
                            Submitted by {{ question.creator?.name }} on {{ formatDateTime(question.submitted_at) }}. Approving adds it to the question bank.
                        </p>
                    </header>

                    <div class="p-5">
                        <div v-if="!rejecting" class="flex flex-col gap-3 sm:flex-row">
                            <Button :disabled="processing !== null" @click="act('questions.approve')">
                                <LoaderCircle v-if="processing === 'questions.approve'" class="animate-spin" aria-hidden="true" />
                                <CircleCheck v-else aria-hidden="true" />
                                Approve question
                            </Button>
                            <Button variant="outline" class="text-destructive hover:text-destructive" :disabled="processing !== null" @click="rejecting = true">
                                <XCircle aria-hidden="true" />
                                Reject with feedback
                            </Button>
                        </div>

                        <form v-else class="grid gap-4" @submit.prevent="reject">
                            <FormField
                                label="Feedback for the teacher"
                                for="feedback"
                                :error="rejectForm.errors.feedback"
                                required
                                hint="Explain what needs to change. The teacher sees this and can correct and resubmit the question."
                            >
                                <textarea
                                    id="feedback"
                                    v-model="rejectForm.feedback"
                                    rows="4"
                                    class="field-control"
                                    maxlength="2000"
                                    placeholder="e.g. Option B and option C mean the same thing. Please replace one of them."
                                    :aria-invalid="!!rejectForm.errors.feedback"
                                    autofocus
                                />
                            </FormField>
                            <div class="flex flex-col gap-3 sm:flex-row">
                                <Button type="submit" variant="destructive" :disabled="rejectForm.processing">
                                    <LoaderCircle v-if="rejectForm.processing" class="animate-spin" aria-hidden="true" />
                                    Reject question
                                </Button>
                                <Button type="button" variant="ghost" :disabled="rejectForm.processing" @click="rejecting = false">Cancel</Button>
                            </div>
                        </form>
                    </div>
                </section>
            </div>

            <!-- Details -->
            <aside v-if="!studentView" class="space-y-6">
                <section class="panel" aria-labelledby="details-heading">
                    <header class="border-b px-5 py-4">
                        <h2 id="details-heading" class="font-semibold">Details</h2>
                    </header>
                    <dl class="divide-y text-sm">
                        <div class="flex items-center justify-between gap-4 px-5 py-2.5">
                            <dt class="text-muted-foreground">Marks</dt>
                            <dd class="tabular font-medium">
                                {{ formatMarks(question.marks) }}
                                <span v-if="question.negative_marks" class="font-normal text-muted-foreground"> (−{{ formatMarks(question.negative_marks) }} if wrong)</span>
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 px-5 py-2.5">
                            <dt class="text-muted-foreground">Difficulty</dt>
                            <dd><DifficultyBadge :difficulty="question.difficulty" /></dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 px-5 py-2.5">
                            <dt class="text-muted-foreground">Language</dt>
                            <dd class="font-medium">{{ question.language === 'bn' ? 'Bangla' : 'English' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 px-5 py-2.5">
                            <dt class="text-muted-foreground">Created by</dt>
                            <dd class="font-medium">{{ question.creator?.name }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 px-5 py-2.5">
                            <dt class="text-muted-foreground">Last updated</dt>
                            <dd class="text-right font-medium">{{ formatDateTime(question.updated_at) }}</dd>
                        </div>
                        <div v-if="question.submitted_at" class="flex items-center justify-between gap-4 px-5 py-2.5">
                            <dt class="text-muted-foreground">Submitted</dt>
                            <dd class="text-right font-medium">{{ formatDateTime(question.submitted_at) }}</dd>
                        </div>
                        <div v-if="question.status === 'approved' && question.reviewer" class="flex items-center justify-between gap-4 px-5 py-2.5">
                            <dt class="text-muted-foreground">Approved by</dt>
                            <dd class="font-medium">{{ question.reviewer.name }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 px-5 py-2.5">
                            <dt class="text-muted-foreground">Used in question sets</dt>
                            <dd class="tabular font-medium">{{ set_count }}</dd>
                        </div>
                        <div v-if="question.source" class="px-5 py-2.5">
                            <dt class="text-muted-foreground">Source</dt>
                            <dd class="mt-0.5 font-medium">{{ question.source }}</dd>
                        </div>
                        <div v-if="question.tags.length" class="px-5 py-3">
                            <dt class="text-muted-foreground">Tags</dt>
                            <dd class="mt-1.5 flex flex-wrap gap-1.5">
                                <span v-for="tag in question.tags" :key="tag" class="rounded-full bg-secondary px-2.5 py-0.5">{{ tag }}</span>
                            </dd>
                        </div>
                    </dl>
                </section>

                <section v-if="references.length" class="panel" aria-labelledby="references-heading">
                    <header class="border-b px-5 py-4">
                        <h2 id="references-heading" class="font-semibold">Reference attachments</h2>
                        <p class="text-sm text-muted-foreground">For teachers and reviewers only.</p>
                    </header>
                    <ul class="divide-y text-sm">
                        <li v-for="file in references" :key="file.id">
                            <a :href="file.url" target="_blank" rel="noopener" class="flex items-center gap-3 px-5 py-3 transition-colors hover:bg-muted/40 focus-visible:bg-muted/60 focus-visible:outline-none">
                                <FileText class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span class="min-w-0 flex-1 truncate font-medium">{{ file.name }}</span>
                                <span class="shrink-0 text-muted-foreground">{{ formatBytes(file.size) }}</span>
                            </a>
                        </li>
                    </ul>
                </section>

                <section v-if="sees_history" class="panel" aria-labelledby="history-heading">
                    <header class="border-b px-5 py-4">
                        <h2 id="history-heading" class="font-semibold">History</h2>
                    </header>
                    <div class="p-5">
                        <ActivityFeed :entries="activities" :show-question="false" />
                    </div>
                </section>
            </aside>
        </div>

        <ConfirmDialog
            v-model:open="confirmArchive"
            title="Archive this question?"
            confirm-label="Archive question"
            destructive
            :processing="processing === 'questions.archive'"
            @confirm="act('questions.archive')"
        >
            {{ question.code }} will be hidden from the question bank and can no longer be added to question sets.
            <template v-if="set_count > 0"> It is currently used in {{ set_count }} question {{ set_count === 1 ? 'set' : 'sets' }}.</template>
            You can restore it later.
        </ConfirmDialog>
    </AppLayout>
</template>
