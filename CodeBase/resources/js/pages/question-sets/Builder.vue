<script setup lang="ts">
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import DifficultyBadge from '@/components/app/DifficultyBadge.vue';
import FormField from '@/components/app/FormField.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import TypeBadge from '@/components/app/TypeBadge.vue';
import { Button } from '@/components/ui/button';
import { useHierarchy } from '@/composables/useHierarchy';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMarks } from '@/lib/format';
import type { BreadcrumbItem, ContentStatus, HierarchyCategory, Paginated, QuestionSummary, SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { ArrowDown, ArrowUp, Check, CircleAlert, GripVertical, Layers, LoaderCircle, Plus, Save, Search, Send, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { VueDraggable } from 'vue-draggable-plus';

type StubQuestion = { id: number; code: string; hidden: true };

interface SelectedItem {
    question_id: number;
    marks: number | string | null;
    published: boolean;
    question: QuestionSummary | StubQuestion;
}

const props = defineProps<{
    set: {
        id: number;
        code: string;
        status: ContentStatus;
        review_feedback: string | null;
        title: string;
        description: string | null;
        education_category_id: number;
        subject_id: number;
        chapter_id: number | null;
        items: SelectedItem[];
    } | null;
    hierarchy: HierarchyCategory[];
}>();

const page = usePage<SharedData>();
const isAdmin = computed(() => page.props.auth.user.role === 'admin');
const locked = computed(() => props.set?.status === 'pending' || props.set?.status === 'approved');

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Question Sets', href: '/question-sets' },
    { title: props.set ? `Edit ${props.set.code}` : 'New question set', href: '#' },
]);

/* ---- Set details ------------------------------------------------------ */

const form = useForm({
    action: 'draft' as 'draft' | 'submit',
    title: props.set?.title ?? '',
    description: props.set?.description ?? '',
    education_category_id: (props.set?.education_category_id ?? '') as number | '',
    subject_id: (props.set?.subject_id ?? '') as number | '',
    chapter_id: (props.set?.chapter_id ?? '') as number | '',
});

const tree = useHierarchy(
    () => props.hierarchy,
    { category: () => form.education_category_id, subject: () => form.subject_id, chapter: () => form.chapter_id },
    { activeOnly: true },
);

const browseState = ref({ q: '', type: '', difficulty: '', chapter_id: (props.set?.chapter_id ?? '') as number | '', page: 1 });

/* ---- Selected questions ----------------------------------------------- */

const selected = ref<SelectedItem[]>((props.set?.items ?? []).map((item) => ({ ...item, marks: item.marks ?? '' })));
const initialState = JSON.stringify(selected.value.map((item) => [item.question_id, item.marks]));
const selectedIds = computed(() => new Set(selected.value.map((item) => item.question_id)));

const isStub = (question: QuestionSummary | StubQuestion): question is StubQuestion => 'hidden' in question;
const marksOf = (item: SelectedItem) => (item.marks !== '' && item.marks !== null ? Number(item.marks) : isStub(item.question) ? 0 : item.question.marks);
const totalMarks = computed(() => selected.value.reduce((sum, item) => sum + (marksOf(item) || 0), 0));
const unpublished = computed(() => selected.value.filter((item) => !item.published));

const announcement = ref('');

function add(question: QuestionSummary) {
    if (!selectedIds.value.has(question.id)) {
        selected.value.push({ question_id: question.id, marks: '', published: true, question });
    }
}

function remove(index: number) {
    selected.value.splice(index, 1);
}

// Keyboard-accessible alternative to dragging.
function move(index: number, direction: -1 | 1) {
    const target = index + direction;

    if (target < 0 || target >= selected.value.length) {
        return;
    }

    const [item] = selected.value.splice(index, 1);
    selected.value.splice(target, 0, item);
    announcement.value = `${item.question.code} moved to position ${target + 1} of ${selected.value.length}.`;
}

/* ---- Changing the subject --------------------------------------------- */

const pendingSubject = ref<{ category: number | ''; subject: number | '' } | null>(null);
let lastCategory = form.education_category_id;
let lastSubject = form.subject_id;

