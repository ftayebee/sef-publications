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
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { GraduationCap, LoaderCircle, Pencil, Plus, Search, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

interface Category {
    id: number;
    name: string;
    description: string | null;
    sort_order: number;
    is_active: boolean;
    subjects_count: number;
    questions_count: number;
}

const props = defineProps<{
    categories: Paginated<Category>;
    filters: { q?: string; status?: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Categories', href: '/categories' },
];

const { filters, loading, clear, active } = useFilters(() => route('categories.index'), props.filters, { q: '', status: '' });

/* ---- Create / edit ---------------------------------------------------- */

const dialogOpen = ref(false);
const editing = ref<Category | null>(null);
const form = useForm({ name: '', description: '', sort_order: 0 as number | string, is_active: true as boolean });

function openCreate() {
    editing.value = null;
    form.defaults({ name: '', description: '', sort_order: props.categories.total + 1, is_active: true });
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function openEdit(category: Category) {
    editing.value = category;
    form.defaults({ name: category.name, description: category.description ?? '', sort_order: category.sort_order, is_active: category.is_active });
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function save() {
    const options = { preserveScroll: true, onSuccess: () => (dialogOpen.value = false) };

    if (editing.value) {
        form.put(route('categories.update', editing.value.id), options);
    } else {
        form.post(route('categories.store'), options);
    }
}

/* ---- Delete ----------------------------------------------------------- */

const deleting = ref<Category | null>(null);
const deleteProcessing = ref(false);

function confirmDelete() {
    if (!deleting.value) {
        return;
    }

    router.delete(route('categories.destroy', deleting.value.id), {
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
    <Head title="Education categories" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Education categories" description="The top level of the academic structure, such as SSC, HSC or Admission. Subjects are organised under a category.">
            <Button @click="openCreate">
                <Plus aria-hidden="true" />
                New category
            </Button>
        </PageHeader>

        <div class="panel">
            <div class="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center">
                <div class="relative flex-1 sm:max-w-xs">
                    <label for="category-search" class="sr-only">Search categories</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <input id="category-search" v-model="filters.q" type="search" placeholder="Search categories…" class="field-control pl-9" />
                </div>
                <div class="sm:w-44">
                    <label for="category-status" class="sr-only">Status</label>
                    <select id="category-status" v-model="filters.status" class="field-control">
                        <option value="">Any status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                <Button v-if="active.length" variant="ghost" size="sm" @click="clear()">Clear filters</Button>
            </div>

            <div v-if="categories.data.length" class="overflow-x-auto transition-opacity" :class="{ 'opacity-50': loading }" :aria-busy="loading">
                <table class="data-table min-w-[44rem]">
                    <thead>
                        <tr>
                            <th scope="col" class="w-16 text-right">Order</th>
                            <th scope="col">Category</th>
                            <th scope="col" class="text-right">Subjects</th>
                            <th scope="col" class="text-right">Questions</th>
                            <th scope="col">Status</th>
                            <th scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="category in categories.data" :key="category.id">
                            <td class="tabular text-right text-muted-foreground">{{ category.sort_order }}</td>
                            <td>
                                <p class="font-medium">{{ category.name }}</p>
                                <p v-if="category.description" class="line-clamp-1 max-w-md text-muted-foreground">{{ category.description }}</p>
                            </td>
                            <td class="tabular text-right">
                                <Link :href="route('subjects.index', { category_id: category.id })" class="font-medium text-primary underline-offset-4 hover:underline">
                                    {{ category.subjects_count }}
                                </Link>
                            </td>
                            <td class="tabular text-right">{{ category.questions_count }}</td>
                            <td>
                                <Badge :tone="category.is_active ? 'success' : 'neutral'" dot>{{ category.is_active ? 'Active' : 'Inactive' }}</Badge>
                            </td>
                            <td>
                                <div class="flex justify-end gap-1">
                                    <Button variant="ghost" size="icon" :aria-label="`Edit ${category.name}`" @click="openEdit(category)">
                                        <Pencil aria-hidden="true" />
                                    </Button>
                                    <Button variant="ghost" size="icon" :aria-label="`Delete ${category.name}`" @click="deleting = category">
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
                :icon="GraduationCap"
                :title="active.length ? 'No categories match these filters' : 'No education categories yet'"
                :description="active.length ? 'Try a different search or clear the filters.' : 'Create the first category to start organising subjects and chapters.'"
            >
                <Button v-if="active.length" variant="outline" @click="clear()">Clear filters</Button>
                <Button v-else @click="openCreate">
                    <Plus aria-hidden="true" />
                    New category
                </Button>
            </EmptyState>

            <div v-if="categories.data.length" class="border-t">
                <Pagination :page="categories" label="categories" />
            </div>
        </div>

        <Dialog v-model:open="dialogOpen">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit category' : 'New education category' }}</DialogTitle>
                    <DialogDescription>Inactive categories stay on existing questions but cannot be chosen for new ones.</DialogDescription>
                </DialogHeader>

                <form class="grid gap-4" @submit.prevent="save">
                    <FormField label="Name" for="category-name" :error="form.errors.name" required>
                        <input
                            id="category-name"
                            v-model="form.name"
                            type="text"
                            class="field-control"
                            maxlength="120"
                            placeholder="e.g. Class 9–10 / SSC"
                            :aria-invalid="!!form.errors.name"
                            required
                        />
                    </FormField>

                    <FormField label="Description" for="category-description" :error="form.errors.description" optional>
                        <textarea id="category-description" v-model="form.description" rows="2" class="field-control" maxlength="500" />
                    </FormField>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Display order" for="category-order" :error="form.errors.sort_order" hint="Lower numbers are listed first.">
                            <input id="category-order" v-model="form.sort_order" type="number" min="0" step="1" class="field-control tabular" />
                        </FormField>

                        <FormField label="Status" for="category-active" :error="form.errors.is_active">
                            <select id="category-active" v-model="form.is_active" class="field-control">
                                <option :value="true">Active</option>
                                <option :value="false">Inactive</option>
                            </select>
                        </FormField>
                    </div>

                    <DialogFooter class="mt-2 gap-2 sm:gap-2">
                        <Button type="button" variant="outline" @click="dialogOpen = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                            {{ editing ? 'Save changes' : 'Create category' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            :open="!!deleting"
            title="Delete this category?"
            confirm-label="Delete category"
            destructive
            :processing="deleteProcessing"
            @update:open="deleting = null"
            @confirm="confirmDelete"
        >
            “{{ deleting?.name }}” will be removed permanently. A category that still has subjects or questions cannot be deleted; mark it inactive instead.
        </ConfirmDialog>
    </AppLayout>
</template>
