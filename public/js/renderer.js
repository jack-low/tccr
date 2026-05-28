import { $, escapeHtml } from './dom.js';
import { state } from './state.js';
import { loadTemplate, applyTemplate } from './template.js';

const templates = {};

export async function loadTemplates() {
    templates.app = await loadTemplate('/templates/app.html');
    templates.choice4Question = await loadTemplate('/templates/choice4-question.html');
    templates.trueFalseQuestion = await loadTemplate('/templates/true-false-question.html');
    templates.choice = await loadTemplate('/templates/choice.html');
    templates.confirmItem = await loadTemplate('/templates/confirm-item.html');
    templates.result = await loadTemplate('/templates/result.html');
}

export function renderApp() {
    const config = state.config;

    $('app').innerHTML = applyTemplate(templates.app, {
        title: config.title,
        subtitle: config.subtitle,
        description: config.description,
        brandLabel: config.brandLabel,
        loginTitle: config.loginTitle,
        loginLead: config.loginLead,
        staffIdLabel: config.staffIdLabel,
        nameLabel: config.nameLabel,
        departmentCodeLabel: config.departmentCodeLabel ?? '所属コード',
        startButton: config.startButton,
        videoTitle: config.videoTitle,
        videoLead: config.videoLead,
        videoPath: config.videoPath,
        videoMessage: config.videoMessage,
        toQuizButton: config.toQuizButton,
        quizTitle: config.quizTitle,
        quizLead: config.quizLead,
        confirmButton: config.confirmButton,
        confirmTitle: config.confirmTitle,
        confirmLead: config.confirmLead,
        backButton: config.backButton,
        submitButton: config.submitButton,
        resultTitle: config.resultTitle
    });
}

export function renderQuiz() {
    const form = $('quizForm');

    const html = state.questions.map((q, index) => {
        const choicesHtml = renderChoices(q);

        if (q.type === 'true_false') {
            return applyTemplate(
                templates.trueFalseQuestion,
                {
                    number: index + 1,
                    instructionText: q.instruction_text,
                    statementText: q.statement_text,
                    choicesHtml
                },
                { rawKeys: ['choicesHtml'] }
            );
        }

        return applyTemplate(
            templates.choice4Question,
            {
                number: index + 1,
                questionText: q.question_text,
                choicesHtml
            },
            { rawKeys: ['choicesHtml'] }
        );
    }).join('');

    form.innerHTML = html;
}

function renderChoices(q) {
    return Object.entries(q.choices).map(([key, text]) => {
        return applyTemplate(templates.choice, {
            questionId: q.id,
            choiceKey: key,
            choiceLabel: choiceLabel(key, text)
        });
    }).join('');
}

function choiceLabel(key, text) {
    if (key === 'O') return `○. ${text}`;
    if (key === 'X') return `×. ${text}`;
    return `${key}. ${text}`;
}

export function renderConfirm() {
    const list = $('confirmList');

    const html = state.answers.map((a, index) => {
        const q = state.questions.find(item => item.id === a.question_id);

        const title = q.type === 'true_false'
            ? `「${q.statement_text}」`
            : q.question_text;

        return applyTemplate(templates.confirmItem, {
            number: index + 1,
            title,
            answer: displayAnswer(a.selected_choice)
        });
    }).join('');

    list.innerHTML = html;
}

function displayAnswer(choice) {
    if (choice === 'O') return '○';
    if (choice === 'X') return '×';
    return choice;
}

export function renderResult(data) {
    $('result').innerHTML = applyTemplate(templates.result, {
        staffId: data.staff_id,
        name: data.name,
        departmentCode: data.department_code ?? '',
        trainingVersion: data.training_version_number ? `version ${data.training_version_number}` : data.training_version_id ?? '',
        score: data.score,
        correctCount: data.correct_count,
        totalQuestions: data.total_questions,
        completedAt: data.completed_at,
        completeMessage: state.config.completeMessage
    });
}

export function renderFatalError(error) {
    const message = escapeHtml(error?.message ?? String(error));

    document.getElementById('app').innerHTML = `
        <section class="panel error-panel">
            <span class="eyebrow">ERROR</span>
            <h1>初期化に失敗しました</h1>
            <p>${message}</p>
            <p class="muted">ファイル拡張子、テンプレート配置、Dockerのvolumeを確認してください。</p>
        </section>
    `;
}
