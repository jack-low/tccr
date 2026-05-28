<?php

declare(strict_types=1);

const DEFAULT_TRAINING_ID = 'training-default';
const DEFAULT_VERSION_ID = 'training-default-v1';

function migrate_training_versioning(): void
{
    ensure_storage();

    $settings = load_settings();

    if (empty($settings['admin_token'])) {
        $settings['admin_token'] = 'change-me-before-use';
        save_settings($settings);
    }

    $trainings = load_trainings();
    $versions = load_training_versions();

    if ($trainings === [] || $versions === []) {
        $config = load_public_config();
        $questions = load_all_questions();

        $version = [
            'id' => DEFAULT_VERSION_ID,
            'training_id' => DEFAULT_TRAINING_ID,
            'version_number' => 1,
            'version_name' => 'version 1',
            'status' => 'published',
            'title' => (string)($config['title'] ?? '簡易研修CBT'),
            'subtitle' => (string)($config['subtitle'] ?? ''),
            'description' => (string)($config['description'] ?? ''),
            'brandLabel' => (string)($config['brandLabel'] ?? ''),
            'departmentCodeLabel' => (string)($config['departmentCodeLabel'] ?? '所属コード'),
            'videoTitle' => (string)($config['videoTitle'] ?? '研修動画'),
            'videoLead' => (string)($config['videoLead'] ?? ''),
            'videoPath' => (string)($config['videoPath'] ?? 'videos/training.mp4'),
            'quizTitle' => (string)($config['quizTitle'] ?? '確認テスト'),
            'quizLead' => (string)($config['quizLead'] ?? ''),
            'training_material_url' => (string)($settings['training_material_url'] ?? ''),
            'training_start_at' => (string)($settings['training_start_at'] ?? ''),
            'training_end_at' => (string)($settings['training_end_at'] ?? ''),
            'total_questions' => (int)($settings['total_questions'] ?? 5),
            'true_false_ratio' => (float)($settings['true_false_ratio'] ?? 0.3),
            'true_false_instruction' => (string)($settings['true_false_instruction'] ?? ''),
            'questions' => $questions,
            'published_at' => now_string(),
            'created_by' => 'migration',
            'created_at' => now_string(),
            'updated_at' => now_string()
        ];

        $training = [
            'id' => DEFAULT_TRAINING_ID,
            'code' => 'default',
            'title' => $version['title'],
            'current_published_version_id' => DEFAULT_VERSION_ID,
            'created_at' => now_string(),
            'updated_at' => now_string()
        ];

        save_trainings([$training]);
        save_training_versions([$version]);
    }

    migrate_session_files();
    migrate_results_file();
}

function migrate_session_files(): void
{
    if (!is_dir(SESSION_DIR)) {
        return;
    }

    foreach (glob(SESSION_DIR . '/*.json') ?: [] as $path) {
        $session = read_json_file($path);

        if ($session === []) {
            continue;
        }

        $changed = false;

        if (empty($session['training_id'])) {
            $session['training_id'] = DEFAULT_TRAINING_ID;
            $changed = true;
        }

        if (empty($session['training_version_id'])) {
            $session['training_version_id'] = DEFAULT_VERSION_ID;
            $changed = true;
        }

        if (!array_key_exists('department_code', $session)) {
            $session['department_code'] = '';
            $changed = true;
        }

        if ($changed) {
            write_json_file_locked($path, $session);
        }
    }
}

function migrate_results_file(): void
{
    $results = read_jsonl_file(RESULTS_FILE);

    if ($results === []) {
        return;
    }

    $changed = false;

    foreach ($results as $index => $result) {
        if (empty($result['training_id'])) {
            $results[$index]['training_id'] = DEFAULT_TRAINING_ID;
            $changed = true;
        }

        if (empty($result['training_version_id'])) {
            $results[$index]['training_version_id'] = DEFAULT_VERSION_ID;
            $changed = true;
        }

        if (!array_key_exists('department_code', $result)) {
            $results[$index]['department_code'] = '';
            $changed = true;
        }
    }

    if (!$changed) {
        return;
    }

    $fp = fopen(RESULTS_FILE, 'c+');

    if (!$fp) {
        throw new RuntimeException('結果ファイルを開けません');
    }

    flock($fp, LOCK_EX);
    ftruncate($fp, 0);
    rewind($fp);

    foreach ($results as $result) {
        fwrite($fp, json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL);
    }

    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

function find_training(string $trainingId): ?array
{
    foreach (load_trainings() as $training) {
        if ((string)($training['id'] ?? '') === $trainingId) {
            return $training;
        }
    }

    return null;
}

function find_training_version(string $versionId): ?array
{
    foreach (load_training_versions() as $version) {
        if ((string)($version['id'] ?? '') === $versionId) {
            return $version;
        }
    }

    return null;
}

function get_current_published_version(?string $trainingId = null): array
{
    migrate_training_versioning();

    $trainingId = $trainingId ?: DEFAULT_TRAINING_ID;
    $training = find_training($trainingId);

    if (!$training) {
        json_response(['ok' => false, 'error' => '研修が見つかりません'], 404);
    }

    $version = find_training_version((string)$training['current_published_version_id']);

    if (!$version || ($version['status'] ?? '') !== 'published') {
        json_response(['ok' => false, 'error' => '公開中の研修バージョンがありません'], 404);
    }

    return $version;
}

function get_version_questions(array $version): array
{
    return array_values(array_filter($version['questions'] ?? [], function (array $q): bool {
        return !empty($q['is_active']);
    }));
}

function public_config_from_version(array $version): array
{
    $base = load_public_config();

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
        if (array_key_exists($key, $version)) {
            $base[$key] = $version[$key];
        }
    }

    return $base;
}

