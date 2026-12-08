<script setup lang="ts">
import ActivityFeed from '@/components/app/ActivityFeed.vue';
import DifficultyBadge from '@/components/app/DifficultyBadge.vue';
import EmptyState from '@/components/app/EmptyState.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import TypeBadge from '@/components/app/TypeBadge.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMarks, formatRelative } from '@/lib/format';
import type { ActivityEntry, BreadcrumbItem, QuestionSummary, SharedData, UserRole } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, FilePlus2, GraduationCap, Inbox, Library, Sparkles } from 'lucide-vue-next';
import { computed } from 'vue';

type Stats = Record<
    'total' | 'mcq' | 'cq' | 'draft' | 'pending' | 'approved' | 'rejected' | 'easy' | 'medium' | 'hard' | 'subjects' | 'chapters',
    number
>;

const props = defineProps<{
    role: UserRole;
    stats?: Partial<Stats>;
    recentQuestions?: QuestionSummary[];
    pendingSubmissions?: QuestionSummary[];
    activity?: ActivityEntry[];
}>();

const page = usePage<SharedData>();
const firstName = computed(() => page.props.auth.user.name.split(' ')[0]);
const isAdmin = computed(() => props.role === 'admin');
const stat = (key: keyof Stats) => props.stats?.[key] ?? 0;
const isEmpty = computed(() => stat('total') === 0);

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

interface Tile {
    label: string;
    value: number;
    href: string;
    hint?: string;
}

const tiles = computed<Tile[]>(() => {
    const list = (query: Record<string, string | number> = {}) => route('questions.index', isAdmin.value ? query : { mine: 1, ...query });

    if (isAdmin.value) {
        return [
            { label: 'Total questions', value: stat('total'), href: list() },
            { label: 'MCQ questions', value: stat('mcq'), href: list({ type: 'mcq' }) },
            { label: 'CQ questions', value: stat('cq'), href: list({ type: 'cq' }) },
            { label: 'Draft questions', value: stat('draft'), href: list({ status: 'draft' }) },
            { label: 'Pending review', value: stat('pending'), href: route('submissions.index'), hint: stat('pending') > 0 ? 'Needs a decision' : undefined },
            { label: 'Approved questions', value: stat('approved'), href: list({ status: 'approved' }) },
            { label: 'Total subjects', value: stat('subjects'), href: route('subjects.index') },
            { label: 'Total chapters', value: stat('chapters'), href: route('chapters.index') },
        ];
    }

    return [
        { label: 'My questions', value: stat('total'), href: list() },
        { label: 'My drafts', value: stat('draft'), href: list({ status: 'draft' }) },
        { label: 'Pending review', value: stat('pending'), href: list({ status: 'pending' }) },
        { label: 'Approved questions', value: stat('approved'), href: list({ status: 'approved' }) },
        { label: 'Rejected questions', value: stat('rejected'), href: list({ status: 'rejected' }), hint: stat('rejected') > 0 ? 'Needs changes' : undefined },
    ];
});

const percent = (part: number, whole: number) => (whole > 0 ? Math.round((part / whole) * 100) : 0);

const typeSplit = computed(() => [
    { key: 'mcq', label: 'MCQ', value: stat('mcq'), share: percent(stat('mcq'), stat('total')), bar: 'bg-sky-600' },
    { key: 'cq', label: 'CQ', value: stat('cq'), share: percent(stat('cq'), stat('total')), bar: 'bg-navy dark:bg-slate-300' },
]);

