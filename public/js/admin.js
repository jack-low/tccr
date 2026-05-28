import { api } from './api.js';
import { escapeHtml } from './dom.js';

const state = {
    config: {},
    settings: {},
    questions: [],
    allResults: [],
    results: [],
    summary: {},
    training: null,
    versions: [],
    selectedVersion: null
};

document.addEventListener('DOMContentLoaded', async () => {
    bindEvents();
    window.addEventListener('unhandledrejection', event => {
        setMessage(event.reason?.message || String(event.reason), true);
    });
    window.addEventListener('error', event => {
        setMessage(event.message || '画面処理でエラーが発生しました。', true);
    });
    await runAdminAction(refreshAll);
});

function bindEvents() {
    document.querySelectorAll('.admin-tabs button').forEach(button => {
        button.addEventListener('click', () => showPanel(button.dataset.panel));
    });

    byId('refreshBtn').addEventListener('click', () => runAdminAction(refreshAll));
    byId('adminToken').addEventListener('change', () => {
        localStorage.setItem('tccrAdminToken', value('adminToken'));
    });
    byId('createVersionBtn').addEventListener('click', () => runAdminAction(createVersion));
    byId('publishVersionBtn').addEventListener('click', () => runAdminAction(publishVersion));
    byId('archiveVersionBtn').addEventListener('click', () => runAdminAction(archiveVersion));
    byId('saveTrainingBtn').addEventListener('click', () => runAdminAction(saveTraining));
    byId('videoFile').addEventListener('change', event => runAdminAction(() => saveVideo(event)));
    byId('newQuestionBtn').addEventListener('click', clearQuestionForm);
    byId('saveQuestionBtn').addEventListener('click', () => runAdminAction(saveQuestion));
    byId('deleteQuestionBtn').addEventListener('click', () => runAdminAction(deleteQuestion));
    byId('downloadTemplateBtn').addEventListener('click', () => runAdminAction(downloadCsvTemplate));
    byId('importAppendBtn').addEventListener('click', () => runAdminAction(() => importCsv('append')));
    byId('importReplaceBtn').addEventListener('click', () => runAdminAction(() => importCsv('replace')));
    byId('exportResultsJsonBtn').addEventListener('click', () => runAdminAction(exportResultsJson));
    byId('resultDepartmentFilter').addEventListener('change', () => runAdminAction(loadResults));
    byId('resultVersionFilter').addEventListener('change', () => runAdminAction(loadResults));
}

async function refreshAll() {
    setValue('adminToken', localStorage.getItem('tccrAdminToken') || value('adminToken') || 'change-me-before-use');
    localStorage.setItem('tccrAdminToken', value('adminToken'));

    const data = await adminApi({ action: 'admin_overview' });
    state.training = data.training;
    state.versions = data.versions;
    state.selectedVersion = data.selected_version;
    state.config = data.config;
    state.settings = data.settings;
    state.questions = data.questions;
    state.summary = data.results_summary;

    await loadResults();

    renderTrainingForm();
    renderVersionList();
    renderQuestionList();
    renderResults();
    setMessage('管理情報を読み込みました。');
}

function showPanel(panelId) {
    document.querySelectorAll('.admin-panel').forEach(panel => {
        panel.classList.toggle('hidden', panel.id !== panelId);
    });

    document.querySelectorAll('.admin-tabs button').forEach(button => {
        button.classList.toggle('active', button.dataset.panel === panelId);
    });
}

function renderTrainingForm() {
    setValue('title', state.config.title);
    setValue('subtitle', state.config.subtitle);
    setValue('brandLabel', state.config.brandLabel);
    setValue('description', state.config.description);
    setValue('videoPath', state.config.videoPath);
    setValue('trainingStartAt', toLocalInputValue(state.settings.training_start_at));
    setValue('trainingEndAt', toLocalInputValue(state.settings.training_end_at));
    setValue('totalQuestions', state.settings.total_questions ?? 5);
    setValue('trueFalseRatio', state.settings.true_false_ratio ?? 0.3);
    setValue('trainingMaterialUrl', state.settings.training_material_url);
    setValue('trueFalseInstruction', state.settings.true_false_instruction);
    setEditingEnabled(state.selectedVersion?.status === 'draft');
    renderVersionStatus();
}

