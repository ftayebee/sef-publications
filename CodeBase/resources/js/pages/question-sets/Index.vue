<script setup lang="ts">
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import EmptyState from '@/components/app/EmptyState.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMarks, formatRelative } from '@/lib/format';
import type { BreadcrumbItem, HierarchyCategory, Paginated, QuestionSetSummary, SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Eye, Layers, MoreHorizontal, Pencil, Plus, Search, Send, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    sets: Paginated<QuestionSetSummary>;
    filters: { q?: string; status?: string; subject_id?: number | string; mine?: boolean | string };
    hierarchy: HierarchyCategory[];
}>();

const page = usePage<SharedData>();
const isAdmin = computed(() => page.props.auth.user.role === 'admin');

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Question Sets', href: '/question-sets' },
];

const { filters, loading, clear, active } = useFilters(() => route('question-sets.index'), props.filters as Record<string, string | number | boolean>, {
    q: '',
    status: '',
    subject_id: '' as number | string,
    mine: false as boolean,
});

const deleting = ref<QuestionSetSummary | null>(null);
const processing = ref(false);

function submit(set: QuestionSetSummary) {
    router.post(route('question-sets.submit', set.id), {}, { preserveScroll: true });
}

function confirmDelete() {
    if (!deleting.value) {
        return;
    }

    router.delete(route('question-sets.destroy', deleting.value.id), {
        preserveScroll: true,
        onStart: () => (processing.value = true),
        onFinish: () => {
            processing.value = false;
            deleting.value = null;
        },
    });
}
</script>