function applyScope() {
    lastCategory = form.education_category_id;
    lastSubject = form.subject_id;
    form.chapter_id = '';
    browseState.value.chapter_id = '';
    selected.value = [];
    pendingSubject.value = null;
}

function onScopeChange(level: 'category' | 'subject') {
    if (level === 'category') {
        form.subject_id = '';
    }

    // Every question in a set belongs to the set's subject.
    if (selected.value.length > 0) {
        pendingSubject.value = { category: form.education_category_id, subject: form.subject_id };
        form.education_category_id = lastCategory;
        form.subject_id = lastSubject;

        return;
    }

    applyScope();
}

function confirmScopeChange() {
    if (pendingSubject.value) {
        form.education_category_id = pendingSubject.value.category;
        form.subject_id = pendingSubject.value.subject;
        applyScope();
    }
}

/* ---- Browsing eligible questions -------------------------------------- */

const results = ref<Paginated<QuestionSummary> | null>(null);
const browsing = ref(false);
const browseError = ref('');
const checked = ref<number[]>([]);
let request = 0;
let timer: number | undefined;

async function load() {
    if (!form.subject_id) {
        results.value = null;

        return;
    }

    const current = ++request;
    browsing.value = true;
    browseError.value = '';

    try {
        const response = await axios.get<Paginated<QuestionSummary>>(route('question-sets.eligible'), {
            params: {
                subject_id: form.subject_id,
                chapter_id: browseState.value.chapter_id || undefined,
                type: browseState.value.type || undefined,
                difficulty: browseState.value.difficulty || undefined,
                q: browseState.value.q || undefined,
                page: browseState.value.page,
            },
            headers: { Accept: 'application/json' },
        });

        // Ignore responses that were overtaken by a newer request.
        if (current === request) {
            results.value = response.data;
            checked.value = [];
        }
    } catch {
        if (current === request) {
            browseError.value = 'The questions could not be loaded. Check your connection and try again.';
        }
    } finally {
        if (current === request) {
            browsing.value = false;
        }
    }
}

watch(
    () => [form.subject_id, browseState.value.type, browseState.value.difficulty, browseState.value.chapter_id],
    () => {
        browseState.value.page = 1;
        load();
    },
);

watch(
    () => browseState.value.q,
    () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => {
            browseState.value.page = 1;
            load();
        }, 350);
    },
);

// The set's own chapter is the default scope for browsing.
watch(
    () => form.chapter_id,
    (chapter) => (browseState.value.chapter_id = chapter),
);

function goToPage(target: number) {
    browseState.value.page = target;
    load();
}

function addChecked() {
    results.value?.data.filter((question) => checked.value.includes(question.id)).forEach(add);
    checked.value = [];
}

onMounted(load);

/* ---- Saving ----------------------------------------------------------- */

const saving = ref(false);
const isDirty = computed(() => form.isDirty || JSON.stringify(selected.value.map((item) => [item.question_id, item.marks])) !== initialState);

function save(action: 'draft' | 'submit') {
    form.action = action;

    form.transform((data) => ({
        ...data,
        chapter_id: data.chapter_id || null,
        items: selected.value.map((item) => ({ question_id: item.question_id, marks: item.marks === '' ? null : item.marks })),
    }));

    const visit = {
        preserveScroll: true,
        onStart: () => (saving.value = true),
        onFinish: () => (saving.value = false),
    };

    if (props.set) {
        form.put(route('question-sets.update', props.set.id), visit);
    } else {
        form.post(route('question-sets.store'), visit);
    }
}

const setError = computed(() => (form.errors as Record<string, string>).items);
const itemErrors = computed(() => Object.entries(form.errors as Record<string, string>).filter(([key]) => key.startsWith('items')));

function errorFor(index: number): string | undefined {
    const errors = form.errors as Record<string, string>;

    return errors[`items.${index}.question_id`] ?? errors[`items.${index}.marks`];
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
        if (event.detail.visit.method === 'get' && isDirty.value && !saving.value && !window.confirm('You have unsaved changes to this question set. Leave without saving?')) {
            event.preventDefault();
        }
    });
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', onBeforeUnload);
    removeGuard?.();
    window.clearTimeout(timer);
});
</script>