function renderVersionStatus() {
    const version = state.selectedVersion;

    if (!version) {
        byId('versionStatus').innerHTML = '<p class="muted">バージョン情報を読み込み中です。</p>';
        return;
    }

    const editable = version.status === 'draft';
    const actionText = editable
        ? 'この draft は編集できます。編集後に「選択中を公開」を押すと受講者向けに切り替わります。'
        : 'published / archived は閲覧のみです。archived はそのまま再公開、または「新しいバージョンを作成」でコピーして draft 化できます。';

    byId('versionStatus').innerHTML = `
        <p><strong>選択中:</strong> version ${escapeHtml(version.version_number)} / ${escapeHtml(version.status)}</p>
        <p class="muted">${escapeHtml(actionText)}</p>
    `;
}

async function saveTraining() {
    const payload = {
        action: 'admin_save_training',
        training_id: selectedTrainingId(),
        version_id: selectedVersionId(),
        title: value('title'),
        subtitle: value('subtitle'),
        brandLabel: value('brandLabel'),
        description: value('description'),
        videoPath: value('videoPath'),
        training_start_at: fromLocalInputValue(value('trainingStartAt')),
        training_end_at: fromLocalInputValue(value('trainingEndAt')),
        total_questions: Number(value('totalQuestions') || 5),
        true_false_ratio: Number(value('trueFalseRatio') || 0),
        training_material_url: value('trainingMaterialUrl'),
        true_false_instruction: value('trueFalseInstruction')
    };

    const data = await adminApi(payload);
    state.config = data.config;
    state.settings = data.settings;
    state.selectedVersion = data.version;
    setMessage('研修設定を保存しました。受講画面は次回読み込み時から反映されます。');
}

async function saveVideo(event) {
    const file = event.target.files[0];

    if (!file) {
        return;
    }

    if (file.type !== 'video/mp4') {
        setMessage('MP4ファイルのみ登録できます。', true);
        return;
    }

    const dataUrl = await readFileAsDataUrl(file);
    const data = await adminApi({
        action: 'admin_save_video',
        training_id: selectedTrainingId(),
        version_id: selectedVersionId(),
        filename: file.name,
        data_url: dataUrl
    });

    setValue('videoPath', data.videoPath);
    setMessage('動画を登録し、研修動画パスを更新しました。');
}

function renderQuestionList() {
    const html = state.questions.map(question => {
        const title = question.type === 'true_false'
            ? question.statement_text
            : question.question_text;
        const status = question.is_active ? '有効' : '無効';

        return `
            <button type="button" class="list-row" data-question-id="${question.id}">
                <span class="row-main">${escapeHtml(question.id)}. ${escapeHtml(title)}</span>
                <span>${escapeHtml(question.type)}</span>
                <span>${escapeHtml(question.correct_choice)}</span>
                <span>${status}</span>
            </button>
        `;
    }).join('');

    byId('questionList').innerHTML = html || '<p class="muted">問題がありません。</p>';

    document.querySelectorAll('[data-question-id]').forEach(row => {
        row.addEventListener('click', () => fillQuestionForm(Number(row.dataset.questionId)));
    });
}

function setEditingEnabled(enabled) {
    [
        'title',
        'subtitle',
        'brandLabel',
        'videoPath',
        'trainingStartAt',
        'trainingEndAt',
        'totalQuestions',
        'trueFalseRatio',
        'description',
        'trainingMaterialUrl',
        'trueFalseInstruction',
        'questionId',
        'questionType',
        'questionText',
        'statementText',
        'choiceA',
        'choiceB',
        'choiceC',
        'choiceD',
        'correctChoice',
        'isActive',
        'explanation',
        'csvInput'
    ].forEach(id => {
        byId(id).disabled = !enabled;
    });

    [
        'saveTrainingBtn',
        'videoFile',
        'newQuestionBtn',
        'saveQuestionBtn',
        'deleteQuestionBtn',
        'importAppendBtn',
        'importReplaceBtn'
    ].forEach(id => {
        byId(id).disabled = !enabled;
    });
}

