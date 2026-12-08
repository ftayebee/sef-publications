<script setup lang="ts">
import UserMenuContent from '@/components/UserMenuContent.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Breadcrumb, BreadcrumbItem, BreadcrumbLink, BreadcrumbList, BreadcrumbPage, BreadcrumbSeparator } from '@/components/ui/breadcrumb';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useInitials } from '@/composables/useInitials';
import { formatRelative } from '@/lib/format';
import type { BreadcrumbItemType, SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell, ChevronDown, Search } from 'lucide-vue-next';
import { computed, ref } from 'vue';

withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItemType[] }>(), { breadcrumbs: () => [] });

const page = usePage<SharedData>();
const user = computed(() => page.props.auth.user);
const notifications = computed(() => page.props.notifications);
const isStaff = computed(() => user.value.role !== 'student');
const { getInitials } = useInitials();

const search = ref('');

function submitSearch() {
    const term = search.value.trim();

    if (term === '') {
        return;
    }

    router.get(route('questions.index'), { q: term });
    search.value = '';
}

const toneDot: Record<string, string> = {
    pending: 'bg-amber-500',
    approved: 'bg-emerald-600',
    rejected: 'bg-red-600',
};
</script>

<template>
    <header class="no-print sticky top-0 z-20 flex h-16 shrink-0 items-center gap-3 border-b bg-card/95 px-4 backdrop-blur supports-[backdrop-filter]:bg-card/85 md:px-6">
        <SidebarTrigger class="-ml-1.5 size-9 text-muted-foreground" />

        <Breadcrumb v-if="breadcrumbs.length > 0" class="min-w-0 flex-1">
            <BreadcrumbList class="flex-nowrap text-sm">
                <template v-for="(item, index) in breadcrumbs" :key="index">
                    <BreadcrumbItem :class="index === breadcrumbs.length - 1 ? 'min-w-0' : 'hidden sm:inline-flex'">
                        <BreadcrumbPage v-if="index === breadcrumbs.length - 1" class="truncate font-medium">{{ item.title }}</BreadcrumbPage>
                        <BreadcrumbLink v-else as-child>
                            <Link :href="item.href">{{ item.title }}</Link>
                        </BreadcrumbLink>
                    </BreadcrumbItem>
                    <BreadcrumbSeparator v-if="index !== breadcrumbs.length - 1" class="hidden sm:block" />
                </template>
            </BreadcrumbList>
        </Breadcrumb>
        <div v-else class="flex-1" />

        <form v-if="isStaff" class="relative hidden w-64 lg:block xl:w-80" role="search" @submit.prevent="submitSearch">
            <label for="global-search" class="sr-only">Search the question bank</label>
            <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
            <input
                id="global-search"
                v-model="search"
                type="search"
                placeholder="Search questions or ID…"
                class="field-control h-9 bg-background py-1.5 pl-9 text-sm shadow-none"
                autocomplete="off"
            />
        </form>

        <DropdownMenu v-if="notifications">
            <DropdownMenuTrigger
                class="relative flex size-9 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
                <Bell class="size-[1.125rem]" aria-hidden="true" />
                <span class="sr-only">Notifications{{ notifications.count ? `, ${notifications.count} need attention` : '' }}</span>
                <span
                    v-if="notifications.count > 0"
                    class="tabular absolute -right-0.5 -top-0.5 flex h-[1.125rem] min-w-[1.125rem] items-center justify-center rounded-full bg-destructive px-1 text-[0.625rem] font-semibold text-white ring-2 ring-card"
                    aria-hidden="true"
                >
                    {{ notifications.count > 99 ? '99+' : notifications.count }}
                </span>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" :side-offset="8" class="w-80 p-0">
                <div class="flex items-baseline justify-between border-b px-4 py-3">
                    <p class="text-sm font-semibold">Notifications</p>
                    <p v-if="notifications.count > 0" class="text-xs text-muted-foreground">
                        {{ notifications.count }} {{ user.role === 'admin' ? 'awaiting review' : 'need changes' }}
                    </p>
                </div>
                <ul v-if="notifications.items.length" class="max-h-80 overflow-y-auto py-1">
                    <li v-for="item in notifications.items" :key="item.id">
                        <Link :href="item.href" class="flex gap-3 px-4 py-2.5 text-sm transition-colors hover:bg-accent focus-visible:bg-accent focus-visible:outline-none">
                            <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="toneDot[item.tone]" aria-hidden="true" />
                            <span class="min-w-0">
                                <span class="block font-medium">{{ item.title }}</span>
                                <span class="block text-muted-foreground">{{ item.detail }}</span>
                                <span class="mt-0.5 block text-xs text-muted-foreground">{{ formatRelative(item.at) }}</span>
                            </span>
                        </Link>
                    </li>
                </ul>
                <p v-else class="px-4 py-8 text-center text-sm text-muted-foreground">
                    {{ user.role === 'admin' ? 'No submissions are waiting for review.' : 'No recent review decisions.' }}
                </p>
                <div v-if="user.role === 'admin'" class="border-t p-2">
                    <Link :href="route('submissions.index')" class="block rounded-md px-2 py-1.5 text-center text-sm font-medium text-primary hover:bg-accent">
                        Open the review queue
                    </Link>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>

        <DropdownMenu>
            <DropdownMenuTrigger
                class="flex items-center gap-2 rounded-md py-1 pl-1 pr-1.5 transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
                <Avatar class="size-8 rounded-full">
                    <AvatarFallback class="rounded-full bg-navy text-xs font-semibold text-white">{{ getInitials(user.name) }}</AvatarFallback>
                </Avatar>
                <span class="hidden text-left leading-tight md:block">
                    <span class="block max-w-36 truncate text-sm font-medium">{{ user.name }}</span>
                    <span class="block text-xs capitalize text-muted-foreground">{{ user.role }}</span>
                </span>
                <ChevronDown class="hidden size-4 text-muted-foreground md:block" aria-hidden="true" />
                <span class="sr-only">Open account menu</span>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" :side-offset="8" class="w-60">
                <UserMenuContent :user="user" />
            </DropdownMenuContent>
        </DropdownMenu>
    </header>
</template>
