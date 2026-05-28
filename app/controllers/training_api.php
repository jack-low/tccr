<?php

declare(strict_types=1);

function handle_training_api(): void
{
    ensure_storage();
    migrate_training_versioning();

    if (($_GET['health'] ?? '') === '1') {
        json_response([
            'ok' => true,
            'message' => 'api.php reached',
            'time' => now_string()
        ]);
    }

    try {
        $input = read_json_request();
        $action = (string)($input['action'] ?? '');

        switch ($action) {
            case 'echo':
                action_echo($input);
                break;

            case 'training_config':
                action_training_config($input);
                break;

            case 'login':
                action_login($input);
                break;

            case 'video_completed':
                action_video_completed($input);
                break;

            case 'get_questions':
                action_get_questions($input);
                break;

            case 'submit_answers':
                action_submit_answers($input);
                break;

            case 'admin_overview':
                require_admin($input);
                action_admin_overview();
                break;

            case 'admin_results':
                require_admin($input);
                action_admin_results($input);
                break;

            case 'admin_trainings':
                require_admin($input);
                action_admin_trainings();
                break;

            case 'admin_training_detail':
                require_admin($input);
                action_admin_training_detail($input);
                break;

            case 'admin_training_versions':
                require_admin($input);
                action_admin_training_versions($input);
                break;

            case 'admin_training_version_detail':
                require_admin($input);
                action_admin_training_version_detail($input);
                break;

            case 'admin_create_training_version':
                require_admin($input);
                action_admin_create_training_version($input);
                break;

            case 'admin_update_training_version':
                require_admin($input);
                action_admin_update_training_version($input);
                break;

            case 'admin_publish_training_version':
                require_admin($input);
                action_admin_publish_training_version($input);
                break;

            case 'admin_archive_training_version':
                require_admin($input);
                action_admin_archive_training_version($input);
                break;

            case 'admin_save_training':
                require_admin($input);
                action_admin_save_training($input);
                break;

            case 'admin_save_question':
                require_admin($input);
                action_admin_save_question($input);
                break;

            case 'admin_delete_question':
                require_admin($input);
                action_admin_delete_question($input);
                break;

            case 'admin_import_questions_csv':
                require_admin($input);
                action_admin_import_questions_csv($input);
                break;

            case 'admin_csv_template':
                require_admin($input);
                action_admin_csv_template();
                break;

            case 'admin_save_video':
                require_admin($input);
                action_admin_save_video($input);
                break;

            default:
                json_response([
                    'ok' => false,
                    'error' => 'Unknown action',
                    'received_action' => $action
                ], 400);
        }
    } catch (Throwable $e) {
        json_response([
            'ok' => false,
            'error' => $e->getMessage(),
            'file' => basename($e->getFile()),
            'line' => $e->getLine()
        ], 500);
    }
}

function action_training_config(array $input): void
{
    $sessionToken = trim((string)($input['session_token'] ?? ''));
    $version = null;

    if ($sessionToken !== '') {
        $session = load_session($sessionToken);
        $version = find_training_version((string)($session['training_version_id'] ?? ''));
    }

    $version = $version ?: get_current_published_version();

    json_response([
        'ok' => true,
        'training_id' => (string)$version['training_id'],
        'training_version_id' => (string)$version['id'],
        'version_number' => (int)$version['version_number'],
        'version_name' => (string)($version['version_name'] ?? ''),
        'status' => (string)$version['status'],
        'config' => public_config_from_version($version),
        'settings' => version_settings($version)
    ]);
}

function action_echo(array $input): void
{
    json_response([
        'ok' => true,
        'message' => 'PHP API received JSON.',
        'method' => $_SERVER['REQUEST_METHOD'] ?? '',
        'received_at' => now_string(),
        'json' => $input,
        'server' => [
            'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
            'content_type' => $_SERVER['CONTENT_TYPE'] ?? ''
        ]
    ]);
}

