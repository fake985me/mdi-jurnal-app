import DOMPurify from 'dompurify';

export function sanitizeHtml(value) {
    return DOMPurify.sanitize(String(value ?? ''), {
        USE_PROFILES: { html: true },
        FORBID_TAGS: ['style', 'form', 'input', 'button'],
        FORBID_ATTR: ['style'],
    });
}
