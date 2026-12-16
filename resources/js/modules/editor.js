/*
 * Rich text editor (Quill 2.0.3, D-18) for notes and Help articles. Progressive enhancement: the form keeps a
 * plain <textarea data-rich-editor>; this replaces it with the editor and writes the editor's HTML back into the
 * textarea before the form is sent. The server cleans whatever arrives (HTML Purifier), so nothing here is a
 * security boundary. Existing HTML is loaded through Quill's clipboard converter (parsed, never executed).
 *
 * data-image-upload="<url>" (Help articles only) adds an image button that uploads a screenshot and inserts it.
 */
import Quill from 'quill';
import 'quill/dist/quill.snow.css';

const BASE_TOOLBAR = [
    [{ header: [2, 3, false] }],
    ['bold', 'italic', 'underline', 'strike'],
    [{ list: 'ordered' }, { list: 'bullet' }],
    ['blockquote', 'code', 'link'],
    ['clean'],
];

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

function imageHandler(quill, textarea) {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/png,image/jpeg,image/webp';
    input.addEventListener('change', async () => {
        const file = input.files?.[0];
        if (!file) {
            return;
        }
        const alt = window.prompt('Describe the image in a few words (for screen readers):', '');
        if (!alt) {
            return;
        }
        const body = new FormData();
        body.append('image', file);
        body.append('alt_text', alt);
        if (textarea.dataset.article) {
            body.append('article', textarea.dataset.article);
        }
        const response = await fetch(textarea.dataset.imageUpload, {
            method: 'POST',
            body,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
            credentials: 'same-origin',
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok || !result.url) {
            window.alert(result.message || 'The image could not be uploaded.');
            return;
        }
        const range = quill.getSelection(true);
        quill.insertEmbed(range.index, 'image', result.url, 'user');
        quill.setSelection(range.index + 1, 0);
    });
    input.click();
}

function mount(textarea) {
    const wrapper = document.createElement('div');
    wrapper.className = 'pmm-editor';
    const surface = document.createElement('div');
    wrapper.appendChild(surface);
    textarea.insertAdjacentElement('afterend', wrapper);
    textarea.hidden = true;

    const toolbar = BASE_TOOLBAR.map((group) => [...group]);
    if (textarea.dataset.imageUpload) {
        toolbar[3].push('image');
    }
    const quill = new Quill(surface, {
        theme: 'snow',
        placeholder: textarea.getAttribute('placeholder') || '',
        modules: {
            toolbar: {
                container: toolbar,
                handlers: textarea.dataset.imageUpload ? { image: () => imageHandler(quill, textarea) } : {},
            },
        },
        formats: ['header', 'bold', 'italic', 'underline', 'strike', 'list', 'blockquote', 'code', 'link', 'image'],
    });
    if (textarea.value.trim() !== '') {
        quill.setContents(quill.clipboard.convert({ html: textarea.value }), 'silent');
    }
    quill.root.setAttribute('aria-label', textarea.getAttribute('aria-label') || 'Text');
    if (textarea.getAttribute('aria-describedby')) {
        quill.root.setAttribute('aria-describedby', textarea.getAttribute('aria-describedby'));
    }
    if (textarea.classList.contains('is-invalid')) {
        wrapper.classList.add('is-invalid');
    }
    const sync = () => {
        textarea.value = quill.getLength() > 1 ? quill.root.innerHTML : '';
    };
    quill.on('text-change', sync);
    textarea.form?.addEventListener('submit', sync);
}

export function initEditors(root) {
    root.querySelectorAll('textarea[data-rich-editor]').forEach(mount);
}