function action_login(array $input): void
{
    $staffId = require_string($input, 'staff_id');
    $name = require_string($input, 'name');
    $departmentCode = require_string($input, 'department_code');
    $version = get_current_published_version();
    $settings = version_settings($version);

    if (!training_is_open($settings)) {
        json_response([
            'ok' => false,
            'error' => '現在は研修期間外です'
        ], 403);
    }

    $sessionToken = bin2hex(random_bytes(32));

    $session = [
        'session_token' => $sessionToken,
        'training_id' => (string)$version['training_id'],
        'training_version_id' => (string)$version['id'],
        'training_version_number' => (int)$version['version_number'],
        'staff_id' => $staffId,
        'name' => $name,
        'department_code' => $departmentCode,
        'video_watched' => false,
        'question_ids' => [],
        'status' => 'started',
        'started_at' => now_string(),
        'updated_at' => now_string()
    ];

    save_session($session);

    json_response([
        'ok' => true,
        'session_token' => $sessionToken,
        'training_id' => (string)$version['training_id'],
        'training_version_id' => (string)$version['id']
    ]);
}

function action_video_completed(array $input): void
{
    $sessionToken = require_string($input, 'session_token');
    $session = load_session($sessionToken);

    if (($session['status'] ?? '') === 'completed') {
        json_response([
            'ok' => false,
            'error' => 'このセッションはすでに完了しています'
        ], 409);
    }

    $session['video_watched'] = true;
    $session['status'] = 'video_completed';

    save_session($session);

    json_response(['ok' => true]);
}

function action_get_questions(array $input): void
{
    $sessionToken = require_string($input, 'session_token');
    $session = load_session($sessionToken);
    $version = find_training_version((string)($session['training_version_id'] ?? ''));

    if (!$version) {
        json_response(['ok' => false, 'error' => '研修バージョンが見つかりません'], 404);
    }

    $settings = version_settings($version);

    if (!training_is_open($settings)) {
        json_response([
            'ok' => false,
            'error' => '現在は研修期間外です'
        ], 403);
    }

    if (empty($session['video_watched'])) {
        json_response([
            'ok' => false,
            'error' => '動画視聴完了後に回答できます'
        ], 403);
    }

    if (($session['status'] ?? '') === 'completed') {
        json_response([
            'ok' => false,
            'error' => 'このセッションはすでに完了しています'
        ], 409);
    }

    $questions = get_version_questions($version);

    if (count($questions) === 0) {
        json_response([
            'ok' => false,
            'error' => '問題が登録されていません'
        ], 500);
    }

    if (empty($session['question_ids'])) {
        $selected = select_questions_with_ratio(
            $questions,
            (int)($settings['total_questions'] ?? 5),
            (float)($settings['true_false_ratio'] ?? 0.3)
        );

        $session['question_ids'] = array_map(fn(array $q): int => (int)$q['id'], $selected);
        $session['status'] = 'question_assigned';
        save_session($session);
    }

    $responseQuestions = [];

    foreach ($session['question_ids'] as $questionId) {
        $question = find_question_by_id($questions, (int)$questionId);

        if (!$question) {
            continue;
        }

        $type = (string)($question['type'] ?? 'choice4');

        $responseQuestions[] = [
            'id' => (int)$question['id'],
            'type' => $type,
            'question_text' => (string)($question['question_text'] ?? ''),
            'instruction_text' => $type === 'true_false'
                ? (string)($question['instruction_text'] ?? $settings['true_false_instruction'])
                : '',
            'statement_text' => (string)($question['statement_text'] ?? ''),
            'choices' => $question['choices'] ?? []
        ];
    }

    json_response([
        'ok' => true,
        'questions' => $responseQuestions
    ]);
}

