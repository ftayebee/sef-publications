import type { HierarchyCategory, HierarchyChapter, HierarchySubject } from '@/types';
import { computed, type MaybeRefOrGetter, toValue } from 'vue';

type Id = number | string | null | undefined;

const same = (a: Id, b: Id) => a !== null && a !== undefined && a !== '' && Number(a) === Number(b);

/**
 * Dependent category -> subject -> chapter options.
 *
 * With `activeOnly`, inactive entries are hidden unless they are the current
 * selection (so an existing question keeps showing where it lives).
 */
export function useHierarchy(
    tree: MaybeRefOrGetter<HierarchyCategory[]>,
    selection: { category: MaybeRefOrGetter<Id>; subject: MaybeRefOrGetter<Id>; chapter?: MaybeRefOrGetter<Id> },
    options: { activeOnly?: boolean } = {},
) {
    const keep = <T extends { id: number; is_active: boolean }>(items: T[], selected: Id) =>
        options.activeOnly ? items.filter((item) => item.is_active || same(selected, item.id)) : items;

    const categories = computed<HierarchyCategory[]>(() => keep(toValue(tree), toValue(selection.category)));

    const category = computed(() => toValue(tree).find((item) => same(toValue(selection.category), item.id)) ?? null);

    const subjects = computed<HierarchySubject[]>(() => (category.value ? keep(category.value.subjects, toValue(selection.subject)) : []));

    const subject = computed(() => category.value?.subjects.find((item) => same(toValue(selection.subject), item.id)) ?? null);

    const chapters = computed<HierarchyChapter[]>(() => (subject.value ? keep(subject.value.chapters, toValue(selection.chapter)) : []));

    const chapter = computed(() => subject.value?.chapters.find((item) => same(toValue(selection.chapter), item.id)) ?? null);

    return { categories, subjects, chapters, category, subject, chapter };
}