function version_settings(array $version): array
{
    return [
        'total_questions' => (int)($version['total_questions'] ?? 5),
        'true_false_ratio' => (float)($version['true_false_ratio'] ?? 0.3),
        'true_false_instruction' => (string)($version['true_false_instruction'] ?? ''),
        'training_start_at' => (string)($version['training_start_at'] ?? ''),
        'training_end_at' => (string)($version['training_end_at'] ?? ''),
        'training_material_url' => (string)($version['training_material_url'] ?? '')
    ];
}

function create_draft_version(string $trainingId, string $sourceVersionId, string $createdBy = 'admin'): array
{
    $versions = load_training_versions();
    $source = find_training_version($sourceVersionId);

    if (!$source || (string)($source['training_id'] ?? '') !== $trainingId) {
        json_response(['ok' => false, 'error' => 'コピー元バージョンが見つかりません'], 404);
    }

    $numbers = array_map(
        fn(array $version): int => (int)($version['version_number'] ?? 0),
        array_filter($versions, fn(array $version): bool => (string)($version['training_id'] ?? '') === $trainingId)
    );
    $nextNumber = count($numbers) > 0 ? max($numbers) + 1 : 1;
    $newVersion = $source;
    $newVersion['id'] = $trainingId . '-v' . $nextNumber . '-' . bin2hex(random_bytes(3));
    $newVersion['version_number'] = $nextNumber;
    $newVersion['version_name'] = 'version ' . $nextNumber;
    $newVersion['status'] = 'draft';
    $newVersion['published_at'] = '';
    $newVersion['created_by'] = $createdBy;
    $newVersion['created_at'] = now_string();
    $newVersion['updated_at'] = now_string();

    $versions[] = $newVersion;
    save_training_versions($versions);

    return $newVersion;
}

function replace_training_version(array $updatedVersion): void
{
    $versions = load_training_versions();
    $found = false;

    foreach ($versions as $index => $version) {
        if ((string)($version['id'] ?? '') === (string)$updatedVersion['id']) {
            $updatedVersion['updated_at'] = now_string();
            $versions[$index] = $updatedVersion;
            $found = true;
            break;
        }
    }

    if (!$found) {
        json_response(['ok' => false, 'error' => '研修バージョンが見つかりません'], 404);
    }

    save_training_versions($versions);
}

function publish_training_version(string $trainingId, string $versionId): array
{
    $trainings = load_trainings();
    $versions = load_training_versions();
    $published = null;

    foreach ($versions as $index => $version) {
        if ((string)($version['training_id'] ?? '') !== $trainingId) {
            continue;
        }

        if ((string)($version['id'] ?? '') === $versionId) {
            validate_publishable_version($version);
            $versions[$index]['status'] = 'published';
            $versions[$index]['published_at'] = now_string();
            $versions[$index]['updated_at'] = now_string();
            $published = $versions[$index];
            continue;
        }

        if (($version['status'] ?? '') === 'published') {
            $versions[$index]['status'] = 'archived';
            $versions[$index]['updated_at'] = now_string();
        }
    }

    if (!$published) {
        json_response(['ok' => false, 'error' => '公開対象バージョンが見つかりません'], 404);
    }

    foreach ($trainings as $index => $training) {
        if ((string)($training['id'] ?? '') === $trainingId) {
            $trainings[$index]['title'] = (string)$published['title'];
            $trainings[$index]['current_published_version_id'] = $versionId;
            $trainings[$index]['updated_at'] = now_string();
        }
    }

    save_training_versions($versions);
    save_trainings($trainings);

    sync_legacy_files_from_version($published);

    return $published;
}

function archive_training_version(string $trainingId, string $versionId): array
{
    $version = find_training_version($versionId);

    if (!$version || (string)($version['training_id'] ?? '') !== $trainingId) {
        json_response(['ok' => false, 'error' => '研修バージョンが見つかりません'], 404);
    }

    if (($version['status'] ?? '') === 'published') {
        json_response(['ok' => false, 'error' => '現在公開中のバージョンは直接アーカイブできません'], 400);
    }

    $version['status'] = 'archived';
    replace_training_version($version);

    return $version;
}

function sync_legacy_files_from_version(array $version): void
{
    save_public_config(public_config_from_version($version));

    $settings = load_settings();
    $settings['total_questions'] = (int)($version['total_questions'] ?? 5);
    $settings['true_false_ratio'] = (float)($version['true_false_ratio'] ?? 0.3);
    $settings['true_false_instruction'] = (string)($version['true_false_instruction'] ?? '');
    $settings['training_start_at'] = (string)($version['training_start_at'] ?? '');
    $settings['training_end_at'] = (string)($version['training_end_at'] ?? '');
    $settings['training_material_url'] = (string)($version['training_material_url'] ?? '');
    save_settings($settings);
    save_questions($version['questions'] ?? []);
}

function validate_publishable_version(array $version): void
{
    if (trim((string)($version['title'] ?? '')) === '') {
        json_response(['ok' => false, 'error' => 'タイトルは必須です'], 400);
    }

    if (trim((string)($version['videoPath'] ?? '')) === '') {
        json_response(['ok' => false, 'error' => '動画パスは必須です'], 400);
    }

    if (count(get_version_questions($version)) === 0) {
        json_response(['ok' => false, 'error' => '有効な問題が必要です'], 400);
    }
}