function action_submit_answers(array $input): void
{
    $sessionToken = require_string($input, 'session_token');
    $answers = $input['answers'] ?? [];

    if (!is_array($answers) || count($answers) === 0) {
        json_response([
            'ok' => false,
            'error' => '回答がありません'
        ], 400);
    }

    $session = load_session($sessionToken);
    $version = find_training_version((string)($session['training_version_id'] ?? ''));

    if (!$version) {
        json_response(['ok' => false, 'error' => '研修バージョンが見つかりません'], 404);
    }

    if (($session['status'] ?? '') === 'completed') {
        json_response([
            'ok' => false,
            'error' => 'このセッションはすでに送信済みです'
        ], 409);
    }

    if (empty($session['question_ids']) || !is_array($session['question_ids'])) {
        json_response([
            'ok' => false,
            'error' => '出題情報がありません'
        ], 400);
    }

    $questions = get_version_questions($version);
    $expectedIds = array_map('intval', $session['question_ids']);
    $answerMap = [];

    foreach ($answers as $answer) {
        if (!is_array($answer)) {
            json_response(['ok' => false, 'error' => '回答形式が不正です'], 400);
        }

        $questionId = (int)($answer['question_id'] ?? 0);
        $selectedChoice = strtoupper(trim((string)($answer['selected_choice'] ?? '')));

        if (!in_array($questionId, $expectedIds, true)) {
            json_response(['ok' => false, 'error' => '不正な問題IDです'], 400);
        }

        if (isset($answerMap[$questionId])) {
            json_response(['ok' => false, 'error' => '重複した回答があります'], 400);
        }

        $answerMap[$questionId] = $selectedChoice;
    }

    foreach ($expectedIds as $expectedId) {
        if (!isset($answerMap[$expectedId])) {
            json_response(['ok' => false, 'error' => '未回答の設問があります'], 400);
        }
    }

    $correctCount = 0;
    $answerDetails = [];

    foreach ($expectedIds as $questionId) {
        $question = find_question_by_id($questions, $questionId);

        if (!$question) {
            json_response(['ok' => false, 'error' => '問題が見つかりません'], 400);
        }

        $selectedChoice = $answerMap[$questionId];
        $validChoices = array_keys($question['choices'] ?? []);

        if (!in_array($selectedChoice, $validChoices, true)) {
            json_response(['ok' => false, 'error' => '不正な選択肢です'], 400);
        }

        $correctChoice = strtoupper(trim((string)($question['correct_choice'] ?? '')));
        $isCorrect = $selectedChoice === $correctChoice;

        if ($isCorrect) {
            $correctCount++;
        }

        $answerDetails[] = [
            'question_id' => $questionId,
            'type' => (string)($question['type'] ?? 'choice4'),
            'question_text' => (string)($question['question_text'] ?? ''),
            'statement_text' => (string)($question['statement_text'] ?? ''),
            'selected_choice' => $selectedChoice,
            'correct_choice' => $correctChoice,
            'is_correct' => $isCorrect
        ];
    }

    $total = count($expectedIds);
    $score = (int)round(($correctCount / $total) * 100);
    $completedAt = now_string();

    $result = [
        'session_token' => $session['session_token'],
        'training_id' => $session['training_id'] ?? DEFAULT_TRAINING_ID,
        'training_version_id' => $session['training_version_id'] ?? DEFAULT_VERSION_ID,
        'training_version_number' => $session['training_version_number'] ?? (int)($version['version_number'] ?? 1),
        'staff_id' => $session['staff_id'],
        'name' => $session['name'],
        'department_code' => $session['department_code'] ?? '',
        'score' => $score,
        'correct_count' => $correctCount,
        'total_questions' => $total,
        'answers' => $answerDetails,
        'started_at' => $session['started_at'],
        'completed_at' => $completedAt,
        'updated_at' => $completedAt
    ];

    append_jsonl_locked(RESULTS_FILE, $result);

    $session['status'] = 'completed';
    $session['training_id'] = $session['training_id'] ?? DEFAULT_TRAINING_ID;
    $session['training_version_id'] = $session['training_version_id'] ?? DEFAULT_VERSION_ID;
    $session['department_code'] = $session['department_code'] ?? '';
    $session['score'] = $score;
    $session['correct_count'] = $correctCount;
    $session['total_questions'] = $total;
    $session['answers'] = $answerDetails;
    $session['completed_at'] = $completedAt;

    save_session($session);

    json_response([
        'ok' => true,
        'staff_id' => $session['staff_id'],
        'name' => $session['name'],
        'department_code' => $session['department_code'] ?? '',
        'training_version_id' => $session['training_version_id'] ?? DEFAULT_VERSION_ID,
        'training_version_number' => $session['training_version_number'] ?? (int)($version['version_number'] ?? 1),
        'score' => $score,
        'correct_count' => $correctCount,
        'total_questions' => $total,
        'completed_at' => $completedAt
    ]);
}

