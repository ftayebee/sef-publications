/**
 * LaTeX rendering for question content.
 *
 * Authors type math between $...$ (inline) or $$...$$ (display). KaTeX is
 * loaded on demand, only when an element actually contains a delimiter.
 */
type AutoRender = (element: HTMLElement, options: Record<string, unknown>) => void;

let loader: Promise<AutoRender> | null = null;

function load(): Promise<AutoRender> {
    loader ??= Promise.all([import('katex/contrib/auto-render'), import('katex/dist/katex.min.css')]).then(
        ([module]) => module.default as unknown as AutoRender,
    );

    return loader;
}

const delimiters = [
    { left: '$$', right: '$$', display: true },
    { left: '\\[', right: '\\]', display: true },
    { left: '$', right: '$', display: false },
    { left: '\\(', right: '\\)', display: false },
];

export function hasMath(text: string | null | undefined): boolean {
    return !!text && /\$|\\\(|\\\[/.test(text);
}

export async function renderMath(element: HTMLElement | null): Promise<void> {
    if (!element || !hasMath(element.textContent)) {
        return;
    }

    const render = await load();

    // The element may have been re-rendered while KaTeX was loading.
    if (!element.isConnected) {
        return;
    }

    render(element, { delimiters, throwOnError: false, strict: 'ignore' });
}
