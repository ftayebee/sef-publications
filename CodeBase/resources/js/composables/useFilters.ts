import { router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';

type FilterValue = string | number | boolean | null;

/**
 * Server-side list filtering.
 *
 * Keeps filter state in the URL (so results are shareable and survive a
 * reload), debounces free-text search, and exposes a loading flag for the
 * table while the request is in flight.
 */
export function useFilters<T extends Record<string, FilterValue>>(
    url: () => string,
    initial: Partial<T>,
    defaults: T,
    options: { textKeys?: (keyof T)[]; only?: string[] } = {},
) {
    // Query-string values arrive as strings; restore the types the controls bind to.
    const normalised: Record<string, FilterValue> = {};

    for (const [key, value] of Object.entries(clean(initial))) {
        if (typeof defaults[key] === 'boolean') {
            normalised[key] = value === true || value === 1 || value === '1' || value === 'true';
        } else if (key.endsWith('_id')) {
            normalised[key] = Number(value);
        } else {
            normalised[key] = value;
        }
    }

    const filters = reactive({ ...defaults, ...normalised }) as T;
    const loading = ref(false);
    const textKeys = (options.textKeys ?? ['q']) as string[];
    let timer: number | undefined;

    function clean(values: Record<string, unknown>): Record<string, FilterValue> {
        const result: Record<string, FilterValue> = {};

        for (const [key, value] of Object.entries(values)) {
            if (value !== null && value !== undefined && value !== '' && value !== false) {
                result[key] = value as FilterValue;
            }
        }

        return result;
    }

    const snapshot = () => JSON.stringify(clean(filters as Record<string, unknown>));
    let applied = snapshot();

    function apply() {
        window.clearTimeout(timer);

        // Nothing changed since the last request (e.g. "clear" touched several filters at once).
        if (snapshot() === applied) {
            return;
        }

        applied = snapshot();

        router.get(url(), clean(filters as Record<string, unknown>), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: options.only,
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        });
    }

    // Text inputs wait for a pause in typing; everything else applies at once.
    watch(
        () => textKeys.map((key) => (filters as Record<string, FilterValue>)[key]),
        () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(apply, 350);
        },
    );

    watch(
        () =>
            Object.keys(defaults)
                .filter((key) => !textKeys.includes(key))
                .map((key) => (filters as Record<string, FilterValue>)[key]),
        apply,
    );

    function set<K extends keyof T>(key: K, value: T[K]) {
        (filters as T)[key] = value;
    }

    function clear(key?: keyof T) {
        if (key) {
            (filters as T)[key] = defaults[key];
        } else {
            Object.assign(filters, defaults);
        }
    }

    const active = computed(() => Object.keys(clean(filters as Record<string, unknown>)) as (keyof T)[]);

    return { filters, loading, apply, set, clear, active };
}