<template>
    <Head :title="set ? `Edit ${set.code}` : 'New question set'" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-2xl font-semibold tracking-tight">{{ set ? `Edit ${set.code}` : 'New question set' }}</h1>
                    <StatusBadge v-if="set" :status="set.status" />
                </div>
                <p class="mt-1 text-[0.9375rem] text-muted-foreground">Choose a subject, add approved questions, then drag them into the order you want.</p>
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-2">
                <Button variant="ghost" as-child>
                    <Link :href="set ? route('question-sets.show', set.id) : route('question-sets.index')">Cancel</Link>
                </Button>
                <Button variant="outline" :disabled="saving" @click="save('draft')">
                    <LoaderCircle v-if="saving && form.action === 'draft'" class="animate-spin" aria-hidden="true" />
                    <Save v-else aria-hidden="true" />
                    {{ locked ? 'Save changes' : 'Save draft and preview' }}
                </Button>
                <Button v-if="!locked" :disabled="saving || selected.length === 0 || unpublished.length > 0" @click="save('submit')">
                    <LoaderCircle v-if="saving && form.action === 'submit'" class="animate-spin" aria-hidden="true" />
                    <Send v-else aria-hidden="true" />
                    {{ isAdmin ? 'Save and approve' : 'Submit for review' }}
                </Button>
            </div>
        </div>

        <div v-if="set?.status === 'rejected' && set.review_feedback" class="rounded-lg border border-red-600/30 bg-red-600/5 p-4" role="note">
            <p class="flex items-center gap-2 text-sm font-semibold text-red-800 dark:text-red-300">
                <CircleAlert class="size-4" aria-hidden="true" />
                Reviewer feedback
            </p>
            <p class="mt-1.5 whitespace-pre-line text-[0.9375rem] leading-6">{{ set.review_feedback }}</p>
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-2">
            <div class="min-w-0 space-y-6">
                <!-- Details -->
                <section class="panel" aria-labelledby="details-heading">
                    <header class="border-b px-5 py-4">
                        <h2 id="details-heading" class="font-semibold">Set details</h2>
                    </header>
                    <div class="grid gap-5 p-5">
                        <FormField label="Title" for="set-title" :error="form.errors.title" required>
                            <input id="set-title" v-model="form.title" type="text" class="field-control" maxlength="200" placeholder="e.g. Physics model test 1" :aria-invalid="!!form.errors.title" />
                        </FormField>

                        <FormField label="Description" for="set-description" :error="form.errors.description" optional>
                            <textarea id="set-description" v-model="form.description" rows="2" class="field-control" maxlength="2000" placeholder="What this set covers and who it is for." />
                        </FormField>

                        <div class="grid gap-5 sm:grid-cols-2">
                            <FormField label="Education category" for="set-category" :error="form.errors.education_category_id" required>
                                <select id="set-category" v-model="form.education_category_id" class="field-control" :aria-invalid="!!form.errors.education_category_id" @change="onScopeChange('category')">
                                    <option value="" disabled>Select a category</option>
                                    <option v-for="category in tree.categories.value" :key="category.id" :value="category.id">{{ category.name }}</option>
                                </select>
                            </FormField>

                            <FormField label="Subject" for="set-subject" :error="form.errors.subject_id" required>
                                <select
                                    id="set-subject"
                                    v-model="form.subject_id"
                                    class="field-control"
                                    :disabled="!form.education_category_id"
                                    :aria-invalid="!!form.errors.subject_id"
                                    @change="onScopeChange('subject')"
                                >
                                    <option value="" disabled>{{ form.education_category_id ? 'Select a subject' : 'Choose a category first' }}</option>
                                    <option v-for="subject in tree.subjects.value" :key="subject.id" :value="subject.id">{{ subject.name }}</option>
                                </select>
                            </FormField>
                        </div>

                        <FormField label="Chapter" for="set-chapter" :error="form.errors.chapter_id" optional hint="Leave empty for a set that covers the whole subject.">
                            <select id="set-chapter" v-model="form.chapter_id" class="field-control" :disabled="!form.subject_id">
                                <option value="">{{ form.subject_id ? 'Whole subject' : 'Choose a subject first' }}</option>
                                <option v-for="chapter in tree.chapters.value" :key="chapter.id" :value="chapter.id">{{ chapter.name }}</option>
                            </select>
                        </FormField>
                    </div>
                </section>

                <!-- Selected questions -->
                <section class="panel" aria-labelledby="selected-heading">
                    <header class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b px-5 py-4">
                        <h2 id="selected-heading" class="font-semibold">Questions in this set</h2>
                        <p class="tabular text-sm text-muted-foreground">
                            <span class="font-medium text-foreground">{{ selected.length }}</span> {{ selected.length === 1 ? 'question' : 'questions' }} ·
                            <span class="font-medium text-foreground">{{ formatMarks(totalMarks) }}</span> marks
                        </p>
                    </header>

                    <p v-if="setError" class="border-b bg-red-600/5 px-5 py-3 text-sm text-destructive" role="alert">{{ setError }}</p>
                    <p v-else-if="itemErrors.length" class="border-b bg-red-600/5 px-5 py-3 text-sm text-destructive" role="alert">
                        Some questions could not be saved. See the notes on the highlighted rows.
                    </p>
                    <p v-if="unpublished.length" class="border-b bg-amber-500/10 px-5 py-3 text-sm" role="status">
                        {{ unpublished.length }} {{ unpublished.length === 1 ? 'question is' : 'questions are' }} no longer approved. Remove
                        {{ unpublished.length === 1 ? 'it' : 'them' }} before submitting this set.
                    </p>

                    <VueDraggable v-if="selected.length" v-model="selected" tag="ol" handle=".drag-handle" :animation="160" ghost-class="opacity-40" class="divide-y">
                        <li v-for="(item, index) in selected" :key="item.question_id" class="flex items-start gap-2 bg-card px-3 py-3 sm:gap-3 sm:px-4" :class="{ 'bg-red-600/5': errorFor(index) }">
                            <button
                                type="button"
                                class="drag-handle mt-1 hidden cursor-grab touch-none rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring active:cursor-grabbing sm:block"
                                :aria-label="`Drag to reorder question ${index + 1}`"
                                tabindex="-1"
                            >
                                <GripVertical class="size-4" aria-hidden="true" />
                            </button>

                            <span class="tabular mt-1.5 w-6 shrink-0 text-right text-sm font-semibold">{{ index + 1 }}.</span>

                            <div class="min-w-0 flex-1">
                                <template v-if="isStub(item.question)">
                                    <p class="text-[0.9375rem] font-medium">{{ item.question.code }}</p>
                                    <p class="text-sm text-muted-foreground">This question is no longer available to you.</p>
                                </template>
                                <template v-else>
                                    <p class="line-clamp-2 text-[0.9375rem] font-medium leading-6">{{ item.question.preview || 'No question text' }}</p>
                                    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
                                        <TypeBadge :type="item.question.type" />
                                        <span class="tabular">{{ item.question.code }}</span>
                                        <span>{{ item.question.chapter?.name }}</span>
                                        <span v-if="!item.published" class="font-medium text-amber-700 dark:text-amber-300">No longer approved</span>
                                    </div>
                                </template>
                                <p v-if="errorFor(index)" class="mt-1 text-sm text-destructive" role="alert">{{ errorFor(index) }}</p>
                            </div>

                            <div class="w-[4.5rem] shrink-0">
                                <label :for="`item-marks-${item.question_id}`" class="mb-1 block text-xs font-medium text-muted-foreground">Marks</label>
                                <input
                                    :id="`item-marks-${item.question_id}`"
                                    v-model="item.marks"
                                    type="number"
                                    min="0"
                                    step="0.5"
                                    inputmode="decimal"
                                    class="field-control tabular px-2 py-1.5 text-center"
                                    :placeholder="isStub(item.question) ? '' : formatMarks(item.question.marks)"
                                    :title="isStub(item.question) ? undefined : `Leave empty to use the question's own marks (${formatMarks(item.question.marks)})`"
                                />
                            </div>

                            <div class="flex shrink-0 flex-col sm:flex-row">
                                <Button type="button" variant="ghost" size="icon" class="size-8" :disabled="index === 0" :aria-label="`Move question ${index + 1} up`" @click="move(index, -1)">
                                    <ArrowUp aria-hidden="true" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    class="size-8"
                                    :disabled="index === selected.length - 1"
                                    :aria-label="`Move question ${index + 1} down`"
                                    @click="move(index, 1)"
                                >
                                    <ArrowDown aria-hidden="true" />
                                </Button>
                                <Button type="button" variant="ghost" size="icon" class="size-8 text-muted-foreground hover:text-destructive" :aria-label="`Remove question ${index + 1} from the set`" @click="remove(index)">
                                    <X aria-hidden="true" />
                                </Button>
                            </div>
                        </li>
                    </VueDraggable>

                    <div v-else class="flex flex-col items-center px-6 py-12 text-center">
                        <div class="mb-3 flex size-11 items-center justify-center rounded-full bg-muted text-muted-foreground">
                            <Layers class="size-5" aria-hidden="true" />
                        </div>
                        <p class="font-semibold">No questions added yet</p>
                        <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                            {{ form.subject_id ? 'Add questions from the list of approved questions.' : 'Choose a subject first, then add questions from the bank.' }}
                        </p>
                    </div>

                    <p class="sr-only" aria-live="polite">{{ announcement }}</p>
                </section>
            </div>

            <!-- Browse the bank -->
            <section class="panel xl:sticky xl:top-24" aria-labelledby="browse-heading">
                <header class="border-b px-5 py-4">
                    <h2 id="browse-heading" class="font-semibold">Approved questions</h2>
                    <p class="text-sm text-muted-foreground">
                        {{ tree.subject.value ? `From ${tree.subject.value.name}. Only approved questions can be added to a set.` : 'Choose a subject to see its approved questions.' }}
                    </p>
                </header>

                <template v-if="form.subject_id">
                    <div class="grid gap-3 border-b p-4 sm:grid-cols-2">
                        <div class="relative sm:col-span-2">
                            <label for="browse-search" class="sr-only">Search approved questions</label>
                            <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                            <input id="browse-search" v-model="browseState.q" type="search" placeholder="Search by text or ID…" class="field-control pl-9" />
                        </div>
                        <div class="sm:col-span-2">
                            <label for="browse-chapter" class="sr-only">Chapter</label>
                            <select id="browse-chapter" v-model="browseState.chapter_id" class="field-control">
                                <option value="">All chapters</option>
                                <option v-for="chapter in tree.chapters.value" :key="chapter.id" :value="chapter.id">{{ chapter.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label for="browse-type" class="sr-only">Question type</label>
                            <select id="browse-type" v-model="browseState.type" class="field-control">
                                <option value="">MCQ and CQ</option>
                                <option value="mcq">MCQ only</option>
                                <option value="cq">CQ only</option>
                            </select>
                        </div>
                        <div>
                            <label for="browse-difficulty" class="sr-only">Difficulty</label>
                            <select id="browse-difficulty" v-model="browseState.difficulty" class="field-control">
                                <option value="">Any difficulty</option>
                                <option value="easy">Easy</option>
                                <option value="medium">Medium</option>
                                <option value="hard">Hard</option>
                            </select>
                        </div>
                    </div>

                    <div v-if="checked.length" class="flex items-center justify-between gap-3 border-b bg-brand/10 px-4 py-2.5 text-sm">
                        <span class="font-medium">{{ checked.length }} selected</span>
                        <Button size="sm" @click="addChecked">
                            <Plus aria-hidden="true" />
                            Add selected
                        </Button>
                    </div>

                    <p v-if="browseError" class="flex items-center justify-between gap-3 border-b bg-red-600/5 px-4 py-3 text-sm text-destructive" role="alert">
                        {{ browseError }}
                        <Button size="sm" variant="outline" @click="load">Try again</Button>
                    </p>

                    <div class="relative min-h-40" :aria-busy="browsing">
                        <ul v-if="results?.data.length" class="max-h-[34rem] divide-y overflow-y-auto transition-opacity xl:max-h-[calc(100svh-27rem)]" :class="{ 'opacity-50': browsing }">
                            <li v-for="question in results.data" :key="question.id" class="flex items-start gap-3 px-4 py-3">
                                <input
                                    v-model="checked"
                                    type="checkbox"
                                    :value="question.id"
                                    class="mt-1.5 size-4 shrink-0 rounded border-input accent-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-40"
                                    :disabled="selectedIds.has(question.id)"
                                    :aria-label="`Select ${question.code}`"
                                />
                                <div class="min-w-0 flex-1">
                                    <p class="line-clamp-2 text-[0.9375rem] font-medium leading-6">{{ question.preview || 'No question text' }}</p>
                                    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
                                        <TypeBadge :type="question.type" />
                                        <DifficultyBadge :difficulty="question.difficulty" />
                                        <span class="tabular">{{ formatMarks(question.marks) }} marks</span>
                                        <span>{{ question.chapter?.name }}</span>
                                        <Link :href="route('questions.show', question.id)" class="tabular font-medium text-primary underline-offset-4 hover:underline">{{ question.code }}</Link>
                                    </div>
                                </div>
                                <Button v-if="selectedIds.has(question.id)" size="sm" variant="ghost" disabled class="shrink-0 !opacity-100">
                                    <Check class="text-success" aria-hidden="true" />
                                    Added
                                </Button>
                                <Button v-else size="sm" variant="outline" class="shrink-0" :aria-label="`Add ${question.code} to the set`" @click="add(question)">
                                    <Plus aria-hidden="true" />
                                    Add
                                </Button>
                            </li>
                        </ul>

                        <div v-else-if="browsing" class="flex items-center justify-center gap-2 py-16 text-sm text-muted-foreground">
                            <LoaderCircle class="size-4 animate-spin" aria-hidden="true" />
                            Loading questions…
                        </div>

                        <div v-else-if="!browseError" class="px-6 py-12 text-center">
                            <p class="font-semibold">No approved questions found</p>
                            <p class="mx-auto mt-1 max-w-sm text-sm text-muted-foreground">
                                {{
                                    browseState.q || browseState.type || browseState.difficulty || browseState.chapter_id
                                        ? 'Try removing a filter.'
                                        : 'This subject has no approved questions yet. Questions become available here once an administrator approves them.'
                                }}
                            </p>
                        </div>
                    </div>

                    <div v-if="results && results.last_page > 1" class="flex items-center justify-between gap-3 border-t px-4 py-3 text-sm">
                        <span class="tabular text-muted-foreground">Page {{ results.current_page }} of {{ results.last_page }} · {{ results.total }} questions</span>
                        <div class="flex gap-2">
                            <Button size="sm" variant="outline" :disabled="results.current_page <= 1 || browsing" @click="goToPage(results.current_page - 1)">Previous</Button>
                            <Button size="sm" variant="outline" :disabled="results.current_page >= results.last_page || browsing" @click="goToPage(results.current_page + 1)">Next</Button>
                        </div>
                    </div>
                </template>

                <div v-else class="px-6 py-14 text-center text-sm text-muted-foreground">Questions will be listed here after you choose a subject in the set details.</div>
            </section>
        </div>

        <ConfirmDialog
            :open="pendingSubject !== null"
            title="Change the subject of this set?"
            confirm-label="Change subject"
            cancel-label="Keep current subject"
            destructive
            @update:open="pendingSubject = null"
            @confirm="confirmScopeChange"
        >
            A set only contains questions from its own subject. Changing it removes the {{ selected.length }} {{ selected.length === 1 ? 'question' : 'questions' }} you
            have added.
        </ConfirmDialog>
    </AppLayout>
</template>
