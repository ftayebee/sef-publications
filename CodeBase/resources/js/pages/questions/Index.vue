<script setup lang="ts">
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import DifficultyBadge from '@/components/app/DifficultyBadge.vue';
import EmptyState from '@/components/app/EmptyState.vue';
import MathText from '@/components/app/MathText.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import TypeBadge from '@/components/app/TypeBadge.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useFilters } from '@/composables/useFilters';
import { useHierarchy } from '@/composables/useHierarchy';
import AppLayout from '@/layouts/AppLayout.vue';
import { difficultyLabels, formatDate, formatMarks, formatRelative, statusLabels, typeLabels } from '@/lib/format';
import type { BreadcrumbItem, HierarchyCategory, Paginated, QuestionSummary, Ref, SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Archive, ArchiveRestore, Copy, Eye, FilePlus2, Library, MoreHorizontal, Pencil, ScanEye, Search, Send, SlidersHorizontal, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    questions: Paginated<QuestionSummary>;
    filters: Record<string, string | number | boolean | undefined>;
    hierarchy: HierarchyCategory[];
    creators: Ref[];
}>();

const page = usePage<SharedData>();
const isAdmin = computed(() => page.props.auth.user.role === 'admin');

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Question Bank', href: '/questions' },
];

const defaults = {
    q: '',
    category_id: '' as number | string,
    subject_id: '' as number | string,
    chapter_id: '' as number | string,
    type: '',
    difficulty: '',
    status: '',
    creator_id: '' as number | string,
    mine: false as boolean,
    date_from: '',
    date_to: '',
};

// A deep link may carry only a chapter or subject; fill in its parents so the selectors agree.
const initial = { ...props.filters } as Record<string, string | number | boolean | undefined>;

if (initial.chapter_id || initial.subject_id) {
    for (const category of props.hierarchy) {
        for (const subject of category.subjects) {
            const matchesChapter = initial.chapter_id && subject.chapters.some((chapter) => chapter.id === Number(initial.chapter_id));
            const matchesSubject = initial.subject_id && subject.id === Number(initial.subject_id);

            if (matchesChapter || matchesSubject) {
                initial.category_id = category.id;
                initial.subject_id = subject.id;
            }
        }
    }
}

const { filters, loading, clear, active } = useFilters(() => route('questions.index'), initial as Partial<typeof defaults>, defaults);

const tree = useHierarchy(() => props.hierarchy, {
    category: () => filters.category_id,
    subject: () => filters.subject_id,
    chapter: () => filters.chapter_id,
});

// Dependent selectors: a child filter is dropped when its parent changes.
watch(
    () => filters.category_id,
    () => {
        if (filters.subject_id && !tree.subjects.value.some((subject) => subject.id === Number(filters.subject_id))) {
            filters.subject_id = '';
        }
    },
);

watch(
    () => filters.subject_id,
    () => {
        if (filters.chapter_id && !tree.chapters.value.some((chapter) => chapter.id === Number(filters.chapter_id))) {
            filters.chapter_id = '';
        }
    },
);

const showMore = ref(!!(filters.date_from || filters.date_to || filters.creator_id));

const chips = computed(() => {
    const labels: Record<string, () => string> = {
        q: () => `“${filters.q}”`,
        category_id: () => tree.category.value?.name ?? 'Category',
        subject_id: () => tree.subject.value?.name ?? 'Subject',
        chapter_id: () => tree.chapter.value?.name ?? 'Chapter',
        type: () => typeLabels[filters.type as keyof typeof typeLabels],
        difficulty: () => difficultyLabels[filters.difficulty as keyof typeof difficultyLabels],
        status: () => statusLabels[filters.status as keyof typeof statusLabels],
        creator_id: () => `By ${props.creators.find((creator) => creator.id === Number(filters.creator_id))?.name ?? 'creator'}`,
        mine: () => 'My questions',
        date_from: () => `Updated from ${formatDate(filters.date_from)}`,
        date_to: () => `Updated until ${formatDate(filters.date_to)}`,
    };

    return active.value.map((key) => ({ key, label: labels[key as string]?.() ?? String(key) }));
});

/* ---- Selection and bulk actions --------------------------------------- */

const selected = ref<number[]>([]);
const pageIds = computed(() => props.questions.data.map((question) => question.id));
const allSelected = computed(() => pageIds.value.length > 0 && pageIds.value.every((id) => selected.value.includes(id)));
const someSelected = computed(() => selected.value.length > 0 && !allSelected.value);

