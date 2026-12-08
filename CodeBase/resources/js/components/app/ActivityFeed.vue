<script setup lang="ts">
import { activityLabels, formatDateTime, formatRelative, questionHistoryLabels } from '@/lib/format';
import type { ActivityEntry } from '@/types';
import { Link } from '@inertiajs/vue3';

/** Audit trail entries: who did what to which question, and when. */
withDefaults(defineProps<{ entries: ActivityEntry[]; showQuestion?: boolean }>(), { showQuestion: true });

const dots: Record<string, string> = {
    approved: 'bg-emerald-600',
    rejected: 'bg-red-600',
    submitted: 'bg-amber-500',
    resubmitted: 'bg-amber-500',
    revised: 'bg-amber-500',
};
</script>

<template>
    <ol class="space-y-4">
        <li v-for="entry in entries" :key="entry.id" class="flex gap-3 text-sm">
            <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="dots[entry.action] ?? 'bg-slate-400'" aria-hidden="true" />
            <div class="min-w-0 flex-1">
                <p class="leading-5">
                    <span class="font-medium">{{ entry.user?.name ?? 'Someone' }}</span>
                    {{ (showQuestion ? activityLabels : questionHistoryLabels)[entry.action] ?? entry.action }}
                    <template v-if="showQuestion && entry.question">
                        <Link :href="route('questions.show', entry.question.id)" class="font-medium text-primary underline-offset-4 hover:underline">
                            {{ entry.question.code }}
                        </Link>
                    </template>
                </p>
                <p v-if="entry.feedback" class="mt-1 rounded-md bg-muted px-2.5 py-1.5 leading-5 text-muted-foreground">{{ entry.feedback }}</p>
                <time class="mt-0.5 block text-xs text-muted-foreground" :datetime="entry.created_at ?? undefined" :title="formatDateTime(entry.created_at)">
                    {{ formatRelative(entry.created_at) }}
                </time>
            </div>
        </li>
    </ol>
</template>
