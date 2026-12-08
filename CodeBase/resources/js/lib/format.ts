import type { ContentStatus, Difficulty, QuestionType } from '@/types';

export const statusLabels: Record<ContentStatus | 'archived', string> = {
    draft: 'Draft',
    pending: 'Pending review',
    approved: 'Approved',
    rejected: 'Rejected',
    archived: 'Archived',
};

export const typeLabels: Record<QuestionType, string> = {
    mcq: 'MCQ',
    cq: 'CQ',
};

export const typeNames: Record<QuestionType, string> = {
    mcq: 'Multiple choice',
    cq: 'Creative / written',
};

export const difficultyLabels: Record<Difficulty, string> = {
    easy: 'Easy',
    medium: 'Medium',
    hard: 'Hard',
};

/** Past-tense phrases for the audit trail: "<name> <phrase> <question>". */
export const activityLabels: Record<string, string> = {
    created: 'created',
    updated: 'edited',
    submitted: 'submitted for review',
    resubmitted: 'resubmitted for review',
    revised: 'revised and returned for review',
    approved: 'approved',
    rejected: 'rejected',
    archived: 'archived',
    restored: 'restored',
    duplicated: 'created a copy as',
};

/** The same events phrased for a single question's own history. */
export const questionHistoryLabels: Record<string, string> = {
    created: 'created this question',
    updated: 'edited this question',
    submitted: 'submitted it for review',
    resubmitted: 'resubmitted it for review',
    revised: 'revised it and returned it for review',
    approved: 'approved this question',
    rejected: 'rejected this question',
    archived: 'archived this question',
    restored: 'restored this question',
    duplicated: 'created this copy',
};

const dateFormatter = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
const dateTimeFormatter = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true });

export function formatDate(value: string | null | undefined): string {
    return value ? dateFormatter.format(new Date(value)) : '—';
}

export function formatDateTime(value: string | null | undefined): string {
    return value ? dateTimeFormatter.format(new Date(value)) : '—';
}

/** "3 hours ago" for recent events, otherwise the date. */
export function formatRelative(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const seconds = Math.round((Date.now() - new Date(value).getTime()) / 1000);

    if (seconds < 60) {
        return 'just now';
    }

    const minutes = Math.round(seconds / 60);
    if (minutes < 60) {
        return `${minutes} min ago`;
    }

    const hours = Math.round(minutes / 60);
    if (hours < 24) {
        return `${hours} ${hours === 1 ? 'hour' : 'hours'} ago`;
    }

    const days = Math.round(hours / 24);
    if (days < 7) {
        return `${days} ${days === 1 ? 'day' : 'days'} ago`;
    }

    return formatDate(value);
}

/** 1 -> "1", 2.5 -> "2.5", 0.25 -> "0.25" */
export function formatMarks(value: number | string | null | undefined): string {
    const number = Number(value);

    if (value === null || value === undefined || value === '' || Number.isNaN(number)) {
        return '—';
    }

    return String(Math.round(number * 100) / 100);
}

export function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

const englishLabels = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];
const banglaLabels = ['ক', 'খ', 'গ', 'ঘ', 'ঙ', 'চ', 'ছ', 'জ'];

/** Option / part label in the convention of the question language. */
export function itemLabel(index: number, language: string): string {
    return (language === 'bn' ? banglaLabels : englishLabels)[index] ?? String(index + 1);
}

/** Letter used in the authoring UI regardless of question language. */
export function optionLetter(index: number): string {
    return String.fromCharCode(65 + index);
}

export function plainText(html: string | null | undefined): string {
    if (!html) {
        return '';
    }

    const element = document.createElement('div');
    element.innerHTML = html;

    return (element.textContent ?? '').replace(/\s+/g, ' ').trim();
}