// Selection never outlives the rows it refers to.
watch(pageIds, (ids) => (selected.value = selected.value.filter((id) => ids.includes(id))));

function toggleAll() {
    selected.value = allSelected.value ? [] : [...pageIds.value];
}

const selectedRows = computed(() => props.questions.data.filter((question) => selected.value.includes(question.id)));
const canBulkSubmit = computed(() => selectedRows.value.some((question) => question.can?.submit));
const canBulkArchive = computed(() => selectedRows.value.some((question) => question.can?.archive));

const bulkProcessing = ref(false);
const confirmBulkArchive = ref(false);

function bulk(action: 'archive' | 'submit') {
    router.post(
        route('questions.bulk'),
        { action, ids: selected.value },
        {
            preserveScroll: true,
            onStart: () => (bulkProcessing.value = true),
            onFinish: () => {
                bulkProcessing.value = false;
                confirmBulkArchive.value = false;
                selected.value = [];
            },
        },
    );
}

/* ---- Row actions ------------------------------------------------------ */

const archiving = ref<QuestionSummary | null>(null);
const rowProcessing = ref(false);

function act(name: 'questions.submit' | 'questions.restore' | 'questions.duplicate' | 'questions.archive', question: QuestionSummary) {
    router.post(
        route(name, question.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (rowProcessing.value = true),
            onFinish: () => {
                rowProcessing.value = false;
                archiving.value = null;
            },
        },
    );
}

const submitLabel = computed(() => (isAdmin.value ? 'Publish' : 'Submit for review'));
</script>

