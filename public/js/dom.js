export const $ = (id) => document.getElementById(id);

export function show(screenId) {
    [
        'loginScreen',
        'videoScreen',
        'quizScreen',
        'confirmScreen',
        'resultScreen'
    ].forEach(id => $(id)?.classList.add('hidden'));

    $(screenId)?.classList.remove('hidden');
    updateStepper(screenId);
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function updateStepper(screenId) {
    document.querySelectorAll('.step').forEach(step => {
        step.classList.toggle('active', step.dataset.step === screenId);
    });
}

export function requireElement(id) {
    const element = $(id);

    if (!element) {
        throw new Error(`必要なHTML要素が見つかりません: #${id}`);
    }

    return element;
}

export function escapeHtml(value) {
    return String(value)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
