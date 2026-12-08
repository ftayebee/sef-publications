<script setup lang="ts">
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import FormField from '@/components/app/FormField.vue';
import QuestionPreview from '@/components/app/QuestionPreview.vue';
import RichTextEditor from '@/components/app/RichTextEditor.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import AttachmentUploader, { type WizardAttachment } from '@/components/question/AttachmentUploader.vue';
import CqEditor from '@/components/question/CqEditor.vue';
import McqEditor from '@/components/question/McqEditor.vue';
import TagInput from '@/components/question/TagInput.vue';
import { Button } from '@/components/ui/button';
import { useHierarchy } from '@/composables/useHierarchy';
import AppLayout from '@/layouts/AppLayout.vue';
import { difficultyLabels, formatMarks, plainText, typeNames } from '@/lib/format';
import type { Attachment, BreadcrumbItem, ContentStatus, Difficulty, HierarchyCategory, PreviewQuestion, QuestionType, SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Check, CircleAlert, CircleCheck, Eye, EyeOff, ListChecks, LoaderCircle, PenLine, Save, Send } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

interface WizardForm {
    education_category_id: number | null;
    subject_id: number | null;
    chapter_id: number | null;
    type: QuestionType | null;
    title: string | null;
    body: string | null;
    explanation: string | null;
    difficulty: Difficulty;
    marks: number | string | null;
    negative_marks: number | string | null;
    language: string;
    source: string | null;
    tags: string[];
    options: { body: string | null }[];
    correct_option: number | null;
    parts: { body: string | null; marks: number | string }[];
}

const props = defineProps<{
    question: {
        id: number;
        code: string;
        status: ContentStatus;
        review_feedback: string | null;
        form: WizardForm;
        attachments: Attachment[];
    } | null;
    hierarchy: HierarchyCategory[];
    options: {
        mcq: { min_options: number; max_options: number; default_marks: number };
        cq: { max_parts: number; default_part_marks: number[] };
        languages: Record<string, string>;
        default_language: string;
        max_marks: number;
        tags: { max_per_question: number; max_length: number };
        attachments: { max: number; image: { mimes: string[]; max_kb: number }; reference: { mimes: string[]; max_kb: number } };
    };
}>();

const page = usePage<SharedData>();
const isAdmin = computed(() => page.props.auth.user.role === 'admin');
const isEditing = computed(() => props.question !== null);
const existingStatus = computed(() => props.question?.status ?? null);

/* ---------------------------------------------------------------------------
 | Form state
 | Everything lives in one reactive form, so moving between steps never loses
 | input. MCQ options and CQ parts are both kept in memory; only the fields of
 | the chosen type are sent when saving.
 * ------------------------------------------------------------------------ */

const saved = props.question?.form;
const blankOptions = () => Array.from({ length: props.options.mcq.min_options }, () => ({ body: '' }));

const form = useForm({
    action: 'draft' as 'draft' | 'submit',
    education_category_id: (saved?.education_category_id ?? '') as number | '',
    subject_id: (saved?.subject_id ?? '') as number | '',
    chapter_id: (saved?.chapter_id ?? '') as number | '',
    type: (saved?.type ?? '') as QuestionType | '',
    title: saved?.title ?? '',
    body: saved?.body ?? '',
    explanation: saved?.explanation ?? '',
    difficulty: (saved?.difficulty ?? 'medium') as Difficulty,
    marks: (saved?.marks ?? '') as number | string,
    negative_marks: (saved?.negative_marks ?? '') as number | string,
    language: saved?.language ?? props.options.default_language,
    source: saved?.source ?? '',
    tags: [...(saved?.tags ?? [])],
    options: saved?.options?.length ? saved.options.map((option) => ({ body: option.body ?? '' })) : blankOptions(),
    correct_option: saved?.correct_option ?? null,
    parts: (saved?.parts ?? []).map((part) => ({ body: part.body ?? '', marks: part.marks })),
});

const attachments = ref<WizardAttachment[]>([...(props.question?.attachments ?? [])]);
const initialAttachmentIds = attachments.value.map((attachment) => attachment.id).join(',');
const remainingAttachments = computed(() => props.options.attachments.max - attachments.value.length);

const tree = useHierarchy(
    () => props.hierarchy,
    { category: () => form.education_category_id, subject: () => form.subject_id, chapter: () => form.chapter_id },
    { activeOnly: true },
);

// Dependent selectors: a subject or chapter never survives a change of its parent.
function chooseCategory(id: number) {
    if (form.education_category_id !== id) {
        form.education_category_id = id;
        form.subject_id = '';
        form.chapter_id = '';
    }
}

function onSubjectChange() {
    form.chapter_id = '';
}

/* ---- Marks ------------------------------------------------------------ */

const partsTotal = computed(() => form.parts.reduce((sum, part) => sum + (Number(part.marks) || 0), 0));
const marksFromParts = computed(() => form.type === 'cq' && form.parts.length > 0);

// For a CQ with parts the total is derived, never typed.
watch([marksFromParts, partsTotal], () => {
    if (marksFromParts.value) {
        form.marks = partsTotal.value;
    }
});

/* ---- Question type ---------------------------------------------------- */

const pendingType = ref<QuestionType | null>(null);

const mcqHasContent = computed(() => form.options.some((option) => option.body.trim() !== '') || form.correct_option !== null);
const cqHasContent = computed(() => form.parts.some((part) => part.body.trim() !== ''));

