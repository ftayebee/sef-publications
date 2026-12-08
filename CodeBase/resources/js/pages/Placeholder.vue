<script setup lang="ts">
import EmptyState from '@/components/app/EmptyState.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { ClipboardCheck, CreditCard } from 'lucide-vue-next';
import { computed } from 'vue';

/** Honest placeholder for modules that are scheduled for a later phase. */
const props = defineProps<{ module: 'exams' | 'subscriptions' }>();

const copy = {
    exams: {
        title: 'Exams',
        icon: ClipboardCheck,
        heading: 'Exams are planned for a later phase',
        body: 'Timed mock exams, automatic MCQ grading, written-answer evaluation and results will be built on top of the question bank and question sets you are preparing now.',
    },
    subscriptions: {
        title: 'Subscriptions',
        icon: CreditCard,
        heading: 'Subscriptions are planned for a later phase',
        body: 'Plans, payments and student access control are not part of this release. Nothing here is charged or restricted yet.',
    },
};

const content = computed(() => copy[props.module]);
const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Dashboard', href: '/dashboard' },
    { title: content.value.title, href: '#' },
]);
</script>

<template>
    <Head :title="content.title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader :title="content.title" />
        <div class="panel">
            <EmptyState :icon="content.icon" :title="content.heading" :description="content.body">
                <Button as-child variant="outline">
                    <Link :href="route('question-sets.index')">Go to question sets</Link>
                </Button>
            </EmptyState>
        </div>
    </AppLayout>
</template>