function action_admin_overview(): void
{
    $training = find_training(DEFAULT_TRAINING_ID);
    $versions = training_versions_for(DEFAULT_TRAINING_ID);
    $version = get_admin_edit_version(DEFAULT_TRAINING_ID);
    $questions = $version['questions'] ?? [];
    $settings = version_settings($version);
    $config = public_config_from_version($version);
    $results = read_jsonl_file(RESULTS_FILE);

    json_response([
        'ok' => true,
        'training' => $training,
        'trainings' => load_trainings(),
        'versions' => $versions,
        'selected_version' => $version,
        'config' => $config,
        'settings' => $settings,
        'questions' => $questions,
        'results_summary' => build_results_summary($results)
    ]);
}

function action_admin_results(array $input): void
{
    $results = filter_results(read_jsonl_file(RESULTS_FILE), $input);

    json_response([
        'ok' => true,
        'results' => $results,
        'summary' => build_results_summary($results)
    ]);
}

function action_admin_trainings(): void
{
    json_response([
        'ok' => true,
        'trainings' => attach_current_versions(load_trainings())
    ]);
}

function action_admin_training_detail(array $input): void
{
    $trainingId = (string)($input['training_id'] ?? DEFAULT_TRAINING_ID);
    $training = find_training($trainingId);

    if (!$training) {
        json_response(['ok' => false, 'error' => '研修が見つかりません'], 404);
    }

    json_response([
        'ok' => true,
        'training' => $training,
        'current_version' => find_training_version((string)$training['current_published_version_id'])
    ]);
}

function action_admin_training_versions(array $input): void
{
    $trainingId = (string)($input['training_id'] ?? DEFAULT_TRAINING_ID);

    json_response([
        'ok' => true,
        'versions' => training_versions_for($trainingId)
    ]);
}

function action_admin_training_version_detail(array $input): void
{
    $trainingId = (string)($input['training_id'] ?? DEFAULT_TRAINING_ID);
    $versionId = require_string($input, 'version_id');
    $version = find_training_version($versionId);

    if (!$version || (string)($version['training_id'] ?? '') !== $trainingId) {
        json_response(['ok' => false, 'error' => '研修バージョンが見つかりません'], 404);
    }

    json_response([
        'ok' => true,
        'version' => $version,
        'config' => public_config_from_version($version),
        'settings' => version_settings($version),
        'questions' => $version['questions'] ?? []
    ]);
}

function action_admin_create_training_version(array $input): void
{
    $trainingId = (string)($input['training_id'] ?? DEFAULT_TRAINING_ID);
    $sourceVersionId = (string)($input['source_version_id'] ?? '');

    if ($sourceVersionId === '') {
        $current = get_current_published_version($trainingId);
        $sourceVersionId = (string)$current['id'];
    }

    $version = create_draft_version($trainingId, $sourceVersionId, 'admin');

    json_response([
        'ok' => true,
        'version' => $version,
        'versions' => training_versions_for($trainingId)
    ]);
}