const difficultySplit = computed(() =>
    (['easy', 'medium', 'hard'] as const).map((level) => ({
        level,
        value: stat(level),
        share: percent(stat(level), stat('total')),
    })),
);
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <!-- Students: the learner panel is a later phase. -->
        <template v-if="role === 'student'">
            <PageHeader :title="`Welcome, ${firstName}`" />
            <div class="panel">
                <EmptyState
                    :icon="GraduationCap"
                    title="Your student panel is on its way"
                    description="Practice questions, mock exams and results will appear here in an upcoming release. Your account is ready for when they do."
                />
            </div>
        </template>

        <template v-else>
            <PageHeader
                :title="`Welcome back, ${firstName}`"
                :description="isAdmin ? 'The state of the question bank and what is waiting for you.' : 'Your questions and where they are in review.'"
            >
                <Button as-child>
                    <Link :href="route('questions.create')">
                        <FilePlus2 aria-hidden="true" />
                        Create question
                    </Link>
                </Button>
            </PageHeader>

            <!-- Zero state -->
            <div v-if="isEmpty" class="panel overflow-hidden">
                <div class="grid items-center gap-6 p-6 md:grid-cols-[1fr_auto] md:p-10">
                    <div class="max-w-xl">
                        <div class="mb-4 flex size-11 items-center justify-center rounded-full bg-brand/15 text-primary">
                            <Sparkles class="size-5" aria-hidden="true" />
                        </div>
                        <h2 class="text-xl font-semibold tracking-tight">{{ isAdmin ? 'The question bank is empty' : 'You have not written a question yet' }}</h2>
                        <p class="mt-2 text-[0.9375rem] leading-6 text-muted-foreground">
                            Write your first MCQ or creative question. The wizard walks you through choosing the class, subject and chapter, entering the
                            content, and previewing it before you save.
                        </p>
                        <p v-if="isAdmin && stat('subjects') === 0" class="mt-2 text-[0.9375rem] leading-6 text-muted-foreground">
                            There are no subjects yet, so start by
                            <Link :href="route('subjects.index')" class="font-medium text-primary underline underline-offset-4">adding subjects and chapters</Link>.
                        </p>
                    </div>
                    <Button as-child size="lg">
                        <Link :href="route('questions.create')">
                            <FilePlus2 aria-hidden="true" />
                            Create the first question
                        </Link>
                    </Button>
                </div>
            </div>

            <!-- Statistics: one ruled panel instead of a wall of cards. -->
            <section aria-label="Statistics" class="panel overflow-hidden">
                <dl class="grid grid-cols-2 gap-px bg-border" :class="isAdmin ? 'md:grid-cols-4' : 'md:grid-cols-5'">
                    <div
                        v-for="tile in tiles"
                        :key="tile.label"
                        class="group relative bg-card p-4 transition-colors focus-within:bg-muted/50 hover:bg-muted/50 md:p-5"
                        :class="{ 'col-span-2 md:col-span-1': !isAdmin && tile === tiles[0] }"
                    >
                        <dt class="text-sm text-muted-foreground">
                            <Link :href="tile.href" class="after:absolute after:inset-0 focus-visible:outline-none">{{ tile.label }}</Link>
                        </dt>
                        <dd class="mt-1.5 flex items-baseline gap-2">
                            <span class="tabular text-[1.75rem] font-semibold leading-none tracking-tight">{{ tile.value.toLocaleString() }}</span>
                            <span v-if="tile.hint" class="text-xs font-medium text-amber-700 dark:text-amber-300">{{ tile.hint }}</span>
                        </dd>
                        <ArrowRight
                            class="absolute right-4 top-4 size-4 text-muted-foreground opacity-0 transition-opacity group-focus-within:opacity-100 group-hover:opacity-100"
                            aria-hidden="true"
                        />
                    </div>
                </dl>
            </section>

            <div v-if="!isEmpty" class="grid gap-6 xl:grid-cols-3">
                <!-- Pending submissions -->
                <section class="panel flex flex-col xl:col-span-2" aria-labelledby="pending-heading">
                    <header class="flex items-center justify-between gap-3 border-b px-5 py-4">
                        <h2 id="pending-heading" class="font-semibold">{{ isAdmin ? 'Waiting for your review' : 'Waiting for review' }}</h2>
                        <Link
                            v-if="isAdmin && pendingSubmissions?.length"
                            :href="route('submissions.index')"
                            class="text-sm font-medium text-primary underline-offset-4 hover:underline"
                        >
                            Open review queue
                        </Link>
                    </header>

                    <ul v-if="pendingSubmissions?.length" class="divide-y">
                        <li v-for="question in pendingSubmissions" :key="question.id">
                            <Link :href="route('questions.show', question.id)" class="flex items-start gap-3 px-5 py-3.5 transition-colors hover:bg-muted/40 focus-visible:bg-muted/60 focus-visible:outline-none">
                                <TypeBadge :type="question.type" class="mt-0.5" />
                                <span class="min-w-0 flex-1">
                                    <span class="line-clamp-1 text-[0.9375rem] font-medium">{{ question.preview || 'Untitled question' }}</span>
                                    <span class="mt-0.5 block text-sm text-muted-foreground">
                                        {{ question.code }} · {{ question.subject?.name }} · {{ question.chapter?.name }}
                                        <template v-if="isAdmin"> · by {{ question.creator?.name }}</template>
                                    </span>
                                </span>
                                <span class="shrink-0 whitespace-nowrap text-sm text-muted-foreground">{{ formatRelative(question.submitted_at) }}</span>
                            </Link>
                        </li>
                    </ul>
                    <EmptyState
                        v-else
                        :icon="Inbox"
                        :title="isAdmin ? 'Nothing is waiting for review' : 'Nothing is in review'"
                        :description="isAdmin ? 'New teacher submissions will be listed here.' : 'Questions you submit will be listed here until an administrator decides on them.'"
                    />
                </section>

                <!-- Distribution -->
                <section class="panel" aria-labelledby="distribution-heading">
                    <header class="border-b px-5 py-4">
                        <h2 id="distribution-heading" class="font-semibold">Question types</h2>
                    </header>
                    <div class="space-y-6 p-5">
                        <div>
                            <div class="flex h-3 overflow-hidden rounded-full bg-muted" role="img" :aria-label="`${typeSplit[0].share}% MCQ, ${typeSplit[1].share}% CQ`">
                                <div v-for="segment in typeSplit" :key="segment.key" :class="segment.bar" :style="{ width: `${segment.share}%` }" />
                            </div>
                            <dl class="mt-3 grid grid-cols-2 gap-4">
                                <div v-for="segment in typeSplit" :key="segment.key">
                                    <dt class="flex items-center gap-2 text-sm text-muted-foreground">
                                        <span class="size-2.5 rounded-sm" :class="segment.bar" aria-hidden="true" />
                                        {{ segment.label }}
                                    </dt>
                                    <dd class="tabular mt-0.5 text-lg font-semibold">
                                        {{ segment.value.toLocaleString() }}
                                        <span class="text-sm font-normal text-muted-foreground">{{ segment.share }}%</span>
                                    </dd>
                                </div>
                            </dl>
                        </div>

                        <div>
                            <h3 class="mb-3 text-sm font-medium">By difficulty</h3>
                            <dl class="space-y-2.5">
                                <div v-for="row in difficultySplit" :key="row.level" class="grid grid-cols-[5.5rem_1fr_2.5rem] items-center gap-3 text-sm">
                                    <dt><DifficultyBadge :difficulty="row.level" /></dt>
                                    <dd class="h-2 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                                        <div class="h-full rounded-full bg-brand" :style="{ width: `${row.share}%` }" />
                                    </dd>
                                    <dd class="tabular text-right font-medium">{{ row.value }}</dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                </section>
            </div>

            <div v-if="!isEmpty" class="grid gap-6 xl:grid-cols-3">
                <!-- Recent questions -->
                <section class="panel min-w-0 xl:col-span-2" aria-labelledby="recent-heading">
                    <header class="flex items-center justify-between gap-3 border-b px-5 py-4">
                        <h2 id="recent-heading" class="font-semibold">{{ isAdmin ? 'Recently updated questions' : 'My recent questions' }}</h2>
                        <Link :href="route('questions.index', isAdmin ? {} : { mine: 1 })" class="text-sm font-medium text-primary underline-offset-4 hover:underline">
                            View all
                        </Link>
                    </header>
                    <div class="overflow-x-auto">
                        <table class="data-table min-w-[40rem]">
                            <thead>
                                <tr>
                                    <th scope="col">Question</th>
                                    <th scope="col">Type</th>
                                    <th scope="col">Subject</th>
                                    <th scope="col" class="text-right">Marks</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Updated</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="question in recentQuestions" :key="question.id">
                                    <td class="max-w-xs">
                                        <Link :href="route('questions.show', question.id)" class="block font-medium underline-offset-4 hover:underline focus-visible:underline focus-visible:outline-none">
                                            <span class="line-clamp-1">{{ question.preview || 'Untitled question' }}</span>
                                        </Link>
                                        <span class="text-xs text-muted-foreground">{{ question.code }}</span>
                                    </td>
                                    <td><TypeBadge :type="question.type" /></td>
                                    <td class="whitespace-nowrap">{{ question.subject?.name }}</td>
                                    <td class="tabular text-right">{{ formatMarks(question.marks) }}</td>
                                    <td><StatusBadge :status="question.status" /></td>
                                    <td class="whitespace-nowrap text-muted-foreground">{{ formatRelative(question.updated_at) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- Activity -->
                <section class="panel" aria-labelledby="activity-heading">
                    <header class="border-b px-5 py-4">
                        <h2 id="activity-heading" class="font-semibold">Recent activity</h2>
                    </header>
                    <div v-if="activity?.length" class="p-5">
                        <ActivityFeed :entries="activity" />
                    </div>
                    <EmptyState v-else :icon="Library" title="No activity yet" description="Edits, submissions and review decisions will show up here." />
                </section>
            </div>
        </template>
    </AppLayout>
</template>
