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
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Paginated, Ref } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { FolderTree, LoaderCircle, Pencil, Plus, Search, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

interface Subject {
    id: number;
    education_category_id: number;
    name: string;
    code: string | null;
    description: string | null;
    sort_order: number;
    is_active: boolean;
    category: Ref;
    chapters_count: number;
    questions_count: number;
}

const props = defineProps<{
    subjects: Paginated<Subject>;
    categories: (Ref & { is_active: boolean })[];
    filters: { q?: string; category_id?: number | string; status?: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Subjects', href: '/subjects' },
];

const { filters, loading, clear, active } = useFilters(() => route('subjects.index'), props.filters, {
    q: '',
    category_id: '' as number | string,
    status: '',
});

/* ---- Create / edit ---------------------------------------------------- */

const dialogOpen = ref(false);
const editing = ref<Subject | null>(null);
const form = useForm({
    education_category_id: '' as number | string,
    name: '',
    code: '',
    description: '',
    sort_order: 0 as number | string,
    is_active: true as boolean,
});

function openCreate() {
    editing.value = null;
    form.defaults({ education_category_id: filters.category_id || '', name: '', code: '', description: '', sort_order: 0, is_active: true });
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function openEdit(subject: Subject) {
    editing.value = subject;
    form.defaults({
        education_category_id: subject.education_category_id,
        name: subject.name,
        code: subject.code ?? '',
        description: subject.description ?? '',
        sort_order: subject.sort_order,
        is_active: subject.is_active,
    });
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function save() {
    const options = { preserveScroll: true, onSuccess: () => (dialogOpen.value = false) };

    if (editing.value) {
        form.put(route('subjects.update', editing.value.id), options);
    } else {
        form.post(route('subjects.store'), options);
    }
}

/* ---- Delete ----------------------------------------------------------- */

const deleting = ref<Subject | null>(null);
const deleteProcessing = ref(false);

function confirmDelete() {
    if (!deleting.value) {
        return;
    }

    router.delete(route('subjects.destroy', deleting.value.id), {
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
    <Head title="Subjects" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Subjects" description="Each subject belongs to one education category, so Physics for SSC and Physics for HSC keep their own chapters.">
            <Button :disabled="categories.length === 0" @click="openCreate">
                <Plus aria-hidden="true" />
                New subject
            </Button>
        </PageHeader>

        <div class="panel">
            <div class="flex flex-col gap-3 border-b p-4 lg:flex-row lg:items-center">
                <div class="relative flex-1 lg:max-w-xs">
                    <label for="subject-search" class="sr-only">Search subjects</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <input id="subject-search" v-model="filters.q" type="search" placeholder="Search by name or code…" class="field-control pl-9" />
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:flex">
                    <div class="lg:w-56">
                        <label for="subject-category-filter" class="sr-only">Education category</label>
                        <select id="subject-category-filter" v-model="filters.category_id" class="field-control">
                            <option value="">All categories</option>
                            <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
                        </select>
                    </div>
                    <div class="lg:w-40">
                        <label for="subject-status" class="sr-only">Status</label>
                        <select id="subject-status" v-model="filters.status" class="field-control">
                            <option value="">Any status</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <Button v-if="active.length" variant="ghost" size="sm" @click="clear()">Clear filters</Button>
            </div>

            <div v-if="subjects.data.length" class="overflow-x-auto transition-opacity" :class="{ 'opacity-50': loading }" :aria-busy="loading">
                <table class="data-table min-w-[48rem]">
                    <thead>
                        <tr>
                            <th scope="col">Subject</th>
                            <th scope="col">Category</th>
                            <th scope="col" class="text-right">Chapters</th>
                            <th scope="col" class="text-right">Questions</th>
                            <th scope="col">Status</th>
                            <th scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="subject in subjects.data" :key="subject.id">
                            <td>
                                <p class="font-medium">
                                    {{ subject.name }}
                                    <span v-if="subject.code" class="ml-1 font-normal text-muted-foreground">{{ subject.code }}</span>
                                </p>
                                <p v-if="subject.description" class="line-clamp-1 max-w-md text-muted-foreground">{{ subject.description }}</p>
                            </td>
                            <td class="whitespace-nowrap">{{ subject.category.name }}</td>
                            <td class="tabular text-right">
                                <Link
                                    :href="route('chapters.index', { category_id: subject.education_category_id, subject_id: subject.id })"
                                    class="font-medium text-primary underline-offset-4 hover:underline"
                                >
                                    {{ subject.chapters_count }}
                                </Link>
                            </td>
                            <td class="tabular text-right">{{ subject.questions_count }}</td>
                            <td>
                                <Badge :tone="subject.is_active ? 'success' : 'neutral'" dot>{{ subject.is_active ? 'Active' : 'Inactive' }}</Badge>
                            </td>
                            <td>
                                <div class="flex justify-end gap-1">
                                    <Button variant="ghost" size="icon" :aria-label="`Edit ${subject.name}`" @click="openEdit(subject)">
                                        <Pencil aria-hidden="true" />
                                    </Button>
                                    <Button variant="ghost" size="icon" :aria-label="`Delete ${subject.name}`" @click="deleting = subject">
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
                :icon="FolderTree"
                :title="active.length ? 'No subjects match these filters' : 'No subjects yet'"
                :description="
                    active.length
                        ? 'Try a different search or clear the filters.'
                        : categories.length
                          ? 'Add the subjects taught in each education category.'
                          : 'Create an education category first, then add its subjects.'
                "
            >
                <Button v-if="active.length" variant="outline" @click="clear()">Clear filters</Button>
                <Button v-else-if="categories.length" @click="openCreate">
                    <Plus aria-hidden="true" />
                    New subject
                </Button>
                <Button v-else as-child>
                    <Link :href="route('categories.index')">Go to categories</Link>
                </Button>
            </EmptyState>

            <div v-if="subjects.data.length" class="border-t">
                <Pagination :page="subjects" label="subjects" />
            </div>
        </div>

        <Dialog v-model:open="dialogOpen">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit subject' : 'New subject' }}</DialogTitle>
                    <DialogDescription>A subject that already has questions cannot be moved to another category.</DialogDescription>
                </DialogHeader>

                <form class="grid gap-4" @submit.prevent="save">
                    <FormField label="Education category" for="subject-category" :error="form.errors.education_category_id" required>
                        <select
                            id="subject-category"
                            v-model="form.education_category_id"
                            class="field-control"
                            :aria-invalid="!!form.errors.education_category_id"
                            required
                        >
                            <option value="" disabled>Select a category</option>
                            <option v-for="category in categories" :key="category.id" :value="category.id">
                                {{ category.name }}{{ category.is_active ? '' : ' (inactive)' }}
                            </option>
                        </select>
                    </FormField>

                    <div class="grid gap-4 sm:grid-cols-[1fr_8rem]">
                        <FormField label="Name" for="subject-name" :error="form.errors.name" required>
                            <input
                                id="subject-name"
                                v-model="form.name"
                                type="text"
                                class="field-control"
                                maxlength="120"
                                placeholder="e.g. Physics"
                                :aria-invalid="!!form.errors.name"
                                required
                            />
                        </FormField>
                        <FormField label="Code" for="subject-code" :error="form.errors.code" optional>
                            <input id="subject-code" v-model="form.code" type="text" class="field-control" maxlength="30" placeholder="PHY" />
                        </FormField>
                    </div>

                    <FormField label="Description" for="subject-description" :error="form.errors.description" optional>
                        <textarea id="subject-description" v-model="form.description" rows="2" class="field-control" maxlength="500" />
                    </FormField>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Display order" for="subject-order" :error="form.errors.sort_order" hint="Lower numbers are listed first.">
                            <input id="subject-order" v-model="form.sort_order" type="number" min="0" step="1" class="field-control tabular" />
                        </FormField>
                        <FormField label="Status" for="subject-active" :error="form.errors.is_active">
                            <select id="subject-active" v-model="form.is_active" class="field-control">
                                <option :value="true">Active</option>
                                <option :value="false">Inactive</option>
                            </select>
                        </FormField>
                    </div>

                    <DialogFooter class="mt-2 gap-2 sm:gap-2">
                        <Button type="button" variant="outline" @click="dialogOpen = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                            {{ editing ? 'Save changes' : 'Create subject' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            :open="!!deleting"
            title="Delete this subject?"
            confirm-label="Delete subject"
            destructive
            :processing="deleteProcessing"
            @update:open="deleting = null"
            @confirm="confirmDelete"
        >
            “{{ deleting?.name }}” will be removed permanently. A subject that still has chapters or questions cannot be deleted; mark it inactive instead.
        </ConfirmDialog>
    </AppLayout>
</template>
