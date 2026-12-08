<script setup lang="ts">
import Badge from '@/components/app/Badge.vue';
import EmptyState from '@/components/app/EmptyState.vue';
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate } from '@/lib/format';
import type { BreadcrumbItem, Paginated, SharedData, UserRole } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { LoaderCircle, Pencil, Plus, Search, Users } from 'lucide-vue-next';
import { ref } from 'vue';

interface Account {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    is_active: boolean;
    questions_count: number;
    created_at: string | null;
}

const props = defineProps<{
    users: Paginated<Account>;
    filters: { q?: string; role?: string; status?: string };
}>();

const page = usePage<SharedData>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Users', href: '/users' },
];

const { filters, loading, clear, active } = useFilters(() => route('users.index'), props.filters, { q: '', role: '', status: '' });

const roleTone = { admin: 'brand', teacher: 'info', student: 'neutral' } as const;

const dialogOpen = ref(false);
const editing = ref<Account | null>(null);
const form = useForm({
    name: '',
    email: '',
    role: 'teacher' as UserRole,
    is_active: true as boolean,
    password: '',
    password_confirmation: '',
});

function openCreate() {
    editing.value = null;
    form.defaults({ name: '', email: '', role: 'teacher', is_active: true, password: '', password_confirmation: '' });
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function openEdit(account: Account) {
    editing.value = account;
    form.defaults({ name: account.name, email: account.email, role: account.role, is_active: account.is_active, password: '', password_confirmation: '' });
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function save() {
    const options = {
        preserveScroll: true,
        onSuccess: () => (dialogOpen.value = false),
        onFinish: () => form.reset('password', 'password_confirmation'),
    };

    if (editing.value) {
        form.put(route('users.update', editing.value.id), options);
    } else {
        form.post(route('users.store'), options);
    }
}
</script>

<template>
    <Head title="Users" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Users" description="Create teacher and administrator accounts and control who can sign in.">
            <Button @click="openCreate">
                <Plus aria-hidden="true" />
                New user
            </Button>
        </PageHeader>

        <div class="panel">
            <div class="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center">
                <div class="relative flex-1 sm:max-w-xs">
                    <label for="user-search" class="sr-only">Search users</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <input id="user-search" v-model="filters.q" type="search" placeholder="Search by name or email…" class="field-control pl-9" />
                </div>
                <div class="grid grid-cols-2 gap-3 sm:flex">
                    <div class="sm:w-40">
                        <label for="user-role-filter" class="sr-only">Role</label>
                        <select id="user-role-filter" v-model="filters.role" class="field-control">
                            <option value="">All roles</option>
                            <option value="admin">Admin</option>
                            <option value="teacher">Teacher</option>
                            <option value="student">Student</option>
                        </select>
                    </div>
                    <div class="sm:w-40">
                        <label for="user-status-filter" class="sr-only">Status</label>
                        <select id="user-status-filter" v-model="filters.status" class="field-control">
                            <option value="">Any status</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <Button v-if="active.length" variant="ghost" size="sm" @click="clear()">Clear filters</Button>
            </div>

            <div v-if="users.data.length" class="overflow-x-auto transition-opacity" :class="{ 'opacity-50': loading }" :aria-busy="loading">
                <table class="data-table min-w-[46rem]">
                    <thead>
                        <tr>
                            <th scope="col">User</th>
                            <th scope="col">Role</th>
                            <th scope="col" class="text-right">Questions</th>
                            <th scope="col">Status</th>
                            <th scope="col">Joined</th>
                            <th scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="account in users.data" :key="account.id">
                            <td>
                                <p class="font-medium">
                                    {{ account.name }}
                                    <span v-if="account.id === page.props.auth.user.id" class="ml-1 font-normal text-muted-foreground">(you)</span>
                                </p>
                                <p class="text-muted-foreground">{{ account.email }}</p>
                            </td>
                            <td>
                                <Badge :tone="roleTone[account.role]" class="capitalize">{{ account.role }}</Badge>
                            </td>
                            <td class="tabular text-right">{{ account.questions_count }}</td>
                            <td>
                                <Badge :tone="account.is_active ? 'success' : 'neutral'" dot>{{ account.is_active ? 'Active' : 'Deactivated' }}</Badge>
                            </td>
                            <td class="whitespace-nowrap text-muted-foreground">{{ formatDate(account.created_at) }}</td>
                            <td>
                                <div class="flex justify-end">
                                    <Button variant="ghost" size="icon" :aria-label="`Edit ${account.name}`" @click="openEdit(account)">
                                        <Pencil aria-hidden="true" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState v-else :icon="Users" title="No users match these filters" description="Try a different search or clear the filters.">
                <Button variant="outline" @click="clear()">Clear filters</Button>
            </EmptyState>

            <div v-if="users.data.length" class="border-t">
                <Pagination :page="users" label="users" />
            </div>
        </div>

        <Dialog v-model:open="dialogOpen">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit user' : 'New user' }}</DialogTitle>
                    <DialogDescription>
                        {{ editing ? 'Deactivated users are signed out and cannot sign in again.' : 'Share the password with the user securely; they can change it from their settings.' }}
                    </DialogDescription>
                </DialogHeader>

                <form class="grid gap-4" @submit.prevent="save">
                    <FormField label="Full name" for="user-name" :error="form.errors.name" required>
                        <input id="user-name" v-model="form.name" type="text" class="field-control" maxlength="255" autocomplete="off" :aria-invalid="!!form.errors.name" required />
                    </FormField>

                    <FormField label="Email address" for="user-email" :error="form.errors.email" required>
                        <input id="user-email" v-model="form.email" type="email" class="field-control" maxlength="255" autocomplete="off" :aria-invalid="!!form.errors.email" required />
                    </FormField>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField label="Role" for="user-role" :error="form.errors.role" required>
                            <select id="user-role" v-model="form.role" class="field-control" :aria-invalid="!!form.errors.role">
                                <option value="teacher">Teacher</option>
                                <option value="admin">Admin</option>
                                <option value="student">Student</option>
                            </select>
                        </FormField>
                        <FormField label="Status" for="user-active" :error="form.errors.is_active">
                            <select id="user-active" v-model="form.is_active" class="field-control">
                                <option :value="true">Active</option>
                                <option :value="false">Deactivated</option>
                            </select>
                        </FormField>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField
                            :label="editing ? 'New password' : 'Password'"
                            for="user-password"
                            :error="form.errors.password"
                            :required="!editing"
                            :optional="!!editing"
                            :hint="editing ? 'Leave blank to keep the current password.' : undefined"
                        >
                            <input
                                id="user-password"
                                v-model="form.password"
                                type="password"
                                class="field-control"
                                autocomplete="new-password"
                                :aria-invalid="!!form.errors.password"
                                :required="!editing"
                            />
                        </FormField>
                        <FormField label="Confirm password" for="user-password-confirmation" :required="!editing">
                            <input
                                id="user-password-confirmation"
                                v-model="form.password_confirmation"
                                type="password"
                                class="field-control"
                                autocomplete="new-password"
                                :required="!editing || form.password !== ''"
                            />
                        </FormField>
                    </div>

                    <DialogFooter class="mt-2 gap-2 sm:gap-2">
                        <Button type="button" variant="outline" @click="dialogOpen = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" aria-hidden="true" />
                            {{ editing ? 'Save changes' : 'Create user' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