<template>
    <Head title="Question Sets" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Question Sets" description="Ordered collections of approved questions, ready to become model tests and exam papers.">
            <Button as-child>
                <Link :href="route('question-sets.create')">
                    <Plus aria-hidden="true" />
                    New question set
                </Link>
            </Button>
        </PageHeader>

        <div class="panel">
            <div class="flex flex-col gap-3 border-b p-4 lg:flex-row lg:items-center">
                <div class="relative flex-1 lg:max-w-xs">
                    <label for="set-search" class="sr-only">Search question sets</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <input id="set-search" v-model="filters.q" type="search" placeholder="Search by title or ID…" class="field-control pl-9" />
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:flex">
                    <div class="lg:w-64">
                        <label for="set-subject" class="sr-only">Subject</label>
                        <select id="set-subject" v-model="filters.subject_id" class="field-control">
                            <option value="">All subjects</option>
                            <optgroup v-for="category in hierarchy.filter((item) => item.subjects.length)" :key="category.id" :label="category.name">
                                <option v-for="subject in category.subjects" :key="subject.id" :value="subject.id">{{ subject.name }}</option>
                            </optgroup>
                        </select>
                    </div>
                    <div class="lg:w-44">
                        <label for="set-status" class="sr-only">Status</label>
                        <select id="set-status" v-model="filters.status" class="field-control">
                            <option value="">Any status</option>
                            <option value="draft">Draft</option>
                            <option value="pending">Pending review</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Rejected</option>
                        </select>
                    </div>
                </div>
                <label class="flex cursor-pointer items-center gap-2 text-sm">
                    <input v-model="filters.mine" type="checkbox" class="size-4 rounded border-input accent-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
                    Only my sets
                </label>
                <Button v-if="active.length" variant="ghost" size="sm" @click="clear()">Clear filters</Button>
            </div>

            <template v-if="sets.data.length">
                <div class="hidden overflow-x-auto transition-opacity md:block" :class="{ 'opacity-50': loading }" :aria-busy="loading">
                    <table class="data-table min-w-[52rem]">
                        <thead>
                            <tr>
                                <th scope="col">Question set</th>
                                <th scope="col">Subject</th>
                                <th scope="col" class="text-right">Questions</th>
                                <th scope="col" class="text-right">Total marks</th>
                                <th scope="col">Creator</th>
                                <th scope="col">Status</th>
                                <th scope="col">Updated</th>
                                <th scope="col"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="set in sets.data" :key="set.id">
                                <td class="max-w-xs">
                                    <Link :href="route('question-sets.show', set.id)" class="block font-medium underline-offset-4 hover:underline focus-visible:underline focus-visible:outline-none">
                                        <span class="line-clamp-1">{{ set.title }}</span>
                                    </Link>
                                    <span class="tabular text-xs text-muted-foreground">{{ set.code }}</span>
                                </td>
                                <td>
                                    {{ set.subject?.name }}
                                    <span class="block text-xs text-muted-foreground">{{ set.chapter?.name ?? set.category?.name }}</span>
                                </td>
                                <td class="tabular text-right">{{ set.items_count }}</td>
                                <td class="tabular text-right">{{ formatMarks(set.total_marks) }}</td>
                                <td class="whitespace-nowrap">{{ set.creator?.name }}</td>
                                <td><StatusBadge :status="set.status" /></td>
                                <td class="whitespace-nowrap text-muted-foreground">{{ formatRelative(set.updated_at) }}</td>
                                <td>
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button variant="ghost" size="icon" :aria-label="`Actions for ${set.code}`">
                                                <MoreHorizontal aria-hidden="true" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end" class="w-48">
                                            <DropdownMenuItem as-child>
                                                <Link :href="route('question-sets.show', set.id)"><Eye aria-hidden="true" /> Preview</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem v-if="set.can.update" as-child>
                                                <Link :href="route('question-sets.edit', set.id)"><Pencil aria-hidden="true" /> Edit</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem v-if="set.can.submit" @select="submit(set)">
                                                <Send aria-hidden="true" /> {{ isAdmin ? 'Approve' : 'Submit for review' }}
                                            </DropdownMenuItem>
                                            <template v-if="set.can.delete">
                                                <DropdownMenuSeparator />
                                                <DropdownMenuItem class="text-destructive focus:text-destructive" @select="deleting = set">
                                                    <Trash2 aria-hidden="true" /> Delete
                                                </DropdownMenuItem>
                                            </template>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <ul class="divide-y transition-opacity md:hidden" :class="{ 'opacity-50': loading }" :aria-busy="loading">
                    <li v-for="set in sets.data" :key="set.id" class="flex items-start gap-3 p-4">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <StatusBadge :status="set.status" />
                                <span class="tabular text-xs text-muted-foreground">{{ set.code }}</span>
                            </div>
                            <Link :href="route('question-sets.show', set.id)" class="mt-1.5 block text-[0.9375rem] font-medium underline-offset-4 hover:underline">{{ set.title }}</Link>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ set.subject?.name }} · {{ set.items_count }} {{ set.items_count === 1 ? 'question' : 'questions' }} · {{ formatMarks(set.total_marks) }} marks
                            </p>
                            <p class="mt-0.5 text-sm text-muted-foreground">{{ set.creator?.name }} · {{ formatRelative(set.updated_at) }}</p>
                        </div>
                        <Button v-if="set.can.update" variant="outline" size="sm" as-child>
                            <Link :href="route('question-sets.edit', set.id)">Edit</Link>
                        </Button>
                    </li>
                </ul>

                <div class="border-t">
                    <Pagination :page="sets" label="question sets" />
                </div>
            </template>

            <EmptyState
                v-else
                :icon="Layers"
                :title="active.length ? 'No question sets match these filters' : 'No question sets yet'"
                :description="
                    active.length ? 'Try a different search or clear the filters.' : 'Pick approved questions from the bank, put them in order and save them as a set.'
                "
            >
                <Button v-if="active.length" variant="outline" @click="clear()">Clear filters</Button>
                <Button v-else as-child>
                    <Link :href="route('question-sets.create')">
                        <Plus aria-hidden="true" />
                        New question set
                    </Link>
                </Button>
            </EmptyState>
        </div>

        <ConfirmDialog
            :open="!!deleting"
            title="Delete this question set?"
            confirm-label="Delete set"
            destructive
            :processing="processing"
            @update:open="deleting = null"
            @confirm="confirmDelete"
        >
            “{{ deleting?.title }}” will be removed. The questions in it stay in the question bank.
        </ConfirmDialog>
    </AppLayout>
</template>
