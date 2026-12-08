<script setup lang="ts">
import type { Paginated } from '@/types';
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{ page: Paginated<unknown>; label?: string }>();

// Laravel puts "Previous" and "Next" at the two ends of the links array.
const numbered = computed(() => props.page.links.slice(1, -1));
</script>

<template>
    <nav v-if="page.total > 0" class="flex flex-col items-center justify-between gap-3 px-4 py-3 text-sm sm:flex-row" aria-label="Pagination">
        <p class="tabular text-muted-foreground">
            Showing <span class="font-medium text-foreground">{{ page.from }}–{{ page.to }}</span> of
            <span class="font-medium text-foreground">{{ page.total }}</span> {{ label ?? 'results' }}
        </p>

        <div v-if="page.last_page > 1" class="flex items-center gap-1">
            <Link v-if="page.prev_page_url" :href="page.prev_page_url" preserve-scroll class="pager">
                <ChevronLeft class="size-4" aria-hidden="true" />
                <span class="sr-only">Previous page</span>
            </Link>
            <span v-else class="pager opacity-40" aria-disabled="true">
                <ChevronLeft class="size-4" aria-hidden="true" />
            </span>

            <template v-for="(link, index) in numbered" :key="index">
                <span v-if="!link.url" class="px-1.5 text-muted-foreground">…</span>
                <Link
                    v-else
                    :href="link.url"
                    preserve-scroll
                    class="pager tabular"
                    :class="link.active ? 'pager--active' : 'hidden sm:inline-flex'"
                    :aria-current="link.active ? 'page' : undefined"
                >
                    {{ link.label }}
                </Link>
            </template>

            <Link v-if="page.next_page_url" :href="page.next_page_url" preserve-scroll class="pager">
                <ChevronRight class="size-4" aria-hidden="true" />
                <span class="sr-only">Next page</span>
            </Link>
            <span v-else class="pager opacity-40" aria-disabled="true">
                <ChevronRight class="size-4" aria-hidden="true" />
            </span>
        </div>
    </nav>
</template>

<style scoped>
.pager {
    @apply inline-flex h-8 min-w-8 items-center justify-center rounded-md border border-transparent px-2 font-medium transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring;
}

.pager--active {
    @apply border-border bg-card shadow-sm;
}
</style>