function fillQuestionForm(questionId) {
    const question = state.questions.find(item => Number(item.id) === questionId);

    if (!question) {
        return;
    }

    setValue('questionId', question.id);
    setValue('questionType', question.type);
    setValue('questionText', question.question_text ?? '');
    setValue('statementText', question.statement_text ?? '');
    setValue('choiceA', question.choices?.A ?? '');
    setValue('choiceB', question.choices?.B ?? '');
    setValue('choiceC', question.choices?.C ?? '');
    setValue('choiceD', question.choices?.D ?? '');
    setValue('correctChoice', question.correct_choice ?? '');
    setValue('explanation', question.explanation ?? '');
    byId('isActive').checked = Boolean(question.is_active);
    setMessage(`問題ID ${question.id} を編集中です。`);
}

function clearQuestionForm() {
    [
        'questionId',
        'questionText',
        'statementText',
        'choiceA',
        'choiceB',
        'choiceC',
        'choiceD',
        'correctChoice',
        'explanation'
    ].forEach(id => setValue(id, ''));

    setValue('questionType', 'choice4');
    byId('isActive').checked = true;
    setMessage('新規問題を入力できます。');
}

async function saveQuestion() {
    const type = value('questionType');
    const payload = {
        action: 'admin_save_question',
        id: Number(value('questionId') || 0),
        type,
        question_text: value('questionText'),
        statement_text: value('statementText'),
        choices: {
            A: value('choiceA'),
            B: value('choiceB'),
            C: value('choiceC'),
            D: value('choiceD')
        },
        correct_choice: value('correctChoice').toUpperCase(),
        explanation: value('explanation'),
        is_active: byId('isActive').checked
    };

    if (type === 'true_false' && !payload.correct_choice) {
        payload.correct_choice = 'O';
    }

    payload.training_id = selectedTrainingId();
    payload.version_id = selectedVersionId();

    const data = await adminApi(payload);
    state.questions = data.questions;
    state.selectedVersion = data.version;
    renderQuestionList();
    fillQuestionForm(data.question.id);
    setMessage('問題を保存しました。');
}

async function deleteQuestion() {
    const id = Number(value('questionId') || 0);

    if (!id || !confirm(`問題ID ${id} を削除しますか？`)) {
        return;
    }

    const data = await adminApi({
        action: 'admin_delete_question',
        training_id: selectedTrainingId(),
        version_id: selectedVersionId(),
        id
    });

    state.questions = data.questions;
    clearQuestionForm();
    renderQuestionList();
    setMessage('問題を削除しました。');
}

async function downloadCsvTemplate() {
    const data = await adminApi({ action: 'admin_csv_template' });
    downloadText(data.filename, data.csv, 'text/csv;charset=utf-8');
}

async function importCsv(mode) {
    const csv = value('csvInput');

    if (!csv.trim()) {
        setMessage('CSVを貼り付けてください。', true);
        return;
    }

    if (mode === 'replace' && !confirm('現在の問題をCSV内容で置換します。よろしいですか？')) {
        return;
    }

    const data = await adminApi({
        action: 'admin_import_questions_csv',
        training_id: selectedTrainingId(),
        version_id: selectedVersionId(),
        mode,
        csv
    });

    state.questions = data.questions;
    state.selectedVersion = data.version;
    renderQuestionList();
    setMessage(`${data.imported_count}件の問題を取り込みました。`);
}

