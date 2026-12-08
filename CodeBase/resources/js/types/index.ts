import type { LucideIcon } from 'lucide-vue-next';

export type UserRole = 'admin' | 'teacher' | 'student';
export type QuestionType = 'mcq' | 'cq';
export type Difficulty = 'easy' | 'medium' | 'hard';
export type ContentStatus = 'draft' | 'pending' | 'approved' | 'rejected';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    href: string;
    icon?: LucideIcon;
    isActive?: boolean;
}

export interface NotificationItem {
    id: string;
    title: string;
    detail: string;
    at: string | null;
    href: string;
    tone: 'pending' | 'approved' | 'rejected';
}

export interface SharedData {
    name: string;
    auth: Auth;
    flash: { success: string | null; error: string | null };
    notifications: { count: number; items: NotificationItem[] } | null;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    avatar?: string;
    email_verified_at: string | null;
}

export type BreadcrumbItemType = BreadcrumbItem;

/* ---- Pagination ------------------------------------------------------- */

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface Paginated<T> {
    data: T[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    per_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

/* ---- Academic hierarchy ---------------------------------------------- */

export interface Ref {
    id: number;
    name: string;
}

export interface HierarchyChapter extends Ref {
    is_active: boolean;
}

export interface HierarchySubject extends Ref {
    is_active: boolean;
    chapters: HierarchyChapter[];
}

export interface HierarchyCategory extends Ref {
    is_active: boolean;
    subjects: HierarchySubject[];
}

/* ---- Questions -------------------------------------------------------- */

export interface QuestionAbilities {
    update: boolean;
    submit: boolean;
    review: boolean;
    archive: boolean;
    restore: boolean;
    duplicate: boolean;
}

export interface QuestionSummary {
    id: number;
    code: string;
    type: QuestionType;
    status: ContentStatus;
    difficulty: Difficulty;
    marks: number;
    title: string | null;
    preview: string;
    category: Ref | null;
    subject: Ref | null;
    chapter: Ref | null;
    creator: Ref | null;
    archived: boolean;
    submitted_at: string | null;
    updated_at: string | null;
    can: QuestionAbilities | null;
}

export interface Attachment {
    id: number;
    kind: 'image' | 'reference';
    name: string;
    mime_type: string;
    size: number;
    is_image: boolean;
    url: string;
}

export interface QuestionDetail extends QuestionSummary {
    body: string | null;
    explanation: string | null;
    negative_marks: number | null;
    language: string;
    source: string | null;
    tags: string[];
    options: { id: number; body: string | null; is_correct: boolean }[];
    parts: { id: number; body: string | null; marks: number }[];
    attachments: Attachment[];
    review_feedback: string | null;
    reviewer: Ref | null;
    reviewed_at: string | null;
    created_at: string | null;
}

/** The shape QuestionPreview renders; built from a saved question or from the wizard form. */
export interface PreviewQuestion {
    type: QuestionType | null;
    language: string;
    title?: string | null;
    body: string | null;
    options: { body: string | null; is_correct: boolean }[];
    parts: { body: string | null; marks: number | string | null }[];
    marks: number | string | null;
    negative_marks?: number | string | null;
    explanation?: string | null;
    images: { url: string; name: string }[];
}

export interface ActivityEntry {
    id: number;
    action: string;
    from_status?: ContentStatus | null;
    to_status?: ContentStatus | null;
    feedback?: string | null;
    user: Ref | null;
    question?: { id: number; code: string } | null;
    created_at: string | null;
}

/* ---- Question sets ---------------------------------------------------- */

export interface QuestionSetSummary {
    id: number;
    code: string;
    title: string;
    status: ContentStatus;
    category: Ref | null;
    subject: Ref | null;
    chapter: Ref | null;
    creator: Ref | null;
    items_count: number;
    total_marks: number;
    submitted_at: string | null;
    updated_at: string | null;
    can: { update: boolean; submit: boolean; review: boolean; delete: boolean };
}
