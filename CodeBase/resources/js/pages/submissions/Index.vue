<script setup lang="ts">
import DifficultyBadge from '@/components/app/DifficultyBadge.vue';
import EmptyState from '@/components/app/EmptyState.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import TypeBadge from '@/components/app/TypeBadge.vue';
import { Button } from '@/components/ui/button';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, formatMarks, formatRelative } from '@/lib/format';
import type { BreadcrumbItem, Paginated, QuestionSummary, Ref } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, Inbox, Search } from 'lucide-vue-next';

interface PendingSet {
    id: number;
    code: string;
    title: string;
    subject: Ref | null;
    creator: Ref | null;
    items_count: number;
    submitted_at: string | null;
}

const props = defineProps<{
    questions: Paginated<QuestionSummary>;
    sets: PendingSet[];
    filters: { q?: string; type?: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Teacher Submissions', href: '/submissions' },
];

const { filters, loading, clear, active } = useFilters(() => route('submissions.index'), props.filters, { q: '', type: '' });
</script>

<template>
    <Head title="Teacher Submissions" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Teacher Submissions" description="Questions and question sets waiting for a decision, oldest first. Open one to approve it or return it with feedback." />

        <section class="panel" aria-labelledby="questions-heading">
            <header class="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center">
                <h2 id="questions-heading" class="mr-auto font-semibold">
                    Questions
                    <span class="tabular ml-1.5 rounded-full bg-secondary px-2 py-0.5 text-sm font-medium">{{ questions.total }}</span>
                </h2>
                <div class="relative sm:w-64">
                    <label for="submission-search" class="sr-only">Search submissions</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <input id="submission-search" v-model="filters.q" type="search" placeholder="Search text or ID…" class="field-control pl-9" />
                </div>
                <div class="sm:w-40">
                    <label for="submission-type" class="sr-only">Question type</label>
                    <select id="submission-type" v-model="filters.type" class="field-control">
                        <option value="">MCQ and CQ</option>
                        <option value="mcq">MCQ only</option>
                        <option value="cq">CQ only</option>
                    </select>
                </div>
            </header>

            <ul v-if="questions.data.length" class="divide-y transition-opacity" :class="{ 'opacity-50': loading }" :aria-busy="loading">
                <li v-for="question in questions.data" :key="question.id" class="flex flex-col gap-3 p-4 md:flex-row md:items-center md:gap-5 md:px-5">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <TypeBadge :type="question.type" />
                            <span class="tabular text-xs text-muted-foreground">{{ question.code }}</span>
                        </div>
                        <Link :href="route('questions.show', question.id)" class="mt-1.5 block text-[0.9375rem] font-medium leading-6 underline-offset-4 hover:underline focus-visible:underline focus-visible:outline-none">
                            <span class="line-clamp-2">{{ question.preview || 'No question text' }}</span>
                        </Link>
                        <p class="mt-1 text-sm text-muted-foreground">{{ question.category?.name }} · {{ question.subject?.name }} · {{ question.chapter?.name }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm md:w-72 md:shrink-0 md:flex-col md:items-start md:gap-1">
                        <span>
                            <span class="font-medium">{{ question.creator?.name }}</span>
                            <span class="text-muted-foreground" :title="formatDateTime(question.submitted_at)"> · {{ formatRelative(question.submitted_at) }}</span>
                        </span>
                        <span class="flex items-center gap-3 text-muted-foreground">
                            <DifficultyBadge :difficulty="question.difficulty" />
                            <span class="tabular">{{ formatMarks(question.marks) }} marks</span>
                        </span>
                    </div>
                    <Button as-child class="shrink-0">
                        <Link :href="route('questions.show', question.id)">
                            Review
                            <ArrowRight aria-hidden="true" />
                        </Link>
                    </Button>
                </li>
            </ul>

            <EmptyState
                v-else
                :icon="Inbox"
                :title="active.length ? 'No submissions match these filters' : 'The review queue is empty'"
                :description="active.length ? 'Try a different search.' : 'When a teacher submits a question it appears here for approval.'"
            >
                <Button v-if="active.length" variant="outline" @click="clear()">Clear filters</Button>
            </EmptyState>

            <div v-if="questions.data.length" class="border-t">
                <Pagination :page="questions" label="submissions" />
            </div>
        </section>

        <section class="panel" aria-labelledby="sets-heading">
            <header class="border-b px-5 py-4">
                <h2 id="sets-heading" class="font-semibold">
                    Question sets
                    <span class="tabular ml-1.5 rounded-full bg-secondary px-2 py-0.5 text-sm font-medium">{{ sets.length }}</span>
                </h2>
            </header>
            <ul v-if="sets.length" class="divide-y">
                <li v-for="set in sets" :key="set.id" class="flex flex-col gap-3 p-4 md:flex-row md:items-center md:gap-5 md:px-5">
                    <div class="min-w-0 flex-1">
                        <Link :href="route('question-sets.show', set.id)" class="text-[0.9375rem] font-medium underline-offset-4 hover:underline">{{ set.title }}</Link>
                        <p class="mt-0.5 text-sm text-muted-foreground">
                            <span class="tabular">{{ set.code }}</span> · {{ set.subject?.name }} · {{ set.items_count }} {{ set.items_count === 1 ? 'question' : 'questions' }}
                        </p>
                    </div>
                    <p class="text-sm md:w-72 md:shrink-0">
                        <span class="font-medium">{{ set.creator?.name }}</span>
                        <span class="text-muted-foreground"> · {{ formatRelative(set.submitted_at) }}</span>
                    </p>
                    <Button as-child class="shrink-0">
                        <Link :href="route('question-sets.show', set.id)">
                            Review
                            <ArrowRight aria-hidden="true" />
                        </Link>
                    </Button>
                </li>
            </ul>
            <EmptyState v-else :icon="Inbox" title="No question sets are waiting" description="Sets submitted by teachers appear here for approval." />
        </section>
    </AppLayout>
</template>