function applyType(type: QuestionType) {
    form.type = type;
    pendingType.value = null;

    if (type === 'mcq') {
        if (!Number(form.marks) || cqHasContent.value) {
            form.marks = props.options.mcq.default_marks;
        }
    } else if (form.parts.length === 0) {
        form.parts = props.options.cq.default_part_marks.map((marks) => ({ body: '', marks }));
    }
}

function chooseType(type: QuestionType) {
    if (form.type === type) {
        return;
    }

    // Never drop type-specific work silently.
    if ((form.type === 'mcq' && mcqHasContent.value) || (form.type === 'cq' && cqHasContent.value)) {
        pendingType.value = type;

        return;
    }

    applyType(type);
}

/* ---------------------------------------------------------------------------
 | Steps and validation
 * ------------------------------------------------------------------------ */

const steps = [
    { id: 1, title: 'Category', heading: 'Select the academic category' },
    { id: 2, title: 'Subject & chapter', heading: 'Select the subject and chapter' },
    { id: 3, title: 'Question type', heading: 'Select the question type' },
    { id: 4, title: 'Content', heading: 'Enter the question content' },
    { id: 5, title: 'Marks & details', heading: 'Marks, difficulty and details' },
    { id: 6, title: 'Preview', heading: 'Preview the question' },
    { id: 7, title: 'Save', heading: 'Save or submit' },
] as const;

const step = ref(1);
// Editing an existing question: every step is open from the start.
const furthest = ref(isEditing.value ? steps.length : 1);
const clientErrors = ref<Record<string, string>>({});
const heading = ref<HTMLElement | null>(null);

const errors = computed<Record<string, string | undefined>>(() => ({ ...(form.errors as Record<string, string>), ...clientErrors.value }));

/** Mirrors the server rules (App\Support\QuestionRules) for instant feedback. */
function validate(target: number): Record<string, string> {
    const found: Record<string, string> = {};

    if (target === 1 && !form.education_category_id) {
        found.education_category_id = 'Select an education category.';
    }

    if (target === 2) {
        if (!form.subject_id) {
            found.subject_id = 'Select a subject.';
        }
        if (!form.chapter_id) {
            found.chapter_id = 'Select a chapter.';
        }
    }

    if (target === 3 && !form.type) {
        found.type = 'Select a question type.';
    }

    if (target === 4) {
        if (plainText(form.body) === '') {
            found.body = 'Enter the question text.';
        }

        if (form.type === 'mcq') {
            const seen: string[] = [];

            form.options.forEach((option, index) => {
                const text = option.body.trim().toLowerCase();

                if (text === '') {
                    found[`options.${index}.body`] = 'Enter the text of this option.';
                } else if (seen.includes(text)) {
                    found[`options.${index}.body`] = 'Each option must be different from the others.';
                }

                seen.push(text);
            });

            if (form.correct_option === null) {
                found.correct_option = 'Select the correct answer.';
            }
        }

        if (form.type === 'cq') {
            form.parts.forEach((part, index) => {
                if (part.body.trim() === '') {
                    found[`parts.${index}.body`] = 'Enter the text of this part.';
                }
                if (!(Number(part.marks) > 0)) {
                    found[`parts.${index}.marks`] = 'Each part needs marks greater than zero.';
                } else if (Number(part.marks) > props.options.max_marks) {
                    found[`parts.${index}.marks`] = `Marks cannot be more than ${props.options.max_marks}.`;
                }
            });
        }
    }

    if (target === 5) {
        if (!(Number(form.marks) > 0)) {
            found.marks = 'Marks must be greater than zero.';
        } else if (Number(form.marks) > props.options.max_marks) {
            found.marks = `Marks cannot be more than ${props.options.max_marks}.`;
        }

        if (form.type === 'mcq' && form.negative_marks !== '' && form.negative_marks !== null) {
            if (Number(form.negative_marks) < 0) {
                found.negative_marks = 'Negative marks cannot be less than zero.';
            } else if (Number(form.negative_marks) > Number(form.marks)) {
                found.negative_marks = 'Negative marks cannot be greater than the marks for the question.';
            }
        }
    }

    return found;
}

/** Which step a (client or server) error key belongs to. */
function stepOf(key: string): number {
    if (key === 'education_category_id') return 1;
    if (key === 'subject_id' || key === 'chapter_id') return 2;
    if (key === 'type') return 3;
    if (key === 'marks' && marksFromParts.value) return 4;
    if (/^(marks|negative_marks|difficulty|language|source|tags)/.test(key)) return 5;

    return 4;
}

/** Everything that still blocks a submission, grouped by step. */
const issues = computed(() =>
    [1, 2, 3, 4, 5]
        .map((id) => ({ step: steps[id - 1], messages: [...new Set(Object.values(validate(id)))] }))
        .filter((entry) => entry.messages.length > 0),
);
const isComplete = computed(() => issues.value.length === 0);
const stepHasProblem = (id: number) => id <= 5 && id < step.value && Object.keys(validate(id)).length > 0;

async function goTo(target: number) {
    step.value = Math.min(Math.max(target, 1), steps.length);
    furthest.value = Math.max(furthest.value, step.value);
    await nextTick();
    heading.value?.focus({ preventScroll: true });
    window.scrollTo({ top: 0 });
}

async function focusFirstError() {
    await nextTick();
    const invalid = document.querySelector<HTMLElement>('#wizard-step [aria-invalid="true"], #wizard-step [role="alert"]');
    invalid?.scrollIntoView({ block: 'center' });

    if (invalid?.matches('input, select, textarea')) {
        invalid.focus({ preventScroll: true });
    }
}