function action_admin_update_training_version(array $input): void
{
    $version = require_editable_admin_version($input);

    if (array_key_exists('version_name', $input)) {
        $version['version_name'] = trim((string)$input['version_name']);
    }

    replace_training_version($version);

    json_response([
        'ok' => true,
        'version' => $version
    ]);
}

function action_admin_publish_training_version(array $input): void
{
    $trainingId = (string)($input['training_id'] ?? DEFAULT_TRAINING_ID);
    $versionId = require_string($input, 'version_id');
    $version = find_training_version($versionId);

    if (!$version || (string)($version['training_id'] ?? '') !== $trainingId) {
        json_response(['ok' => false, 'error' => '研修バージョンが見つかりません'], 404);
    }

    if (($version['status'] ?? '') === 'published') {
        json_response(['ok' => false, 'error' => 'すでに公開中です'], 400);
    }

    $published = publish_training_version($trainingId, $versionId);

    json_response([
        'ok' => true,
        'version' => $published,
        'versions' => training_versions_for($trainingId)
    ]);
}

function action_admin_archive_training_version(array $input): void
{
    $trainingId = (string)($input['training_id'] ?? DEFAULT_TRAINING_ID);
    $versionId = require_string($input, 'version_id');
    $version = archive_training_version($trainingId, $versionId);

    json_response([
        'ok' => true,
        'version' => $version,
        'versions' => training_versions_for($trainingId)
    ]);
}

function action_admin_save_training(array $input): void
{
    $version = require_editable_admin_version($input);

    foreach ([
        'title',
        'subtitle',
        'description',
        'brandLabel',
        'departmentCodeLabel',
        'videoTitle',
        'videoLead',
        'videoPath',
        'quizTitle',
        'quizLead'
    ] as $key) {
        if (array_key_exists($key, $input)) {
            $version[$key] = trim((string)$input[$key]);
        }
    }

    $totalQuestions = (int)($input['total_questions'] ?? $version['total_questions'] ?? 5);
    $trueFalseRatio = (float)($input['true_false_ratio'] ?? $version['true_false_ratio'] ?? 0.3);

    $version['total_questions'] = max(1, min(100, $totalQuestions));
    $version['true_false_ratio'] = max(0, min(1, $trueFalseRatio));
    $version['true_false_instruction'] = trim((string)($input['true_false_instruction'] ?? $version['true_false_instruction'] ?? ''));
    $version['training_start_at'] = trim((string)($input['training_start_at'] ?? $version['training_start_at'] ?? ''));
    $version['training_end_at'] = trim((string)($input['training_end_at'] ?? $version['training_end_at'] ?? ''));
    $version['training_material_url'] = trim((string)($input['training_material_url'] ?? $version['training_material_url'] ?? ''));

    replace_training_version($version);

    json_response([
        'ok' => true,
        'version' => $version,
        'config' => public_config_from_version($version),
        'settings' => version_settings($version)
    ]);
}

function action_admin_save_question(array $input): void
{
    $version = require_editable_admin_version($input);
    $questions = $version['questions'] ?? [];
    $question = normalize_admin_question($input);
    $found = false;

    if ((int)$question['id'] === 0) {
        $ids = array_map(fn(array $q): int => (int)($q['id'] ?? 0), $questions);
        $question['id'] = count($ids) > 0 ? max($ids) + 1 : 1;
    }

    foreach ($questions as $index => $existing) {
        if ((int)($existing['id'] ?? 0) === (int)$question['id']) {
            $questions[$index] = $question;
            $found = true;
            break;
        }
    }

    if (!$found) {
        $questions[] = $question;
    }

    $version['questions'] = $questions;
    replace_training_version($version);

    json_response([
        'ok' => true,
        'question' => $question,
        'version' => $version,
        'questions' => $version['questions']
    ]);
}

