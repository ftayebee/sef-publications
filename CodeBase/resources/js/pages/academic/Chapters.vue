<script setup lang="ts">
import Badge from '@/components/app/Badge.vue';
import ConfirmDialog from '@/components/app/ConfirmDialog.vue';
import EmptyState from '@/components/app/EmptyState.vue';
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useFilters } from '@/composables/useFilters';
import { useHierarchy } from '@/composables/useHierarchy';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, HierarchyCategory, Paginated, Ref } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ListTree, LoaderCircle, Pencil, Plus, Search, Trash2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

interface Chapter {
    id: number;
    subject_id: number;
    name: string;
    sort_order: number;
    is_active: boolean;
    subject: Ref & { education_category_id: number; category: Ref };
    questions_count: number;
}

const props = defineProps<{
    chapters: Paginated<Chapter>;
    hierarchy: HierarchyCategory[];
    filters: { q?: string; category_id?: number | string; subject_id?: number | string; status?: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Chapters', href: '/chapters' },
];

const { filters, loading, clear, active } = useFilters(() => route('chapters.index'), props.filters, {
    q: '',
    category_id: '' as number | string,
    subject_id: '' as number | string,
    status: '',
});

const filterTree = useHierarchy(() => props.hierarchy, { category: () => filters.category_id, subject: () => filters.subject_id });

// The subject filter only makes sense inside the chosen category.
watch(
    () => filters.category_id,
    () => {
        if (filters.subject_id && !filterTree.subjects.value.some((subject) => subject.id === Number(filters.subject_id))) {
            filters.subject_id = '';
        }
    },
);

const hasSubjects = computed(() => props.hierarchy.some((category) => category.subjects.length > 0));

/* ---- Create / edit ---------------------------------------------------- */

const dialogOpen = ref(false);
const editing = ref<Chapter | null>(null);
const formCategory = ref<number | string>('');
const form = useForm({ subject_id: '' as number | string, name: '', sort_order: 0 as number | string, is_active: true as boolean });
const formTree = useHierarchy(() => props.hierarchy, { category: formCategory, subject: () => form.subject_id });

function changeFormCategory() {
    form.subject_id = '';
}

function openCreate() {
    editing.value = null;
    formCategory.value = filters.category_id || '';
    form.defaults({ subject_id: filters.subject_id || '', name: '', sort_order: 0, is_active: true });
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function openEdit(chapter: Chapter) {
    editing.value = chapter;
    formCategory.value = chapter.subject.education_category_id;
    form.defaults({ subject_id: chapter.subject_id, name: chapter.name, sort_order: chapter.sort_order, is_active: chapter.is_active });
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function save() {
    const options = { preserveScroll: true, onSuccess: () => (dialogOpen.value = false) };

    if (editing.value) {
        form.put(route('chapters.update', editing.value.id), options);
    } else {
        form.post(route('chapters.store'), options);
    }
}

/* ---- Delete ----------------------------------------------------------- */

const deleting = ref<Chapter | null>(null);
const deleteProcessing = ref(false);

function confirmDelete() {
    if (!deleting.value) {
        return;
    }

    router.delete(route('chapters.destroy', deleting.value.id), {
        preserveScroll: true,
        onStart: () => (deleteProcessing.value = true),
        onFinish: () => {
            deleteProcessing.value = false;
            deleting.value = null;
        },
    });
}
</script>

<template>
    <Head title="Chapters" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Chapters" description="Chapters divide a subject into the units that questions are written for.">
            <Button :disabled="!hasSubjects" @click="openCreate">
                <Plus aria-hidden="true" />
                New chapter
            </Button>
        </PageHeader>

        <div class="panel">
            <div class="flex flex-col gap-3 border-b p-4 xl:flex-row xl:items-center">
                <div class="relative flex-1 xl:max-w-xs">
                    <label for="chapter-search" class="sr-only">Search chapters</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <input id="chapter-search" v-model="filters.q" type="search" placeholder="Search chapters…" class="field-control pl-9" />
                </div>
                <div class="grid gap-3 sm:grid-cols-3 xl:flex">
                    <div class="xl:w-52">
                        <label for="chapter-category-filter" class="sr-only">Education category</label>
                        <select id="chapter-category-filter" v-model="filters.category_id" class="field-control">
                            <option value="">All categories</option>
                            <option v-for="category in filterTree.categories.value" :key="category.id" :value="category.id">{{ category.name }}</option>
                        </select>
                    </div>
                    <div class="xl:w-48">
                        <label for="chapter-subject-filter" class="sr-only">Subject</label>
                        <select id="chapter-subject-filter" v-model="filters.subject_id" class="field-control" :disabled="!filters.category_id">
                            <option value="">{{ filters.category_id ? 'All subjects' : 'Choose a category first' }}</option>
                            <option v-for="subject in filterTree.subjects.value" :key="subject.id" :value="subject.id">{{ subject.name }}</option>
                        </select>
                    </div>
                    <div class="xl:w-40">
                        <label for="chapter-status" class="sr-only">Status</label>
                        <select id="chapter-status" v-model="filters.status" class="field-control">
                            <option value="">Any status</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <Button v-if="active.length" variant="ghost" size="sm" @click="clear()">Clear filters</Button>
            </div>

            <div v-if="chapters.data.length" class="overflow-x-auto transition-opacity" :class="{ 'opacity-50': loading }" :aria-busy="loading">
                <table class="data-table min-w-[46rem]">
                    <thead>
                        <tr>
                            <th scope="col" class="w-16 text-right">Order</th>
                            <th scope="col">Chapter</th>
                            <th scope="col">Subject</th>
                            <th scope="col">Category</th>
                            <th scope="col" class="text-right">Questions</th>
                            <th scope="col">Status</th>
                            <th scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="chapter in chapters.data" :key="chapter.id">
                            <td class="tabular text-right text-muted-foreground">{{ chapter.sort_order }}</td>
                            <td class="font-medium">{{ chapter.name }}</td>
                            <td class="whitespace-nowrap">{{ chapter.subject.name }}</td>
                            <td class="whitespace-nowrap text-muted-foreground">{{ chapter.subject.category.name }}</td>
                            <td class="tabular text-right">
                                <Link :href="route('questions.index', { chapter_id: chapter.id })" class="font-medium text-primary underline-offset-4 hover:underline">
                                    {{ chapter.questions_count }}
                                </Link>
                            </td>
                            <td>
                                <Badge :tone="chapter.is_active ? 'success' : 'neutral'" dot>{{ chapter.is_active ? 'Active' : 'Inactive' }}</Badge>
                            </td>
                            <td>
                                <div class="flex justify-end gap-1">
                                    <Button variant="ghost" size="icon" :aria-label="`Edit ${chapter.name}`" @click="openEdit(chapter)">
                                        <Pencil aria-hidden="true" />
                                    </Button>
                                    <Button variant="ghost" size="icon" :aria-label="`Delete ${chapter.name}`" @click="deleting = chapter">
                                        <Trash2 aria-hidden="true" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState
                v-else
                :icon="ListTree"
                :title="active.length ? 'No chapters match these filters' : 'No chapters yet'"
                :description="
                    active.length
                        ? 'Try a different search or clear the filters.'
                        : hasSubjects
                          ? 'Add the chapters of each subject so questions can be filed under them.'
                          : 'Create a subject first, then add its chapters.'
                "
            >
                <Button v-if="active.length" variant="outline" @click="clear()">Clear filters</Button>
                <Button v-else-if="hasSubjects" @click="openCreate">
                    <Plus aria-hidden="true" />
                    New chapter
                </Button>
                <Button v-else as-child>
                    <Link :href="route('subjects.index')">Go to subjects</Link>
                </Button>
            </EmptyState>

            <div v-if="chapters.data.length" class="border-t">
                <Pagination :page="chapters" label="chapters" />
            </div>
        </div>

        <Dialog v-model:open="dialogOpen">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit chapter' : 'New chapter' }}</DialogTitle>
                    <DialogDescription>A chapter that already has questions cannot be moved to another subject.</DialogDescription>
                </DialogHeader>

                <form class="grid gap-4" @submit.prevent="save">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Education category" for="chapter-category" required>
                            <select id="chapter-category" v-model="formCategory" class="field-control" required @change="changeFormCategory">
                                <option value="" disabled>Select a category</option>
                                <option v-for="category in formTree.categories.value" :key="category.id" :value="category.id">{{ category.name }}</option>
                            </select>
                        </FormField>

                        <FormField label="Subject" for="chapter-subject" :error="form.errors.subject_id" required>
                            <select
                                id="chapter-subject"
                                v-model="form.subject_id"
                                class="field-control"
                                :disabled="!formCategory"
                                :aria-invalid="!!form.errors.subject_id"
                                required
                            >
                                <option value="" disabled>{{ formCategory ? 'Select a subject' : 'Choose a category first' }}</option>
                                <option v-for="subject in formTree.subjects.value" :key="subject.id" :value="subject.id">{{ subject.name }}</option>
                            </select>
                        </FormField>
                    </div>

                    <FormField label="Chapter name" for="chapter-name" :error="form.errors.name" required>
                        <input
                            id="chapter-name"
                            v-model="form.name"
                            type="text"
                            class="field-control"
                            maxlength="160"
                            placeholder="e.g. Kinematics"
                            :aria-invalid="!!form.errors.name"
                            required
                        />
                    </FormField>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Display order" for="chapter-order" :error="form.errors.sort_order" hint="Lower numbers are listed first.">
                            <input id="chapter-order" v-model="form.sort_order" type="number" min="0" step="1" class="field-control tabular" />
                        </FormField>
                        <FormField label="Status" for="chapter-active" :error="form.errors.is_active">
                            <select id="chapter-active" v-model="form.is_active" class="field-control">
                                <option :value="true">Active</option>
                                <option :value="false">Inactive</option>
                            </select>
                        </FormField>
                    </div>

                    <DialogFooter class="mt-2 gap-2 sm:gap-2">
                        <Button type="button" variant="outline" @click="dialogOpen = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                            {{ editing ? 'Save changes' : 'Create chapter' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            :open="!!deleting"
            title="Delete this chapter?"
            confirm-label="Delete chapter"
            destructive
            :processing="deleteProcessing"
            @update:open="deleting = null"
            @confirm="confirmDelete"
        >
            “{{ deleting?.name }}” will be removed permanently. A chapter that still has questions cannot be deleted; mark it inactive instead.
        </ConfirmDialog>
    </AppLayout>
</template>