function next() {
    const found = validate(step.value);
    clientErrors.value = found;

    if (Object.keys(found).length > 0) {
        focusFirstError();

        return;
    }

    form.clearErrors();
    goTo(step.value + 1);
}

function back() {
    clientErrors.value = {};
    goTo(step.value - 1);
}

function jump(target: number) {
    if (target === step.value) {
        return;
    }

    // Going back is always allowed; going forward only through validated steps.
    if (target < step.value) {
        clientErrors.value = {};
        goTo(target);

        return;
    }

    for (let id = step.value; id < target; id++) {
        const found = validate(id);

        if (Object.keys(found).length > 0) {
            clientErrors.value = found;
            goTo(id).then(focusFirstError);

            return;
        }
    }

    clientErrors.value = {};
    goTo(target);
}

// Fixing a field clears its message without waiting for the next "Continue".
watch(
    () => form.data(),
    () => {
        if (Object.keys(clientErrors.value).length > 0) {
            clientErrors.value = validate(step.value);
        }
    },
    { deep: true },
);

/* ---------------------------------------------------------------------------
 | Saving
 * ------------------------------------------------------------------------ */

const saving = ref(false);
const isDirty = computed(() => form.isDirty || attachments.value.map((attachment) => attachment.id).join(',') !== initialAttachmentIds);

// A pending or approved question can never be saved in an incomplete state.
const locked = computed(() => existingStatus.value === 'pending' || existingStatus.value === 'approved');
const revision = computed(() => existingStatus.value === 'approved' && !isAdmin.value);

const primaryLabel = computed(() => {
    if (revision.value) return 'Submit changes for review';
    if (locked.value) return 'Save changes';

    return isAdmin.value ? 'Publish question' : existingStatus.value === 'rejected' ? 'Resubmit for review' : 'Submit for review';
});

function save(action: 'draft' | 'submit') {
    clientErrors.value = {};

    // A draft still has to say where it belongs and what kind of question it is.
    for (const id of [1, 2, 3]) {
        const found = validate(id);

        if (Object.keys(found).length > 0) {
            clientErrors.value = found;
            goTo(id).then(focusFirstError);

            return;
        }
    }

    if ((action === 'submit' || locked.value) && !isComplete.value) {
        const first = issues.value[0].step.id;
        clientErrors.value = validate(first);
        goTo(first).then(focusFirstError);

        return;
    }

    form.action = action;

    form.transform((data) => ({
        ...data,
        negative_marks: data.type === 'mcq' && data.negative_marks !== '' ? data.negative_marks : null,
        options: data.type === 'mcq' ? data.options : [],
        correct_option: data.type === 'mcq' ? data.correct_option : null,
        parts: data.type === 'cq' ? data.parts : [],
        attachment_ids: attachments.value.map((attachment) => attachment.id),
    }));

    const visit = {
        preserveScroll: true,
        onStart: () => (saving.value = true),
        onFinish: () => (saving.value = false),
        onError: (serverErrors: Record<string, string>) => {
            const first = Math.min(...Object.keys(serverErrors).map(stepOf));
            goTo(first).then(focusFirstError);
        },
    };

    if (props.question) {
        form.put(route('questions.update', props.question.id), visit);
    } else {
        form.post(route('questions.store'), visit);
    }
}

/* ---- Unsaved changes guard -------------------------------------------- */

function onBeforeUnload(event: BeforeUnloadEvent) {
    if (isDirty.value && !saving.value) {
        event.preventDefault();
    }
}

let removeGuard: (() => void) | undefined;

onMounted(() => {
    window.addEventListener('beforeunload', onBeforeUnload);

    removeGuard = router.on('before', (event) => {
        const leaving = event.detail.visit.method === 'get';

        if (leaving && isDirty.value && !saving.value && !window.confirm('You have unsaved changes to this question. Leave without saving?')) {
            event.preventDefault();
        }
    });
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', onBeforeUnload);
    removeGuard?.();
});

/* ---------------------------------------------------------------------------
 | Preview
 * ------------------------------------------------------------------------ */

const showAnswers = ref(true);

const preview = computed<PreviewQuestion>(() => ({
    type: form.type || null,
    language: form.language,
    title: form.type === 'cq' ? form.title : null,
    body: form.body,
    options: form.type === 'mcq' ? form.options.map((option, index) => ({ body: option.body, is_correct: form.correct_option === index })) : [],
    parts: form.type === 'cq' ? form.parts : [],
    marks: form.marks,
    negative_marks: form.negative_marks,
    explanation: form.explanation,
    images: attachments.value.filter((attachment) => attachment.kind === 'image').map((attachment) => ({ url: attachment.url, name: attachment.name })),
}));

const referenceFiles = computed(() => attachments.value.filter((attachment) => attachment.kind === 'reference'));

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Question Bank', href: '/questions' },
    { title: props.question ? `Edit ${props.question.code}` : 'Create question', href: '#' },
]);

const typeCards: { type: QuestionType; name: string; summary: string; points: string[] }[] = [
    {
        type: 'mcq',
        name: 'Multiple Choice Question (MCQ)',
        summary: 'One question with several options and exactly one correct answer.',
        points: ['4 to 6 answer options', 'One correct answer with an optional explanation', 'Can be graded automatically in future exams'],
    },
    {
        type: 'cq',
        name: 'Creative / Written Question (CQ)',
        summary: 'A stem followed by structured parts that students answer in writing.',
        points: ['Parts such as (a), (b), (c), (d) with marks for each', 'Total marks calculated from the parts', 'Marking criteria for manual evaluation'],
    },
];
</script>

