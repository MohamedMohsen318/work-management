import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Link from '@tiptap/extension-link';
import Underline from '@tiptap/extension-underline';

/**
 * Mounts TipTap into every <div data-rich-editor> rendered by <x-rich-editor>.
 *
 * The editor only produces the markup the server accepts (p, br, strong, em, u, s, ul, ol, li, h2, h3, blockquote,
 * code, pre, a[href]) but it is NOT trusted: App\Support\RichText sanitises again on every write.
 * The <textarea> keeps the HTML and is what gets submitted; without JavaScript it simply stays a textarea.
 */
const SAFE_URL = /^(https?:\/\/|mailto:)/i;

/** "example.com/x" -> "https://example.com/x"; javascript:, data:, relative paths and junk -> null. */
const normaliseUrl = (raw) => {
    const url = (raw || '').trim();

    if (SAFE_URL.test(url)) {
        return url;
    }

    if (url === '' || /^[a-z][a-z0-9+.-]*:/i.test(url)) {
        return null;
    }

    return /^[^\s/]+\.[^\s/]+/.test(url) ? `https://${url}` : null;
};

const TOGGLES = {
    bold: ['bold'],
    italic: ['italic'],
    underline: ['underline'],
    strike: ['strike'],
    h2: ['heading', { level: 2 }],
    h3: ['heading', { level: 3 }],
    bulletList: ['bulletList'],
    orderedList: ['orderedList'],
    blockquote: ['blockquote'],
    code: ['code'],
    codeBlock: ['codeBlock'],
    link: ['link'],
};

function mount(root) {
    if (root.dataset.ready === '1') {
        return;
    }

    const field = root.querySelector('[data-field]');
    const surface = root.querySelector('[data-editor]');
    const toolbar = root.querySelector('[data-toolbar]');

    if (!field || !surface || !toolbar) {
        return;
    }

    const editor = new Editor({
        element: surface,
        content: field.value,
        extensions: [
            StarterKit.configure({ heading: { levels: [2, 3] }, horizontalRule: false }),
            Underline,
            Link.configure({
                openOnClick: false,
                autolink: false,
                validate: (href) => SAFE_URL.test(href),
                HTMLAttributes: { rel: 'noopener noreferrer nofollow', target: '_blank' },
            }),
        ],
        editorProps: {
            attributes: { class: 'rich-content', role: 'textbox', 'aria-multiline': 'true', 'aria-label': root.dataset.label || '' },
        },
        onUpdate: () => sync(),
        onTransaction: () => refresh(),
    });

    const sync = () => {
        field.value = editor.isEmpty ? '' : editor.getHTML();
    };

    const run = () => editor.chain().focus();

    const commands = {
        bold: () => run().toggleBold().run(),
        italic: () => run().toggleItalic().run(),
        underline: () => run().toggleUnderline().run(),
        strike: () => run().toggleStrike().run(),
        h2: () => run().toggleHeading({ level: 2 }).run(),
        h3: () => run().toggleHeading({ level: 3 }).run(),
        bulletList: () => run().toggleBulletList().run(),
        orderedList: () => run().toggleOrderedList().run(),
        blockquote: () => run().toggleBlockquote().run(),
        code: () => run().toggleCode().run(),
        codeBlock: () => run().toggleCodeBlock().run(),
        unlink: () => run().extendMarkRange('link').unsetLink().run(),
        undo: () => run().undo().run(),
        redo: () => run().redo().run(),
        link: () => {
            const answer = window.prompt(root.dataset.linkPrompt || 'URL', editor.getAttributes('link').href || 'https://');

            if (answer === null) {
                return;
            }

            if (answer.trim() === '') {
                commands.unlink();

                return;
            }

            const href = normaliseUrl(answer);

            if (href === null) {
                window.alert(root.dataset.linkInvalid || 'Only http(s) and mailto links are allowed.');

                return;
            }

            run().extendMarkRange('link').setLink({ href }).run();
        },
    };

    const refresh = () => {
        toolbar.querySelectorAll('[data-cmd]').forEach((button) => {
            const cmd = button.dataset.cmd;

            if (TOGGLES[cmd]) {
                button.setAttribute('aria-pressed', String(editor.isActive(...TOGGLES[cmd])));
            }

            if (cmd === 'undo') {
                button.disabled = !editor.can().undo();
            }

            if (cmd === 'redo') {
                button.disabled = !editor.can().redo();
            }

            if (cmd === 'unlink') {
                button.disabled = !editor.isActive('link');
            }
        });
    };

    // Keep the selection inside the editor while a toolbar button is pressed.
    toolbar.addEventListener('mousedown', (event) => {
        if (event.target.closest('button')) {
            event.preventDefault();
        }
    });

    toolbar.addEventListener('click', (event) => {
        const button = event.target.closest('[data-cmd]');

        if (button && commands[button.dataset.cmd]) {
            commands[button.dataset.cmd]();
        }
    });

    field.form?.addEventListener('submit', sync);

    // <x-field> renders <label for="description">: clicking it should focus the editor, not the hidden textarea.
    document.querySelectorAll(`label[for="${CSS.escape(field.id)}"]`).forEach((label) => {
        label.addEventListener('click', (event) => {
            event.preventDefault();
            editor.commands.focus();
        });
    });

    toolbar.hidden = false;
    surface.hidden = false;
    field.hidden = true;
    root.dataset.ready = '1';
    refresh();
}

const mountAll = (scope = document) => scope.querySelectorAll('[data-rich-editor]').forEach(mount);

window.mountRichEditors = mountAll;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => mountAll());
} else {
    mountAll();
}