function action_admin_delete_question(array $input): void
{
    $version = require_editable_admin_version($input);
    $questionId = (int)($input['id'] ?? 0);

    if ($questionId <= 0) {
        json_response(['ok' => false, 'error' => '問題IDが不正です'], 400);
    }

    $questions = array_values(array_filter(
        $version['questions'] ?? [],
        fn(array $q): bool => (int)($q['id'] ?? 0) !== $questionId
    ));

    $version['questions'] = $questions;
    replace_training_version($version);

    json_response([
        'ok' => true,
        'questions' => $questions
    ]);
}

function action_admin_import_questions_csv(array $input): void
{
    $version = require_editable_admin_version($input);
    $csv = (string)($input['csv'] ?? '');
    $mode = (string)($input['mode'] ?? 'append');
    $imported = parse_questions_csv($csv);

    if (count($imported) === 0) {
        json_response(['ok' => false, 'error' => '取り込める問題がありません'], 400);
    }

    $questions = $mode === 'replace' ? [] : ($version['questions'] ?? []);
    $ids = array_map(fn(array $q): int => (int)($q['id'] ?? 0), $questions);
    $nextId = count($ids) > 0 ? max($ids) + 1 : 1;

    foreach ($imported as $question) {
        if ((int)$question['id'] === 0) {
            $question['id'] = $nextId++;
        }

        $questions[] = $question;
    }

    $version['questions'] = $questions;
    replace_training_version($version);

    json_response([
        'ok' => true,
        'imported_count' => count($imported),
        'version' => $version,
        'questions' => $version['questions']
    ]);
}

function action_admin_csv_template(): void
{
    json_response([
        'ok' => true,
        'filename' => 'tccr-question-template.csv',
        'csv' => implode("\n", [
            'id,type,question_text,statement_text,choice_a,choice_b,choice_c,choice_d,correct_choice,explanation,is_active',
            ',choice4,研修内容として正しいものはどれですか？,,選択肢A,選択肢B,選択肢C,選択肢D,A,解説,true',
            ',true_false,,判断対象文をここに入力,○,×,,,O,解説,true'
        ]) . "\n"
    ]);
}

function action_admin_save_video(array $input): void
{
    $version = require_editable_admin_version($input);
    $filename = basename((string)($input['filename'] ?? 'training.mp4'));
    $dataUrl = (string)($input['data_url'] ?? '');

    if (!preg_match('/\.mp4$/i', $filename)) {
        json_response(['ok' => false, 'error' => 'MP4ファイルのみ登録できます'], 400);
    }

    if (!preg_match('/^data:video\/mp4;base64,(.+)$/', $dataUrl, $matches)) {
        json_response(['ok' => false, 'error' => '動画データが不正です'], 400);
    }

    $binary = base64_decode($matches[1], true);

    if ($binary === false || $binary === '') {
        json_response(['ok' => false, 'error' => '動画データを復号できません'], 400);
    }

    ensure_storage();
    $path = VIDEO_DIR . '/' . $filename;
    file_put_contents($path, $binary, LOCK_EX);

    $version['videoPath'] = 'videos/' . $filename;
    replace_training_version($version);

    json_response([
        'ok' => true,
        'videoPath' => $version['videoPath'],
        'version' => $version
    ]);
}