<template>
    <Head :title="question ? `Edit ${question.code}` : 'Create question'" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <!-- Title row -->
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-2xl font-semibold tracking-tight">{{ question ? `Edit ${question.code}` : 'Create question' }}</h1>
                    <StatusBadge v-if="question" :status="question.status" />
                </div>
                <p class="mt-1 text-[0.9375rem] text-muted-foreground">
                    <template v-if="tree.category.value">
                        {{ tree.category.value.name }}
                        <template v-if="tree.subject.value"> · {{ tree.subject.value.name }}</template>
                        <template v-if="tree.chapter.value"> · {{ tree.chapter.value.name }}</template>
                        <template v-if="form.type"> · {{ typeNames[form.type] }}</template>
                    </template>
                    <template v-else>Seven short steps. You can save a draft at any point and come back later.</template>
                </p>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <Button variant="ghost" as-child>
                    <Link :href="question ? route('questions.show', question.id) : route('questions.index')">Cancel</Link>
                </Button>
                <Button v-if="!locked" variant="outline" :disabled="saving" @click="save('draft')">
                    <LoaderCircle v-if="saving && form.action === 'draft'" class="animate-spin" aria-hidden="true" />
                    <Save v-else aria-hidden="true" />
                    Save draft
                </Button>
            </div>
        </div>

        <!-- Context banners -->
        <div v-if="question?.status === 'rejected' && question.review_feedback" class="rounded-lg border border-red-600/30 bg-red-600/5 p-4" role="note">
            <p class="flex items-center gap-2 text-sm font-semibold text-red-800 dark:text-red-300">
                <CircleAlert class="size-4" aria-hidden="true" />
                Reviewer feedback
            </p>
            <p class="mt-1.5 whitespace-pre-line text-[0.9375rem] leading-6">{{ question.review_feedback }}</p>
        </div>
        <div v-if="revision" class="rounded-lg border border-amber-500/40 bg-amber-500/10 p-4 text-[0.9375rem] leading-6" role="note">
            <strong class="font-semibold">This question is approved.</strong>
            Saving changes sends it back to an administrator for review, and it leaves the question bank until it is approved again.
        </div>
        <div v-else-if="question?.status === 'approved'" class="rounded-lg border border-amber-500/40 bg-amber-500/10 p-4 text-[0.9375rem] leading-6" role="note">
            <strong class="font-semibold">This question is published.</strong>
            Your changes take effect as soon as you save and are recorded in its history.
        </div>

        <div class="grid items-start gap-6 lg:grid-cols-[14rem_minmax(0,1fr)] 2xl:grid-cols-[14rem_minmax(0,1fr)_26rem]">
            <!-- Progress: vertical rail on desktop -->
            <nav class="sticky top-24 hidden lg:block" aria-label="Question steps">
                <ol class="space-y-1">
                    <li v-for="item in steps" :key="item.id">
                        <button
                            type="button"
                            class="group flex w-full items-center gap-3 rounded-md px-2 py-2 text-left text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed"
                            :class="item.id === step ? 'bg-card font-semibold shadow-sm ring-1 ring-border' : item.id <= furthest ? 'hover:bg-card' : 'text-muted-foreground'"
                            :disabled="item.id > furthest + 1"
                            :aria-current="item.id === step ? 'step' : undefined"
                            @click="jump(item.id)"
                        >
                            <span
                                class="tabular flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                                :class="
                                    stepHasProblem(item.id)
                                        ? 'bg-amber-500/20 text-amber-800 dark:text-amber-300'
                                        : item.id < step
                                          ? 'bg-brand text-white'
                                          : item.id === step
                                            ? 'bg-navy text-white dark:bg-foreground dark:text-background'
                                            : 'bg-secondary text-muted-foreground'
                                "
                            >
                                <CircleAlert v-if="stepHasProblem(item.id)" class="size-3.5" aria-hidden="true" />
                                <Check v-else-if="item.id < step" class="size-3.5" aria-hidden="true" />
                                <template v-else>{{ item.id }}</template>
                            </span>
                            <span class="min-w-0 truncate">{{ item.title }}</span>
                            <span v-if="stepHasProblem(item.id)" class="sr-only">(incomplete)</span>
                            <span v-else-if="item.id < step" class="sr-only">(done)</span>
                        </button>
                    </li>
                </ol>
            </nav>

            <!-- Progress: compact bar on mobile and tablet -->
            <div class="lg:hidden">
                <div class="flex items-baseline justify-between text-sm">
                    <p class="font-semibold">{{ steps[step - 1].title }}</p>
                    <p class="tabular text-muted-foreground">Step {{ step }} of {{ steps.length }}</p>
                </div>
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-secondary" role="progressbar" :aria-valuenow="step" aria-valuemin="1" :aria-valuemax="steps.length" :aria-label="`Step ${step} of ${steps.length}`">
                    <div class="h-full rounded-full bg-brand transition-[width] duration-300 ease-out" :style="{ width: `${(step / steps.length) * 100}%` }" />
                </div>
            </div>

            <!-- Step content -->
            <section id="wizard-step" class="panel min-w-0" :aria-labelledby="'step-heading'">
                <header class="border-b px-5 py-4 md:px-7 md:py-5">
                    <h2 id="step-heading" ref="heading" tabindex="-1" class="text-lg font-semibold tracking-tight outline-none">{{ steps[step - 1].heading }}</h2>
                </header>

                <div class="px-5 py-5 md:px-7 md:py-7">
                    <!-- Step 1: category -->
                    <fieldset v-show="step === 1">
                        <legend class="text-[0.9375rem] text-muted-foreground">Which level of education is this question written for?</legend>
                        <p v-if="errors.education_category_id" class="mt-3 text-sm text-destructive" role="alert">{{ errors.education_category_id }}</p>

                        <div v-if="tree.categories.value.length" class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            <label
                                v-for="category in tree.categories.value"
                                :key="category.id"
                                class="relative flex cursor-pointer items-center gap-3 rounded-lg border p-4 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                                :class="form.education_category_id === category.id ? 'border-brand bg-brand/5 ring-1 ring-brand' : 'bg-card hover:border-input hover:bg-muted/40'"
                            >
                                <input
                                    type="radio"
                                    name="education_category"
                                    class="sr-only"
                                    :value="category.id"
                                    :checked="form.education_category_id === category.id"
                                    @change="chooseCategory(category.id)"
                                />
                                <span
                                    class="flex size-5 shrink-0 items-center justify-center rounded-full border"
                                    :class="form.education_category_id === category.id ? 'border-primary bg-primary text-white' : 'border-input bg-card'"
                                    aria-hidden="true"
                                >
                                    <Check v-if="form.education_category_id === category.id" class="size-3" />
                                </span>
                                <span class="min-w-0">
                                    <span class="block font-medium">{{ category.name }}</span>
                                    <span class="block text-sm text-muted-foreground">
                                        {{ category.subjects.filter((subject) => subject.is_active).length }}
                                        {{ category.subjects.filter((subject) => subject.is_active).length === 1 ? 'subject' : 'subjects' }}
                                    </span>
                                </span>
                            </label>
                        </div>
                        <p v-else class="mt-4 rounded-lg border border-dashed p-6 text-center text-[0.9375rem] text-muted-foreground">
                            There are no active education categories yet.
                            <Link v-if="isAdmin" :href="route('categories.index')" class="font-medium text-primary underline underline-offset-4">Create one first</Link>
                            <template v-else>Ask an administrator to add them.</template>
                        </p>
                    </fieldset>

                    <!-- Step 2: subject and chapter -->
                    <div v-show="step === 2" class="grid max-w-2xl gap-5">
                        <p class="text-[0.9375rem] text-muted-foreground">
                            Showing the subjects of <strong class="font-medium text-foreground">{{ tree.category.value?.name }}</strong>. The chapter list follows the
                            subject you choose.
                        </p>

                        <FormField label="Subject" for="subject" :error="errors.subject_id" required>
                            <select id="subject" v-model="form.subject_id" class="field-control" :aria-invalid="!!errors.subject_id" @change="onSubjectChange">
                                <option value="" disabled>{{ tree.subjects.value.length ? 'Select a subject' : 'No subjects in this category yet' }}</option>
                                <option v-for="subject in tree.subjects.value" :key="subject.id" :value="subject.id">
                                    {{ subject.name }}{{ subject.is_active ? '' : ' (inactive)' }}
                                </option>
                            </select>
                        </FormField>

                        <FormField label="Chapter" for="chapter" :error="errors.chapter_id" required>
                            <select id="chapter" v-model="form.chapter_id" class="field-control" :disabled="!form.subject_id" :aria-invalid="!!errors.chapter_id">
                                <option value="" disabled>
                                    {{ !form.subject_id ? 'Choose a subject first' : tree.chapters.value.length ? 'Select a chapter' : 'No chapters in this subject yet' }}
                                </option>
                                <option v-for="chapter in tree.chapters.value" :key="chapter.id" :value="chapter.id">
                                    {{ chapter.name }}{{ chapter.is_active ? '' : ' (inactive)' }}
                                </option>
                            </select>
                        </FormField>

                        <p
                            v-if="tree.subjects.value.length === 0 || (form.subject_id && tree.chapters.value.length === 0)"
                            class="rounded-lg border border-dashed p-4 text-[0.9375rem] text-muted-foreground"
                        >
                            <template v-if="isAdmin">
                                Add the missing
                                <Link :href="tree.subjects.value.length === 0 ? route('subjects.index') : route('chapters.index')" class="font-medium text-primary underline underline-offset-4">
                                    {{ tree.subjects.value.length === 0 ? 'subjects' : 'chapters' }}
                                </Link>
                                before writing questions for them.
                            </template>
                            <template v-else>Ask an administrator to add the missing subject or chapter.</template>
                        </p>
                    </div>

                    <!-- Step 3: type -->
                    <fieldset v-show="step === 3">
                        <legend class="text-[0.9375rem] text-muted-foreground">The editor in the next step depends on this choice.</legend>
                        <p v-if="errors.type" class="mt-3 text-sm text-destructive" role="alert">{{ errors.type }}</p>

                        <div class="mt-4 grid gap-4 md:grid-cols-2">
                            <label
                                v-for="card in typeCards"
                                :key="card.type"
                                class="relative flex cursor-pointer flex-col rounded-lg border p-5 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                                :class="form.type === card.type ? 'border-brand bg-brand/5 ring-1 ring-brand' : 'bg-card hover:border-input hover:bg-muted/40'"
                            >
                                <input type="radio" name="question_type" class="sr-only" :value="card.type" :checked="form.type === card.type" @change="chooseType(card.type)" @click="chooseType(card.type)" />
                                <span class="flex items-start justify-between gap-3">
                                    <span class="flex size-10 items-center justify-center rounded-md" :class="card.type === 'mcq' ? 'bg-sky-600/10 text-sky-700 dark:text-sky-300' : 'bg-navy text-white'">
                                        <ListChecks v-if="card.type === 'mcq'" class="size-5" aria-hidden="true" />
                                        <PenLine v-else class="size-5" aria-hidden="true" />
                                    </span>
                                    <span
                                        class="flex size-5 shrink-0 items-center justify-center rounded-full border"
                                        :class="form.type === card.type ? 'border-primary bg-primary text-white' : 'border-input bg-card'"
                                        aria-hidden="true"
                                    >
                                        <Check v-if="form.type === card.type" class="size-3" />
                                    </span>
                                </span>
                                <span class="mt-4 block text-base font-semibold">{{ card.name }}</span>
                                <span class="mt-1 block text-[0.9375rem] leading-6 text-muted-foreground">{{ card.summary }}</span>
                                <ul class="mt-3 space-y-1.5 text-sm">
                                    <li v-for="point in card.points" :key="point" class="flex gap-2">
                                        <Check class="mt-0.5 size-4 shrink-0 text-primary" aria-hidden="true" />
                                        {{ point }}
                                    </li>
                                </ul>
                            </label>
                        </div>
                    </fieldset>

                    <!-- Step 4: content -->
                    <div v-show="step === 4" class="grid gap-7">
                        <FormField v-if="form.type === 'cq'" label="Title" for="title" :error="errors.title" optional hint="A short internal name that makes the question easy to find, e.g. “Force on a trolley”.">
                            <input id="title" v-model="form.title" type="text" class="field-control" maxlength="200" :aria-invalid="!!errors.title" />
                        </FormField>

                        <FormField :error="errors.body" required>
                            <template #label>
                                <span id="body-label">{{ form.type === 'cq' ? 'Stem / question text' : 'Question text' }}</span>
                            </template>
                            <RichTextEditor
                                id="body"
                                v-model="form.body"
                                aria-label="Question text"
                                :invalid="!!errors.body"
                                :placeholder="form.type === 'cq' ? 'Write the scenario or stem that the parts refer to…' : 'Write the question…'"
                            />
                            <template #hint>
                                Write maths as LaTeX between dollar signs, for example <code class="rounded bg-muted px-1 py-0.5 font-mono text-[0.8125rem]">$v = u + at$</code>. It is typeset in
                                the preview.
                            </template>
                        </FormField>

                        <div>
                            <p class="text-sm font-medium">Question image or diagram <span class="ml-1 text-xs font-normal text-muted-foreground">Optional</span></p>
                            <p class="mb-2.5 mt-1 text-sm text-muted-foreground">Shown to students as part of the question.</p>
                            <AttachmentUploader v-model="attachments" kind="image" input-id="question-image" :limits="options.attachments.image" :remaining="remainingAttachments" />
                        </div>

                        <McqEditor
                            v-if="form.type === 'mcq'"
                            v-model:options="form.options"
                            v-model:correct="form.correct_option"
                            :min="options.mcq.min_options"
                            :max="options.mcq.max_options"
                            :errors="errors"
                        />

                        <CqEditor v-if="form.type === 'cq'" v-model="form.parts" :max="options.cq.max_parts" :max-marks="options.max_marks" :language="form.language" :errors="errors" />

                        <div class="rounded-lg border border-dashed border-amber-500/50 bg-amber-500/5 p-4 md:p-5">
                            <p class="text-sm font-semibold text-amber-900 dark:text-amber-300">For teachers and reviewers only</p>
                            <p class="mt-0.5 text-sm text-muted-foreground">Nothing in this box is shown to students.</p>

                            <div class="mt-4 grid gap-5">
                                <FormField :label="form.type === 'cq' ? 'Answer guidance and marking criteria' : 'Explanation'" :error="errors.explanation" optional>
                                    <RichTextEditor
                                        v-model="form.explanation"
                                        compact
                                        :aria-label="form.type === 'cq' ? 'Answer guidance and marking criteria' : 'Explanation'"
                                        :invalid="!!errors.explanation"
                                        :placeholder="form.type === 'cq' ? 'What a full-marks answer to each part should contain…' : 'Why the correct answer is correct…'"
                                    />
                                </FormField>

                                <div>
                                    <p class="text-sm font-medium">Reference attachments <span class="ml-1 text-xs font-normal text-muted-foreground">Optional</span></p>
                                    <p class="mb-2.5 mt-1 text-sm text-muted-foreground">Source pages, marking schemes or worked solutions for reviewers.</p>
                                    <AttachmentUploader
                                        v-model="attachments"
                                        kind="reference"
                                        input-id="reference-file"
                                        :limits="options.attachments.reference"
                                        :remaining="remainingAttachments"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Step 5: marks and metadata -->
                    <div v-show="step === 5" class="grid max-w-3xl gap-6">
                        <div class="grid gap-5 sm:grid-cols-2">
                            <FormField
                                :label="marksFromParts ? 'Total marks' : 'Marks'"
                                for="marks"
                                :error="errors.marks"
                                :required="!marksFromParts"
                                :hint="marksFromParts ? `Calculated from the ${form.parts.length} parts. Change part marks in the Content step.` : undefined"
                            >
                                <input
                                    id="marks"
                                    v-model="form.marks"
                                    type="number"
                                    min="0"
                                    :max="options.max_marks"
                                    step="0.5"
                                    inputmode="decimal"
                                    class="field-control tabular"
                                    :readonly="marksFromParts"
                                    :aria-invalid="!!errors.marks"
                                />
                            </FormField>

                            <FormField
                                v-if="form.type === 'mcq'"
                                label="Negative marks"
                                for="negative-marks"
                                :error="errors.negative_marks"
                                optional
                                hint="Deducted for a wrong answer. Leave empty for none."
                            >
                                <input
                                    id="negative-marks"
                                    v-model="form.negative_marks"
                                    type="number"
                                    min="0"
                                    step="0.25"
                                    inputmode="decimal"
                                    class="field-control tabular"
                                    placeholder="0"
                                    :aria-invalid="!!errors.negative_marks"
                                />
                            </FormField>
                        </div>

                        <fieldset>
                            <legend class="text-sm font-medium">Difficulty <span class="text-destructive" aria-hidden="true">*</span></legend>
                            <div class="mt-2 inline-flex w-full rounded-md border border-input bg-muted/60 p-0.5 sm:w-auto">
                                <label
                                    v-for="level in ['easy', 'medium', 'hard'] as const"
                                    :key="level"
                                    class="flex-1 cursor-pointer rounded px-5 py-1.5 text-center text-sm font-medium transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring sm:flex-none"
                                    :class="form.difficulty === level ? 'bg-card shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                                >
                                    <input v-model="form.difficulty" type="radio" name="difficulty" class="sr-only" :value="level" />
                                    {{ difficultyLabels[level] }}
                                </label>
                            </div>
                            <p v-if="errors.difficulty" class="mt-1.5 text-sm text-destructive" role="alert">{{ errors.difficulty }}</p>
                        </fieldset>

                        <div class="grid gap-5 sm:grid-cols-2">
                            <FormField label="Language" for="language" :error="errors.language" required hint="Sets the option and part labels, e.g. (ক) or (a).">
                                <select id="language" v-model="form.language" class="field-control" :aria-invalid="!!errors.language">
                                    <option v-for="(name, code) in options.languages" :key="code" :value="code">{{ name }}</option>
                                </select>
                            </FormField>

                            <FormField label="Source or reference" for="source" :error="errors.source" optional hint="e.g. Dhaka Board 2023, or a textbook page.">
                                <input id="source" v-model="form.source" type="text" class="field-control" maxlength="255" :aria-invalid="!!errors.source" />
                            </FormField>
                        </div>

                        <FormField label="Tags" for="tags" :error="errors.tags" optional :hint="`Up to ${options.tags.max_per_question} tags to help find this question later.`">
                            <TagInput id="tags" v-model="form.tags" :max="options.tags.max_per_question" :max-length="options.tags.max_length" :invalid="!!errors.tags" />
                        </FormField>

                        <dl class="grid gap-x-6 gap-y-3 rounded-lg bg-muted/60 p-4 text-sm sm:grid-cols-3">
                            <div>
                                <dt class="text-muted-foreground">Education category</dt>
                                <dd class="font-medium">{{ tree.category.value?.name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Subject</dt>
                                <dd class="font-medium">{{ tree.subject.value?.name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Chapter</dt>
                                <dd class="font-medium">{{ tree.chapter.value?.name ?? '—' }}</dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Step 6: preview -->
                    <div v-if="step === 6">
                        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <p class="text-[0.9375rem] text-muted-foreground">
                                {{ showAnswers ? 'Authoring preview: includes the answer key and teacher-only notes.' : 'Student view: exactly what a learner would see.' }}
                            </p>
                            <Button type="button" variant="outline" size="sm" class="shrink-0" :aria-pressed="!showAnswers" @click="showAnswers = !showAnswers">
                                <component :is="showAnswers ? EyeOff : Eye" aria-hidden="true" />
                                {{ showAnswers ? 'Switch to student view' : 'Show answers and notes' }}
                            </Button>
                        </div>

                        <div class="rounded-lg border bg-white p-5 text-slate-900 shadow-sm md:p-8 dark:bg-card dark:text-foreground">
                            <QuestionPreview :question="preview" :number="1" :show-answers="showAnswers" />
                        </div>

                        <dl v-if="showAnswers" class="mt-5 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <dt class="text-muted-foreground">Filed under</dt>
                                <dd class="font-medium">{{ tree.subject.value?.name }} · {{ tree.chapter.value?.name }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Difficulty</dt>
                                <dd class="font-medium">{{ difficultyLabels[form.difficulty] }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Source</dt>
                                <dd class="font-medium">{{ form.source || '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Tags</dt>
                                <dd class="font-medium">{{ form.tags.length ? form.tags.join(', ') : '—' }}</dd>
                            </div>
                            <div v-if="referenceFiles.length" class="sm:col-span-2 lg:col-span-4">
                                <dt class="text-muted-foreground">Reference attachments (teachers only)</dt>
                                <dd class="font-medium">{{ referenceFiles.map((file) => file.name).join(', ') }}</dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Step 7: save or submit -->
                    <div v-show="step === 7" class="grid max-w-2xl gap-6">
                        <div v-if="isComplete" class="flex gap-3 rounded-lg border border-emerald-600/30 bg-emerald-600/5 p-4">
                            <CircleCheck class="mt-0.5 size-5 shrink-0 text-emerald-700 dark:text-emerald-400" aria-hidden="true" />
                            <div class="text-[0.9375rem] leading-6">
                                <p class="font-semibold">This question is complete</p>
                                <p class="text-muted-foreground">
                                    <template v-if="locked">Save your changes when you are ready.</template>
                                    <template v-else-if="isAdmin">Publish it to the question bank, or keep it as a draft.</template>
                                    <template v-else>Submit it for an administrator to review, or keep it as a draft and continue later.</template>
                                </p>
                            </div>
                        </div>

                        <div v-else class="rounded-lg border border-amber-500/40 bg-amber-500/10 p-4">
                            <p class="flex items-center gap-2 text-[0.9375rem] font-semibold">
                                <CircleAlert class="size-5 text-amber-700 dark:text-amber-300" aria-hidden="true" />
                                {{ locked ? 'Finish these before saving' : 'Finish these before submitting' }}
                            </p>
                            <p v-if="!locked" class="mt-1 text-sm text-muted-foreground">You can still save the question as a draft and complete it later.</p>
                            <ul class="mt-3 space-y-3">
                                <li v-for="issue in issues" :key="issue.step.id" class="flex items-start justify-between gap-4 text-sm">
                                    <div>
                                        <p class="font-medium">{{ issue.step.title }}</p>
                                        <ul class="mt-0.5 text-muted-foreground">
                                            <li v-for="message in issue.messages" :key="message">{{ message }}</li>
                                        </ul>
                                    </div>
                                    <Button type="button" variant="outline" size="sm" class="shrink-0" @click="jump(issue.step.id)">Fix</Button>
                                </li>
                            </ul>
                        </div>

                        <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                            <div>
                                <dt class="text-muted-foreground">Type</dt>
                                <dd class="font-medium">{{ form.type ? typeNames[form.type] : '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Marks</dt>
                                <dd class="tabular font-medium">{{ formatMarks(form.marks) }}</dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-muted-foreground">Filed under</dt>
                                <dd class="font-medium">{{ tree.category.value?.name }} · {{ tree.subject.value?.name }} · {{ tree.chapter.value?.name }}</dd>
                            </div>
                        </dl>

                        <div class="flex flex-col gap-3 border-t pt-6 sm:flex-row">
                            <Button type="button" size="lg" :disabled="saving || !isComplete" @click="save(locked && !revision ? 'draft' : 'submit')">
                                <LoaderCircle v-if="saving && (form.action === 'submit' || locked)" class="animate-spin" aria-hidden="true" />
                                <Send v-else aria-hidden="true" />
                                {{ primaryLabel }}
                            </Button>
                            <Button v-if="!locked" type="button" size="lg" variant="outline" :disabled="saving" @click="save('draft')">
                                <LoaderCircle v-if="saving && form.action === 'draft'" class="animate-spin" aria-hidden="true" />
                                <Save v-else aria-hidden="true" />
                                Save as draft
                            </Button>
                        </div>
                    </div>
                </div>

                <!-- Step navigation -->
                <footer class="flex items-center justify-between gap-3 border-t bg-muted/30 px-5 py-4 md:px-7">
                    <Button type="button" variant="outline" :disabled="step === 1" @click="back">
                        <ArrowLeft aria-hidden="true" />
                        Back
                    </Button>
                    <Button v-if="step < steps.length" type="button" @click="next">
                        {{ step === 5 ? 'Preview' : step === 6 ? 'Continue to save' : 'Continue' }}
                        <ArrowRight aria-hidden="true" />
                    </Button>
                </footer>
            </section>

            <!-- Live preview beside the editor on wide screens -->
            <aside v-if="step === 4 || step === 5" class="sticky top-24 hidden 2xl:block" aria-label="Live preview">
                <div class="panel">
                    <header class="flex items-center justify-between gap-3 border-b px-5 py-3.5">
                        <h2 class="text-sm font-semibold">Live preview</h2>
                        <button
                            type="button"
                            class="rounded text-sm font-medium text-primary underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            :aria-pressed="showAnswers"
                            @click="showAnswers = !showAnswers"
                        >
                            {{ showAnswers ? 'Hide answers' : 'Show answers' }}
                        </button>
                    </header>
                    <div class="max-h-[calc(100svh-12rem)] overflow-y-auto p-5">
                        <QuestionPreview :question="preview" :show-answers="showAnswers" class="!text-[0.9375rem] !leading-6" />
                    </div>
                </div>
            </aside>
        </div>

        <ConfirmDialog
            :open="pendingType !== null"
            :title="pendingType === 'cq' ? 'Switch to a creative question?' : 'Switch to an MCQ?'"
            :confirm-label="pendingType === 'cq' ? 'Switch to CQ' : 'Switch to MCQ'"
            cancel-label="Keep current type"
            @update:open="pendingType = null"
            @confirm="pendingType && applyType(pendingType)"
        >
            <template v-if="pendingType === 'cq'">
                The answer options and correct answer you entered only apply to MCQs and will not be saved with a creative question. They stay available on this page
                if you switch back before saving.
            </template>
            <template v-else>
                The question parts you entered only apply to creative questions and will not be saved with an MCQ. They stay available on this page if you switch back
                before saving.
            </template>
        </ConfirmDialog>
    </AppLayout>
</template>
