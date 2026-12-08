<script setup lang="ts">
import {
    Sidebar,
    SidebarContent,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarRail,
} from '@/components/ui/sidebar';
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import {
    BookOpenCheck,
    ClipboardCheck,
    CreditCard,
    FilePlus2,
    FolderTree,
    GraduationCap,
    Inbox,
    Layers,
    LayoutDashboard,
    Library,
    ListTree,
    Settings,
    Users,
    type LucideIcon,
} from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

interface NavEntry {
    title: string;
    href: string;
    icon: LucideIcon;
    /** Path prefixes that mark this entry as current. */
    match: string[];
    /** Paths that belong to a more specific entry. */
    except?: string[];
    badge?: number;
    soon?: boolean;
}

interface NavGroup {
    label?: string;
    items: NavEntry[];
}

const page = usePage<SharedData>();
const role = computed(() => page.props.auth.user.role);
const pendingCount = computed(() => (role.value === 'admin' ? (page.props.notifications?.count ?? 0) : 0));

// Navigation mirrors the server-side permissions; the routes enforce them.
const groups = computed<NavGroup[]>(() => {
    const dashboard: NavEntry = { title: 'Dashboard', href: route('dashboard'), icon: LayoutDashboard, match: ['/dashboard'] };
    const settings: NavEntry = { title: 'Settings', href: route('profile.edit'), icon: Settings, match: ['/settings'] };

    if (role.value === 'student') {
        return [{ items: [dashboard, settings] }];
    }

    const content: NavEntry[] = [
        { title: 'Question Bank', href: route('questions.index'), icon: Library, match: ['/questions'], except: ['/questions/create'] },
        { title: 'Create Question', href: route('questions.create'), icon: FilePlus2, match: ['/questions/create'] },
        { title: 'Question Sets', href: route('question-sets.index'), icon: Layers, match: ['/question-sets'] },
    ];

    if (role.value !== 'admin') {
        return [{ items: [dashboard] }, { label: 'Content', items: content }, { label: 'Account', items: [settings] }];
    }

    return [
        { items: [dashboard] },
        {
            label: 'Content',
            items: [
                ...content,
                { title: 'Teacher Submissions', href: route('submissions.index'), icon: Inbox, match: ['/submissions'], badge: pendingCount.value },
            ],
        },
        {
            label: 'Academic structure',
            items: [
                { title: 'Categories', href: route('categories.index'), icon: GraduationCap, match: ['/categories'] },
                { title: 'Subjects', href: route('subjects.index'), icon: FolderTree, match: ['/subjects'] },
                { title: 'Chapters', href: route('chapters.index'), icon: ListTree, match: ['/chapters'] },
            ],
        },
        {
            label: 'Administration',
            items: [
                { title: 'Users', href: route('users.index'), icon: Users, match: ['/users'] },
                { title: 'Exams', href: route('exams.index'), icon: ClipboardCheck, match: ['/exams'], soon: true },
                { title: 'Subscriptions', href: route('subscriptions.index'), icon: CreditCard, match: ['/subscriptions'], soon: true },
                settings,
            ],
        },
    ];
});

const path = computed(() => page.url.split('?')[0]);

function isActive(entry: NavEntry): boolean {
    const under = (prefix: string) => path.value === prefix || path.value.startsWith(prefix + '/');

    return entry.match.some(under) && !(entry.except ?? []).some(under);
}
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar" class="border-sidebar-border">
        <SidebarHeader class="h-16 justify-center border-b border-sidebar-border px-3">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child class="hover:bg-transparent active:bg-transparent">
                        <Link :href="route('dashboard')">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="gap-0 py-3">
            <nav aria-label="Main">
                <SidebarGroup v-for="(group, index) in groups" :key="index" class="px-3 py-1.5">
                    <SidebarGroupLabel v-if="group.label" class="text-xs font-medium text-sidebar-foreground/60">
                        {{ group.label }}
                    </SidebarGroupLabel>
                    <SidebarMenu>
                        <SidebarMenuItem v-for="item in group.items" :key="item.title">
                            <SidebarMenuButton
                                as-child
                                :is-active="isActive(item)"
                                :tooltip="item.title"
                                class="h-9 gap-3 text-[0.875rem] data-[active=true]:font-medium [&>svg]:data-[active=true]:text-brand"
                            >
                                <Link :href="item.href" :aria-current="isActive(item) ? 'page' : undefined">
                                    <component :is="item.icon" aria-hidden="true" />
                                    <span>{{ item.title }}</span>
                                </Link>
                            </SidebarMenuButton>
                            <SidebarMenuBadge v-if="item.badge" class="top-2 rounded-full bg-brand px-1.5 text-[0.6875rem] font-semibold !text-navy">
                                {{ item.badge > 99 ? '99+' : item.badge }}
                                <span class="sr-only"> waiting for review</span>
                            </SidebarMenuBadge>
                            <SidebarMenuBadge v-else-if="item.soon" class="top-2 text-[0.6875rem] font-medium text-sidebar-foreground/55">Soon</SidebarMenuBadge>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroup>
            </nav>
        </SidebarContent>

        <div class="flex items-center gap-2 border-t border-sidebar-border px-4 py-3 text-xs text-sidebar-foreground/60 group-data-[collapsible=icon]:hidden">
            <BookOpenCheck class="size-3.5 shrink-0" aria-hidden="true" />
            <span class="truncate">sefexamcare.com</span>
        </div>

        <SidebarRail />
    </Sidebar>
    <slot />
</template>
