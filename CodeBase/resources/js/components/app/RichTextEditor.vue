<script setup lang="ts">
import Placeholder from '@tiptap/extension-placeholder';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { Bold, Italic, List, ListOrdered, Redo2, Sigma, Subscript as SubscriptIcon, Superscript as SuperscriptIcon, Underline, Undo2 } from 'lucide-vue-next';
import { onBeforeUnmount, watch, type Component } from 'vue';

/**
 * Rich text field for question content.
 *
 * Formatting is limited to what the server-side sanitizer keeps (paragraphs,
 * lists, bold/italic/underline, sub/superscript). Math is written as LaTeX
 * between $...$ and typeset by KaTeX wherever the content is displayed.
 */
const props = withDefaults(
    defineProps<{
        modelValue: string | null;
        id?: string;
        placeholder?: string;
        invalid?: boolean;
        compact?: boolean;
        ariaLabel?: string;
    }>(),
    { placeholder: '', invalid: false, compact: false },
);

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const editor = useEditor({
    content: props.modelValue ?? '',
    extensions: [
        StarterKit.configure({
            heading: false,
            codeBlock: false,
            code: false,
            blockquote: false,
            horizontalRule: false,
            strike: false,
            link: false,
        }),
        Subscript,
        Superscript,
        Placeholder.configure({ placeholder: props.placeholder }),
    ],
    editorProps: {
        attributes: {
            ...(props.id ? { id: props.id } : {}),
            role: 'textbox',
            'aria-multiline': 'true',
            ...(props.ariaLabel ? { 'aria-label': props.ariaLabel } : {}),
        },
    },
    onUpdate: ({ editor }) => {
        emit('update:modelValue', editor.isEmpty ? '' : editor.getHTML());
    },
});

// Keep the editor in sync when the value is replaced from outside (e.g. a reset).
watch(
    () => props.modelValue,
    (value) => {
        const instance = editor.value;

        if (!instance) {
            return;
        }

        const current = instance.isEmpty ? '' : instance.getHTML();

        if ((value ?? '') !== current) {
            instance.commands.setContent(value ?? '', { emitUpdate: false });
        }
    },
);

onBeforeUnmount(() => editor.value?.destroy());

function insertMath() {
    const instance = editor.value;

    if (!instance) {
        return;
    }

    const { from, to, empty } = instance.state.selection;

    if (empty) {
        // Place the cursor between the delimiters.
        instance.chain().focus().insertContent('$$').setTextSelection(from + 1).run();
    } else {
        const selected = instance.state.doc.textBetween(from, to);
        instance.chain().focus().insertContentAt({ from, to }, `$${selected}$`).run();
    }
}

interface Tool {
    label: string;
    icon: Component;
    isActive?: () => boolean;
    run: () => void;
}

const tools: Tool[][] = [
    [
        { label: 'Bold', icon: Bold, isActive: () => !!editor.value?.isActive('bold'), run: () => editor.value?.chain().focus().toggleBold().run() },
        { label: 'Italic', icon: Italic, isActive: () => !!editor.value?.isActive('italic'), run: () => editor.value?.chain().focus().toggleItalic().run() },
        {
            label: 'Underline',
            icon: Underline,
            isActive: () => !!editor.value?.isActive('underline'),
            run: () => editor.value?.chain().focus().toggleUnderline().run(),
        },
    ],
    [
        {
            label: 'Subscript',
            icon: SubscriptIcon,
            isActive: () => !!editor.value?.isActive('subscript'),
            run: () => editor.value?.chain().focus().unsetSuperscript().toggleSubscript().run(),
        },
        {
            label: 'Superscript',
            icon: SuperscriptIcon,
            isActive: () => !!editor.value?.isActive('superscript'),
            run: () => editor.value?.chain().focus().unsetSubscript().toggleSuperscript().run(),
        },
        { label: 'Insert math (LaTeX between $ signs)', icon: Sigma, run: insertMath },
    ],
    [
        {
            label: 'Bulleted list',
            icon: List,
            isActive: () => !!editor.value?.isActive('bulletList'),
            run: () => editor.value?.chain().focus().toggleBulletList().run(),
        },
        {
            label: 'Numbered list',
            icon: ListOrdered,
            isActive: () => !!editor.value?.isActive('orderedList'),
            run: () => editor.value?.chain().focus().toggleOrderedList().run(),
        },
    ],
    [
        { label: 'Undo', icon: Undo2, run: () => editor.value?.chain().focus().undo().run() },
        { label: 'Redo', icon: Redo2, run: () => editor.value?.chain().focus().redo().run() },
    ],
];
</script>

<template>
    <div
        class="rich-editor overflow-hidden rounded-md border bg-card shadow-sm transition-colors focus-within:ring-2"
        :class="[
            compact ? 'rich-editor--compact' : '',
            invalid ? 'border-destructive focus-within:ring-destructive/25' : 'border-input focus-within:border-brand focus-within:ring-ring/30',
        ]"
    >
        <div class="flex flex-wrap items-center gap-x-1 gap-y-1 border-b bg-muted/50 px-1.5 py-1" role="toolbar" aria-label="Formatting">
            <template v-for="(group, groupIndex) in tools" :key="groupIndex">
                <span v-if="groupIndex > 0" class="mx-0.5 h-5 w-px bg-border" aria-hidden="true" />
                <button
                    v-for="tool in group"
                    :key="tool.label"
                    type="button"
                    class="flex size-8 items-center justify-center rounded text-muted-foreground transition-colors hover:bg-card hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :class="{ '!bg-card !text-foreground shadow-sm ring-1 ring-border': tool.isActive?.() }"
                    :title="tool.label"
                    :aria-label="tool.label"
                    :aria-pressed="tool.isActive ? tool.isActive() : undefined"
                    @click="tool.run()"
                >
                    <component :is="tool.icon" class="size-4" aria-hidden="true" />
                </button>
            </template>
        </div>
        <EditorContent :editor="editor" />
    </div>
</template>