function renderResults() {
    const summary = state.summary;
    renderResultFilters();
    byId('summaryCards').innerHTML = `
        <div class="summary-card"><span>完了者数</span><strong>${summary.total_completed ?? 0}</strong></div>
        <div class="summary-card"><span>平均点</span><strong>${summary.average_score ?? 0}</strong></div>
        <div class="summary-card"><span>結果API</span><strong>JSON</strong></div>
    `;

    drawBarChart(byId('scoreChart'), summary.score_buckets ?? {}, '得点分布');
    drawBarChart(byId('dateChart'), summary.completed_by_date ?? {}, '完了日別');
    drawBarChart(byId('departmentChart'), summary.completed_by_department ?? {}, '所属別');
    drawBarChart(byId('versionChart'), summary.completed_by_version ?? {}, 'バージョン別');

    byId('resultList').innerHTML = state.results.map(result => `
        <article class="result-card">
            <header>
                <strong>${escapeHtml(result.staff_id)} / ${escapeHtml(result.name)}</strong>
                <span>${escapeHtml(result.completed_at)}</span>
            </header>
            <p>所属: ${escapeHtml(result.department_code || '未設定')} / バージョン: ${escapeHtml(result.training_version_id || '')}</p>
            <p>スコア: ${escapeHtml(result.score)}点 (${escapeHtml(result.correct_count)} / ${escapeHtml(result.total_questions)})</p>
            <details>
                <summary>回答詳細</summary>
                <pre>${escapeHtml(JSON.stringify(result.answers ?? [], null, 2))}</pre>
            </details>
        </article>
    `).join('') || '<p class="muted">結果がありません。</p>';
}

async function exportResultsJson() {
    const data = await adminApi(resultsPayload());
    downloadText('tccr-results.json', JSON.stringify(data, null, 2), 'application/json;charset=utf-8');
}

async function loadResults() {
    const resultsData = await adminApi(resultsPayload());
    state.results = resultsData.results;
    state.summary = resultsData.summary;
    if (!value('resultDepartmentFilter') && !value('resultVersionFilter')) {
        state.allResults = resultsData.results;
    }
    renderResults();
}

function resultsPayload() {
    return {
        action: 'admin_results',
        department_code: value('resultDepartmentFilter'),
        training_version_id: value('resultVersionFilter')
    };
}

function renderResultFilters() {
    const departmentSelect = byId('resultDepartmentFilter');
    const versionSelect = byId('resultVersionFilter');
    const selectedDepartment = departmentSelect.value;
    const selectedVersion = versionSelect.value;
    const sourceResults = state.allResults.length > 0 ? state.allResults : state.results;
    const departments = [...new Set(sourceResults.map(result => result.department_code || '未設定'))].sort();
    const versions = state.versions.map(version => ({
        id: version.id,
        label: `v${version.version_number} ${version.status}`
    }));

    departmentSelect.innerHTML = '<option value="">すべて</option>' + departments.map(department => {
        const valueText = department === '未設定' ? '' : department;
        return `<option value="${escapeHtml(valueText)}">${escapeHtml(department)}</option>`;
    }).join('');
    versionSelect.innerHTML = '<option value="">すべて</option>' + versions.map(version => {
        return `<option value="${escapeHtml(version.id)}">${escapeHtml(version.label)}</option>`;
    }).join('');

    departmentSelect.value = selectedDepartment;
    versionSelect.value = selectedVersion;
}

function renderVersionList() {
    const selectedId = selectedVersionId();

    byId('versionList').innerHTML = state.versions.map(version => {
        const active = version.id === selectedId ? ' active-version' : '';
        const readonly = version.status === 'draft' ? '編集可' : '閲覧のみ';

        return `
            <button type="button" class="list-row${active}" data-version-id="${escapeHtml(version.id)}">
                <span class="row-main">v${escapeHtml(version.version_number)} ${escapeHtml(version.version_name ?? '')}</span>
                <span>${escapeHtml(version.status)}</span>
                <span>${escapeHtml(readonly)}</span>
                <span>${escapeHtml(version.published_at ?? '')}</span>
            </button>
        `;
    }).join('');

    document.querySelectorAll('[data-version-id]').forEach(row => {
        row.addEventListener('click', () => selectVersion(row.dataset.versionId));
    });
}

async function selectVersion(versionId) {
    const data = await adminApi({
        action: 'admin_training_version_detail',
        training_id: selectedTrainingId(),
        version_id: versionId
    });

    state.selectedVersion = data.version;
    state.config = data.config;
    state.settings = data.settings;
    state.questions = data.questions;
    renderTrainingForm();
    renderVersionList();
    renderQuestionList();

    const readonly = data.version.status === 'draft' ? '編集できます。' : 'published / archived は閲覧のみです。';
    setMessage(`version ${data.version.version_number} を選択しました。${readonly}`);
}

