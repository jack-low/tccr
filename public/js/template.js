import { escapeHtml } from './dom.js';

const templateCache = new Map();

export async function loadTemplate(path) {
    if (templateCache.has(path)) {
        return templateCache.get(path);
    }

    const res = await fetch(path, {
        cache: 'no-store'
    });

    if (!res.ok) {
        throw new Error(`テンプレートを読み込めません: ${path} / HTTP ${res.status}`);
    }

    const template = await res.text();

    if (template.trim() === '') {
        throw new Error(`テンプレートが空です: ${path}`);
    }

    templateCache.set(path, template);

    return template;
}

export function applyTemplate(template, values = {}, options = {}) {
    const rawKeys = options.rawKeys ?? [];

    return template.replace(/\{(\w+)\}/g, (match, key) => {
        if (!(key in values)) {
            return '';
        }

        const value = values[key];

        if (rawKeys.includes(key)) {
            return String(value);
        }

        return escapeHtml(value);
    });
}