<template>
    <Head title="Question Bank" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Question Bank"
            :description="isAdmin ? 'Every question in the bank, across all teachers and statuses.' : 'Your own questions and the approved questions of the bank.'"
        >
            <Button as-child>
                <Link :href="route('questions.create')">
                    <FilePlus2 aria-hidden="true" />
                    Create question
                </Link>
            </Button>
        </PageHeader>

        <div class="panel">
            <!-- Filters -->
            <div class="space-y-3 border-b p-4">
                <div class="flex flex-col gap-3 lg:flex-row">
                    <div class="relative flex-1">
                        <label for="question-search" class="sr-only">Search by question text or ID</label>
                        <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                        <input id="question-search" v-model="filters.q" type="search" placeholder="Search by question text or ID, e.g. Q-000012" class="field-control pl-9" />
                    </div>

                    <div v-if="!isAdmin" class="inline-flex shrink-0 rounded-md border border-input bg-muted/60 p-0.5 text-sm font-medium" role="group" aria-label="Whose questions to show">
                        <button
                            type="button"
                            class="rounded px-3 py-1.5 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            :class="!filters.mine ? 'bg-card shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                            :aria-pressed="!filters.mine"
                            @click="filters.mine = false"
                        >
                            All I can see
                        </button>
                        <button
                            type="button"
                            class="rounded px-3 py-1.5 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            :class="filters.mine ? 'bg-card shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                            :aria-pressed="filters.mine"
                            @click="filters.mine = true"
                        >
                            My questions
                        </button>
                    </div>

                    <Button variant="outline" class="shrink-0" :aria-expanded="showMore" aria-controls="more-filters" @click="showMore = !showMore">
                        <SlidersHorizontal aria-hidden="true" />
                        {{ showMore ? 'Fewer filters' : 'More filters' }}
                    </Button>
                </div>

                <div class="grid grid-cols-2 gap-3 lg:grid-cols-3 2xl:grid-cols-6">
                    <div>
                        <label for="filter-category" class="sr-only">Education category</label>
                        <select id="filter-category" v-model="filters.category_id" class="field-control">
                            <option value="">All categories</option>
                            <option v-for="category in tree.categories.value" :key="category.id" :value="category.id">{{ category.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="filter-subject" class="sr-only">Subject</label>
                        <select id="filter-subject" v-model="filters.subject_id" class="field-control" :disabled="!filters.category_id">
                            <option value="">{{ filters.category_id ? 'All subjects' : 'Subject (choose a category)' }}</option>
                            <option v-for="subject in tree.subjects.value" :key="subject.id" :value="subject.id">{{ subject.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="filter-chapter" class="sr-only">Chapter</label>
                        <select id="filter-chapter" v-model="filters.chapter_id" class="field-control" :disabled="!filters.subject_id">
                            <option value="">{{ filters.subject_id ? 'All chapters' : 'Chapter (choose a subject)' }}</option>
                            <option v-for="chapter in tree.chapters.value" :key="chapter.id" :value="chapter.id">{{ chapter.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="filter-type" class="sr-only">Question type</label>
                        <select id="filter-type" v-model="filters.type" class="field-control">
                            <option value="">MCQ and CQ</option>
                            <option value="mcq">MCQ only</option>
                            <option value="cq">CQ only</option>
                        </select>
                    </div>
                    <div>
                        <label for="filter-difficulty" class="sr-only">Difficulty</label>
                        <select id="filter-difficulty" v-model="filters.difficulty" class="field-control">
                            <option value="">Any difficulty</option>
                            <option value="easy">Easy</option>
                            <option value="medium">Medium</option>
                            <option value="hard">Hard</option>
                        </select>
                    </div>
                    <div>
                        <label for="filter-status" class="sr-only">Status</label>
                        <select id="filter-status" v-model="filters.status" class="field-control">
                            <option value="">Any status</option>
                            <option value="draft">Draft</option>
                            <option value="pending">Pending review</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Rejected</option>
                            <option value="archived">Archived</option>
                        </select>
                    </div>
                </div>

                <div v-show="showMore" id="more-filters" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6">
                    <div v-if="isAdmin">
                        <label for="filter-creator" class="mb-1 block text-xs font-medium text-muted-foreground">Created by</label>
                        <select id="filter-creator" v-model="filters.creator_id" class="field-control">
                            <option value="">Anyone</option>
                            <option v-for="creator in creators" :key="creator.id" :value="creator.id">{{ creator.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="filter-from" class="mb-1 block text-xs font-medium text-muted-foreground">Updated from</label>
                        <input id="filter-from" v-model="filters.date_from" type="date" class="field-control" :max="filters.date_to || undefined" />
                    </div>
                    <div>
                        <label for="filter-to" class="mb-1 block text-xs font-medium text-muted-foreground">Updated until</label>
                        <input id="filter-to" v-model="filters.date_to" type="date" class="field-control" :min="filters.date_from || undefined" />
                    </div>
                </div>

                <!-- Active filter indicators -->
                <div v-if="chips.length" class="flex flex-wrap items-center gap-2 pt-1">
                    <span class="text-sm text-muted-foreground">Filtered by</span>
                    <button
                        v-for="chip in chips"
                        :key="String(chip.key)"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-full border bg-card py-0.5 pl-2.5 pr-1.5 text-sm transition-colors hover:border-input hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        @click="clear(chip.key)"
                    >
                        <span class="max-w-48 truncate">{{ chip.label }}</span>
                        <X class="size-3.5 text-muted-foreground" aria-hidden="true" />
                        <span class="sr-only">Remove filter</span>
                    </button>
                    <button type="button" class="ml-1 rounded text-sm font-medium text-primary underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" @click="clear()">
                        Clear all
                    </button>
                </div>
            </div>

            <!-- Bulk bar -->
            <div v-if="selected.length" class="flex flex-wrap items-center gap-3 border-b bg-brand/10 px-4 py-2.5 text-sm" role="region" aria-label="Bulk actions">
                <span class="font-medium">{{ selected.length }} selected</span>
                <Button v-if="canBulkSubmit" size="sm" :disabled="bulkProcessing" @click="bulk('submit')">
                    <Send aria-hidden="true" />
                    {{ submitLabel }}
                </Button>
                <Button v-if="canBulkArchive" size="sm" variant="outline" :disabled="bulkProcessing" @click="confirmBulkArchive = true">
                    <Archive aria-hidden="true" />
                    Archive
                </Button>
                <span v-if="!canBulkSubmit && !canBulkArchive" class="text-muted-foreground">No bulk actions are available for this selection.</span>
                <button type="button" class="ml-auto rounded text-sm font-medium underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" @click="selected = []">
                    Clear selection
                </button>
            </div>

            <template v-if="questions.data.length">
                <!-- Desktop table -->
                <div class="hidden overflow-x-auto transition-opacity lg:block" :class="{ 'opacity-50': loading }" :aria-busy="loading">
                    <table class="data-table min-w-[68rem] [&_td]:px-3 [&_th]:px-3">
                        <thead>
                            <tr>
                                <th scope="col" class="w-10">
                                    <input
                                        type="checkbox"
                                        class="size-4 rounded border-input accent-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        :checked="allSelected"
                                        :indeterminate="someSelected"
                                        aria-label="Select all questions on this page"
                                        @change="toggleAll"
                                    />
                                </th>
                                <th scope="col">Question</th>
                                <th scope="col">Type</th>
                                <th scope="col" class="hidden 2xl:table-cell">Category</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Chapter</th>
                                <th scope="col">Difficulty</th>
                                <th scope="col" class="text-right">Marks</th>
                                <th scope="col">Creator</th>
                                <th scope="col">Status</th>
                                <th scope="col">Updated</th>
                                <th scope="col"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="question in questions.data" :key="question.id" :class="{ '!bg-brand/5': selected.includes(question.id) }">
                                <td>
                                    <input
                                        v-model="selected"
                                        type="checkbox"
                                        :value="question.id"
                                        class="size-4 rounded border-input accent-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        :aria-label="`Select ${question.code}`"
                                    />
                                </td>
                                <td class="min-w-[17rem] max-w-[24rem]">
                                    <Link
                                        :href="route('questions.show', question.id)"
                                        class="block font-medium underline-offset-4 hover:underline focus-visible:underline focus-visible:outline-none"
                                    >
                                        <MathText v-if="question.preview" :text="question.preview" class="line-clamp-2 !whitespace-normal" />
                                        <span v-else class="italic text-muted-foreground">No question text yet</span>
                                    </Link>
                                    <span class="tabular text-xs text-muted-foreground">{{ question.code }}</span>
                                </td>
                                <td><TypeBadge :type="question.type" /></td>
                                <td class="hidden whitespace-nowrap text-muted-foreground 2xl:table-cell">{{ question.category?.name }}</td>
                                <td>
                                    {{ question.subject?.name }}
                                    <span class="block whitespace-nowrap text-xs text-muted-foreground 2xl:hidden">{{ question.category?.name }}</span>
                                </td>
                                <td>{{ question.chapter?.name }}</td>
                                <td><DifficultyBadge :difficulty="question.difficulty" /></td>
                                <td class="tabular text-right">{{ formatMarks(question.marks) }}</td>
                                <td class="whitespace-nowrap">{{ question.creator?.name }}</td>
                                <td><StatusBadge :status="question.status" :archived="question.archived" /></td>
                                <td class="whitespace-nowrap text-muted-foreground" :title="formatDate(question.updated_at)">{{ formatRelative(question.updated_at) }}</td>
                                <td>
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button variant="ghost" size="icon" :aria-label="`Actions for ${question.code}`">
                                                <MoreHorizontal aria-hidden="true" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end" class="w-52">
                                            <DropdownMenuItem as-child>
                                                <Link :href="route('questions.show', question.id)"><Eye aria-hidden="true" /> View question</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem as-child>
                                                <Link :href="route('questions.show', { question: question.id, view: 'student' })"><ScanEye aria-hidden="true" /> Preview as student</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem v-if="question.can?.update" as-child>
                                                <Link :href="route('questions.edit', question.id)"><Pencil aria-hidden="true" /> Edit</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem v-if="question.can?.duplicate" @select="act('questions.duplicate', question)">
                                                <Copy aria-hidden="true" /> Duplicate
                                            </DropdownMenuItem>
                                            <DropdownMenuItem v-if="question.can?.submit" @select="act('questions.submit', question)">
                                                <Send aria-hidden="true" /> {{ submitLabel }}
                                            </DropdownMenuItem>
                                            <template v-if="question.can?.archive || question.can?.restore">
                                                <DropdownMenuSeparator />
                                                <DropdownMenuItem v-if="question.can?.archive" class="text-destructive focus:text-destructive" @select="archiving = question">
                                                    <Archive aria-hidden="true" /> Archive
                                                </DropdownMenuItem>
                                                <DropdownMenuItem v-if="question.can?.restore" @select="act('questions.restore', question)">
                                                    <ArchiveRestore aria-hidden="true" /> Restore
                                                </DropdownMenuItem>
                                            </template>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile and tablet cards -->
                <ul class="divide-y transition-opacity lg:hidden" :class="{ 'opacity-50': loading }" :aria-busy="loading">
                    <li v-for="question in questions.data" :key="question.id" class="flex gap-3 p-4" :class="{ 'bg-brand/5': selected.includes(question.id) }">
                        <input
                            v-model="selected"
                            type="checkbox"
                            :value="question.id"
                            class="mt-1 size-4 shrink-0 rounded border-input accent-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            :aria-label="`Select ${question.code}`"
                        />
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <TypeBadge :type="question.type" />
                                <StatusBadge :status="question.status" :archived="question.archived" />
                                <span class="tabular text-xs text-muted-foreground">{{ question.code }}</span>
                            </div>
                            <Link :href="route('questions.show', question.id)" class="mt-2 block text-[0.9375rem] font-medium leading-6 underline-offset-4 hover:underline">
                                <MathText v-if="question.preview" :text="question.preview" class="line-clamp-3 !whitespace-normal" />
                                <span v-else class="italic text-muted-foreground">No question text yet</span>
                            </Link>
                            <p class="mt-1.5 text-sm text-muted-foreground">{{ question.category?.name }} · {{ question.subject?.name }} · {{ question.chapter?.name }}</p>
                            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                                <DifficultyBadge :difficulty="question.difficulty" />
                                <span class="tabular">{{ formatMarks(question.marks) }} marks</span>
                                <span class="text-muted-foreground">{{ question.creator?.name }} · {{ formatRelative(question.updated_at) }}</span>
                            </div>
                        </div>
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button variant="ghost" size="icon" class="-mr-2 shrink-0" :aria-label="`Actions for ${question.code}`">
                                    <MoreHorizontal aria-hidden="true" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" class="w-52">
                                <DropdownMenuItem as-child>
                                    <Link :href="route('questions.show', question.id)"><Eye aria-hidden="true" /> View question</Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem as-child>
                                    <Link :href="route('questions.show', { question: question.id, view: 'student' })"><ScanEye aria-hidden="true" /> Preview as student</Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem v-if="question.can?.update" as-child>
                                    <Link :href="route('questions.edit', question.id)"><Pencil aria-hidden="true" /> Edit</Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem v-if="question.can?.duplicate" @select="act('questions.duplicate', question)">
                                    <Copy aria-hidden="true" /> Duplicate
                                </DropdownMenuItem>
                                <DropdownMenuItem v-if="question.can?.submit" @select="act('questions.submit', question)">
                                    <Send aria-hidden="true" /> {{ submitLabel }}
                                </DropdownMenuItem>
                                <template v-if="question.can?.archive || question.can?.restore">
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem v-if="question.can?.archive" class="text-destructive focus:text-destructive" @select="archiving = question">
                                        <Archive aria-hidden="true" /> Archive
                                    </DropdownMenuItem>
                                    <DropdownMenuItem v-if="question.can?.restore" @select="act('questions.restore', question)">
                                        <ArchiveRestore aria-hidden="true" /> Restore
                                    </DropdownMenuItem>
                                </template>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </li>
                </ul>

                <div class="border-t">
                    <Pagination :page="questions" label="questions" />
                </div>
            </template>

            <EmptyState
                v-else
                :icon="Library"
                :title="chips.length ? 'No questions match these filters' : 'No questions yet'"
                :description="
                    chips.length
                        ? 'Try removing a filter or searching for something else.'
                        : 'Questions you create will be listed here, along with every approved question in the bank.'
                "
            >
                <Button v-if="chips.length" variant="outline" @click="clear()">Clear all filters</Button>
                <Button v-else as-child>
                    <Link :href="route('questions.create')">
                        <FilePlus2 aria-hidden="true" />
                        Create question
                    </Link>
                </Button>
            </EmptyState>
        </div>

        <ConfirmDialog
            :open="!!archiving"
            title="Archive this question?"
            confirm-label="Archive question"
            destructive
            :processing="rowProcessing"
            @update:open="archiving = null"
            @confirm="archiving && act('questions.archive', archiving)"
        >
            {{ archiving?.code }} will be hidden from the question bank and can no longer be added to question sets. You can restore it later from the Archived
            filter.
        </ConfirmDialog>

        <ConfirmDialog
            v-model:open="confirmBulkArchive"
            :title="`Archive ${selected.length} ${selected.length === 1 ? 'question' : 'questions'}?`"
            confirm-label="Archive selected"
            destructive
            :processing="bulkProcessing"
            @confirm="bulk('archive')"
        >
            Archived questions are hidden from the question bank and cannot be added to question sets. Questions you are not allowed to archive are skipped.
        </ConfirmDialog>
    </AppLayout>
</template>