async function createVersion() {
    const sourceId = selectedVersionId();
    const data = await adminApi({
        action: 'admin_create_training_version',
        training_id: selectedTrainingId(),
        source_version_id: sourceId
    });

    state.versions = data.versions;
    await selectVersion(data.version.id);
    setMessage('既存バージョンをコピーして draft を作成しました。');
}

async function publishVersion() {
    if (!state.selectedVersion || state.selectedVersion.status === 'published') {
        setMessage('公開できるのは draft または archived です。', true);
        return;
    }

    if (!confirm('選択中のバージョンを公開します。現在公開中のバージョンは archived になります。よろしいですか？')) {
        return;
    }

    const data = await adminApi({
        action: 'admin_publish_training_version',
        training_id: selectedTrainingId(),
        version_id: selectedVersionId()
    });

    state.versions = data.versions;
    await selectVersion(data.version.id);
    setMessage('draft を公開しました。');
}

async function archiveVersion() {
    if (!state.selectedVersion || state.selectedVersion.status === 'published') {
        setMessage('現在公開中のバージョンは直接アーカイブできません。', true);
        return;
    }

    if (!confirm('このバージョンを archived にします。よろしいですか？')) {
        return;
    }

    const data = await adminApi({
        action: 'admin_archive_training_version',
        training_id: selectedTrainingId(),
        version_id: selectedVersionId()
    });

    state.versions = data.versions;
    await selectVersion(data.version.id);
    setMessage('バージョンを archived にしました。');
}

function drawBarChart(canvas, data, title) {
    const ctx = canvas.getContext('2d');
    const entries = Object.entries(data);
    const width = canvas.width;
    const height = canvas.height;
    const pad = 34;
    const max = Math.max(1, ...entries.map(([, count]) => Number(count)));

    ctx.clearRect(0, 0, width, height);
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, width, height);
    ctx.fillStyle = '#14213d';
    ctx.font = '700 16px system-ui';
    ctx.fillText(title, pad, 26);

    if (entries.length === 0) {
        ctx.fillStyle = '#65758b';
        ctx.fillText('データなし', pad, height / 2);
        return;
    }

    const barWidth = Math.max(28, (width - pad * 2) / entries.length - 16);

    entries.forEach(([label, count], index) => {
        const x = pad + index * (barWidth + 16);
        const barHeight = (Number(count) / max) * (height - 92);
        const y = height - 42 - barHeight;

        ctx.fillStyle = '#1f4fd8';
        ctx.fillRect(x, y, barWidth, barHeight);
        ctx.fillStyle = '#14213d';
        ctx.font = '700 13px system-ui';
        ctx.fillText(String(count), x, y - 8);
        ctx.fillStyle = '#65758b';
        ctx.font = '12px system-ui';
        ctx.fillText(label.slice(0, 12), x, height - 18);
    });
}

function downloadText(filename, text, type) {
    const blob = new Blob([text], { type });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    URL.revokeObjectURL(url);
}

function readFileAsDataUrl(file) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(String(reader.result));
        reader.onerror = () => reject(reader.error);
        reader.readAsDataURL(file);
    });
}

function toLocalInputValue(valueText) {
    if (!valueText) {
        return '';
    }

    return String(valueText).replace(' ', 'T').slice(0, 16);
}

function fromLocalInputValue(valueText) {
    return valueText ? valueText.replace('T', ' ') + ':00' : '';
}

function value(id) {
    return byId(id).value.trim();
}

function setValue(id, valueText) {
    byId(id).value = valueText ?? '';
}

function byId(id) {
    return document.getElementById(id);
}

function selectedTrainingId() {
    return state.training?.id || 'training-default';
}

function selectedVersionId() {
    return state.selectedVersion?.id || '';
}

function adminApi(payload) {
    return api({
        ...payload,
        admin_token: value('adminToken') || 'change-me-before-use'
    });
}

async function runAdminAction(action) {
    try {
        await action();
    } catch (error) {
        setMessage(error?.message || String(error), true);
    }
}

function setMessage(message, isError = false) {
    const element = byId('adminMessage');
    element.textContent = message;
    element.classList.toggle('error', isError);
}