function normalize_admin_question(array $input): array
{
    $type = (string)($input['type'] ?? 'choice4');

    if (!in_array($type, ['choice4', 'true_false'], true)) {
        json_response(['ok' => false, 'error' => '問題種別が不正です'], 400);
    }

    $correctChoice = strtoupper(trim((string)($input['correct_choice'] ?? '')));

    if ($type === 'true_false') {
        $choices = ['O' => '○', 'X' => '×'];

        if (!in_array($correctChoice, ['O', 'X'], true)) {
            json_response(['ok' => false, 'error' => '○×問題の正解は O または X です'], 400);
        }

        $statementText = trim((string)($input['statement_text'] ?? ''));

        if ($statementText === '') {
            json_response(['ok' => false, 'error' => '判断対象文は必須です'], 400);
        }

        return [
            'id' => (int)($input['id'] ?? 0),
            'type' => $type,
            'instruction_text' => trim((string)($input['instruction_text'] ?? '')),
            'statement_text' => $statementText,
            'choices' => $choices,
            'correct_choice' => $correctChoice,
            'explanation' => trim((string)($input['explanation'] ?? '')),
            'is_active' => filter_var($input['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN)
        ];
    }

    $questionText = trim((string)($input['question_text'] ?? ''));
    $choices = $input['choices'] ?? [];

    if ($questionText === '') {
        json_response(['ok' => false, 'error' => '設問文は必須です'], 400);
    }

    foreach (['A', 'B', 'C', 'D'] as $key) {
        $choices[$key] = trim((string)($choices[$key] ?? ''));

        if ($choices[$key] === '') {
            json_response(['ok' => false, 'error' => '4択の選択肢はすべて必須です'], 400);
        }
    }

    if (!in_array($correctChoice, ['A', 'B', 'C', 'D'], true)) {
        json_response(['ok' => false, 'error' => '4択問題の正解は A/B/C/D です'], 400);
    }

    return [
        'id' => (int)($input['id'] ?? 0),
        'type' => $type,
        'question_text' => $questionText,
        'choices' => [
            'A' => $choices['A'],
            'B' => $choices['B'],
            'C' => $choices['C'],
            'D' => $choices['D']
        ],
        'correct_choice' => $correctChoice,
        'explanation' => trim((string)($input['explanation'] ?? '')),
        'is_active' => filter_var($input['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN)
    ];
}

function parse_questions_csv(string $csv): array
{
    $rows = array_map('str_getcsv', preg_split('/\r\n|\r|\n/', trim($csv)) ?: []);

    if (count($rows) < 2) {
        return [];
    }

    $headers = array_map(fn(string $value): string => trim($value), array_shift($rows));
    $questions = [];

    foreach ($rows as $row) {
        if (count(array_filter($row, fn(string $value): bool => trim($value) !== '')) === 0) {
            continue;
        }

        $record = [];

        foreach ($headers as $index => $header) {
            $record[$header] = $row[$index] ?? '';
        }

        $type = trim((string)($record['type'] ?? 'choice4'));

        $questions[] = normalize_admin_question([
            'id' => (int)($record['id'] ?? 0),
            'type' => $type,
            'question_text' => $record['question_text'] ?? '',
            'statement_text' => $record['statement_text'] ?? '',
            'choices' => [
                'A' => $record['choice_a'] ?? '',
                'B' => $record['choice_b'] ?? '',
                'C' => $record['choice_c'] ?? '',
                'D' => $record['choice_d'] ?? ''
            ],
            'correct_choice' => $record['correct_choice'] ?? '',
            'explanation' => $record['explanation'] ?? '',
            'is_active' => $record['is_active'] ?? true
        ]);
    }

    return $questions;
}

function build_results_summary(array $results): array
{
    $total = count($results);
    $completedByDate = [];
    $completedByDepartment = [];
    $completedByVersion = [];
    $scoreBuckets = [
        '0-59' => 0,
        '60-79' => 0,
        '80-100' => 0
    ];
    $scoreTotal = 0;

    foreach ($results as $result) {
        $score = (int)($result['score'] ?? 0);
        $scoreTotal += $score;
        $departmentCode = (string)($result['department_code'] ?? '');
        $versionId = (string)($result['training_version_id'] ?? DEFAULT_VERSION_ID);

        $completedByDepartment[$departmentCode !== '' ? $departmentCode : '未設定'] = ($completedByDepartment[$departmentCode !== '' ? $departmentCode : '未設定'] ?? 0) + 1;
        $completedByVersion[$versionId] = ($completedByVersion[$versionId] ?? 0) + 1;

        if ($score < 60) {
            $scoreBuckets['0-59']++;
        } elseif ($score < 80) {
            $scoreBuckets['60-79']++;
        } else {
            $scoreBuckets['80-100']++;
        }

        $date = substr((string)($result['completed_at'] ?? ''), 0, 10);

        if ($date !== '') {
            $completedByDate[$date] = ($completedByDate[$date] ?? 0) + 1;
        }
    }

    ksort($completedByDate);
    ksort($completedByDepartment);
    ksort($completedByVersion);

    return [
        'total_completed' => $total,
        'average_score' => $total > 0 ? round($scoreTotal / $total, 1) : 0,
        'score_buckets' => $scoreBuckets,
        'completed_by_date' => $completedByDate,
        'completed_by_department' => $completedByDepartment,
        'completed_by_version' => $completedByVersion
    ];
}

function filter_results(array $results, array $input): array
{
    $departmentCode = trim((string)($input['department_code'] ?? ''));
    $versionId = trim((string)($input['training_version_id'] ?? ''));

    return array_values(array_filter($results, function (array $result) use ($departmentCode, $versionId): bool {
        if ($departmentCode !== '' && (string)($result['department_code'] ?? '') !== $departmentCode) {
            return false;
        }

        if ($versionId !== '' && (string)($result['training_version_id'] ?? '') !== $versionId) {
            return false;
        }

        return true;
    }));
}

function require_admin(array $input): void
{
    $settings = load_settings();
    $expected = (string)($settings['admin_token'] ?? 'local-admin');
    $provided = (string)($input['admin_token'] ?? ($_SERVER['HTTP_X_ADMIN_TOKEN'] ?? ''));

    if ($expected === '') {
        return;
    }

    if (!hash_equals($expected, $provided)) {
        json_response([
            'ok' => false,
            'error' => '管理者権限が必要です'
        ], 403);
    }
}

function training_versions_for(string $trainingId): array
{
    $versions = array_values(array_filter(
        load_training_versions(),
        fn(array $version): bool => (string)($version['training_id'] ?? '') === $trainingId
    ));

    usort($versions, fn(array $a, array $b): int => (int)($b['version_number'] ?? 0) <=> (int)($a['version_number'] ?? 0));

    return $versions;
}

function attach_current_versions(array $trainings): array
{
    foreach ($trainings as $index => $training) {
        $trainings[$index]['current_version'] = find_training_version((string)($training['current_published_version_id'] ?? ''));
    }

    return $trainings;
}

function get_admin_edit_version(string $trainingId): array
{
    foreach (training_versions_for($trainingId) as $version) {
        if (($version['status'] ?? '') === 'draft') {
            return $version;
        }
    }

    return get_current_published_version($trainingId);
}

function require_editable_admin_version(array $input): array
{
    $trainingId = (string)($input['training_id'] ?? DEFAULT_TRAINING_ID);
    $versionId = (string)($input['version_id'] ?? '');
    $version = $versionId !== '' ? find_training_version($versionId) : get_admin_edit_version($trainingId);

    if (!$version || (string)($version['training_id'] ?? '') !== $trainingId) {
        json_response(['ok' => false, 'error' => '研修バージョンが見つかりません'], 404);
    }

    if (($version['status'] ?? '') !== 'draft') {
        json_response([
            'ok' => false,
            'error' => '公開済みまたはアーカイブ済みのバージョンは直接編集できません。新しい draft を作成してください。'
        ], 409);
    }

    return $version;
}

function training_is_open(array $settings): bool
{
    $now = time();
    $start = trim((string)($settings['training_start_at'] ?? ''));
    $end = trim((string)($settings['training_end_at'] ?? ''));

    if ($start !== '' && strtotime($start) !== false && $now < strtotime($start)) {
        return false;
    }

    if ($end !== '' && strtotime($end) !== false && $now > strtotime($end)) {
        return false;
    }

    return true;
}
