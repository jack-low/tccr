import { state } from './state.js';
import { $, requireElement, show } from './dom.js';
import { api } from './api.js';
import { loadConfig } from './config.js';
import {
    loadTemplates,
    renderApp,
    renderQuiz,
    renderConfirm,
    renderResult,
    renderFatalError
} from './renderer.js';

const REQUIRED_ELEMENT_IDS = [
    'loginBtn',
    'trainingVideo',
    'toQuizBtn',
    'confirmBtn',
    'backBtn',
    'submitBtn',
    'quizForm',
    'confirmList',
    'result'
];

document.addEventListener('DOMContentLoaded', async () => {
    try {
        state.config = await loadConfig();
        await loadTemplates();

        document.title = state.config.title;

        renderApp();
        ensureRequiredElements();
        bindEvents();
    } catch (e) {
        console.error(e);
        renderFatalError(e);
    }
});

function ensureRequiredElements() {
    const missingIds = REQUIRED_ELEMENT_IDS.filter(id => !$(id));

    if (missingIds.length > 0) {
        throw new Error(`テンプレート内に必要な要素がありません: ${missingIds.join(', ')}`);
    }
}

function bindEvents() {
    requireElement('loginBtn').addEventListener('click', loginHandler);
    requireElement('trainingVideo').addEventListener('ended', videoEndedHandler);
    requireElement('toQuizBtn').addEventListener('click', toQuizHandler);
    requireElement('confirmBtn').addEventListener('click', confirmHandler);
    requireElement('backBtn').addEventListener('click', () => show('quizScreen'));
    requireElement('submitBtn').addEventListener('click', submitHandler);
}

async function loginHandler() {
    const staffId = requireElement('staffId').value.trim();
    const name = requireElement('name').value.trim();
    const departmentCode = requireElement('departmentCode').value.trim();

    if (!staffId || !name || !departmentCode) {
        alert('職員ID、氏名、所属コードを入力してください。');
        return;
    }

    $('loginBtn').disabled = true;

    try {
        const data = await api({
            action: 'login',
            staff_id: staffId,
            name,
            department_code: departmentCode
        });

        state.sessionToken = data.session_token;
        state.config = await loadConfig(state.sessionToken);
        renderApp();
        ensureRequiredElements();
        bindEvents();
        show('videoScreen');
    } catch (e) {
        alert(e.message);
    } finally {
        $('loginBtn').disabled = false;
    }
}

async function videoEndedHandler() {
    try {
        await api({
            action: 'video_completed',
            session_token: state.sessionToken
        });

        $('videoMessage').textContent = state.config.videoCompletedMessage;
        $('videoMessage').classList.add('success');
        $('toQuizBtn').classList.remove('hidden');
    } catch (e) {
        alert(e.message);
    }
}

async function toQuizHandler() {
    $('toQuizBtn').disabled = true;

    try {
        const data = await api({
            action: 'get_questions',
            session_token: state.sessionToken
        });

        state.questions = data.questions;
        renderQuiz();
        show('quizScreen');
    } catch (e) {
        alert(e.message);
    } finally {
        $('toQuizBtn').disabled = false;
    }
}

function confirmHandler() {
    state.answers = [];

    for (const q of state.questions) {
        const selected = document.querySelector(`input[name="q_${q.id}"]:checked`);

        if (!selected) {
            alert('未回答の設問があります。');
            return;
        }

        state.answers.push({
            question_id: q.id,
            selected_choice: selected.value
        });
    }

    renderConfirm();
    show('confirmScreen');
}

async function submitHandler() {
    const confirmed = confirm('回答を送信します。よろしいですか？');

    if (!confirmed) {
        return;
    }

    $('submitBtn').disabled = true;

    try {
        const data = await api({
            action: 'submit_answers',
            session_token: state.sessionToken,
            answers: state.answers
        });

        renderResult(data);
        show('resultScreen');
    } catch (e) {
        alert(e.message);
        $('submitBtn').disabled = false;
    }
}
