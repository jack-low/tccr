<?php

declare(strict_types=1);

const DATA_DIR = __DIR__ . '/../data';
const SESSION_DIR = DATA_DIR . '/sessions';
const QUESTIONS_FILE = DATA_DIR . '/questions.json';
const RESULTS_FILE = DATA_DIR . '/results.jsonl';
const SETTINGS_FILE = DATA_DIR . '/settings.json';
const TRAININGS_FILE = DATA_DIR . '/trainings.json';
const TRAINING_VERSIONS_FILE = DATA_DIR . '/training_versions.json';
const CONFIG_FILE = __DIR__ . '/../public/config.json';
const VIDEO_DIR = __DIR__ . '/../public/videos';

function ensure_storage(): void
{
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0777, true);
    }

    if (!is_dir(SESSION_DIR)) {
        mkdir(SESSION_DIR, 0777, true);
    }

    if (!file_exists(RESULTS_FILE)) {
        file_put_contents(RESULTS_FILE, '');
    }

    if (!is_dir(VIDEO_DIR)) {
        mkdir(VIDEO_DIR, 0777, true);
    }
}

function read_json_file(string $path, array $default = []): array
{
    if (!file_exists($path)) {
        return $default;
    }

    $fp = fopen($path, 'r');

    if (!$fp) {
        return $default;
    }

    flock($fp, LOCK_SH);
    $json = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    if ($json === false || trim($json) === '') {
        return $default;
    }

    $data = json_decode($json, true);

    return is_array($data) ? $data : $default;
}

function write_json_file_locked(string $path, array $data): void
{
    $fp = fopen($path, 'c+');

    if (!$fp) {
        throw new RuntimeException('ファイルを開けません: ' . $path);
    }

    flock($fp, LOCK_EX);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

function append_jsonl_locked(string $path, array $record): void
{
    $fp = fopen($path, 'a');

    if (!$fp) {
        throw new RuntimeException('ログファイルを開けません: ' . $path);
    }

    flock($fp, LOCK_EX);
    fwrite($fp, json_encode($record, JSON_UNESCAPED_UNICODE) . PHP_EOL);
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

function read_jsonl_file(string $path): array
{
    if (!file_exists($path)) {
        return [];
    }

    $fp = fopen($path, 'r');

    if (!$fp) {
        return [];
    }

    flock($fp, LOCK_SH);
    $records = [];

    while (($line = fgets($fp)) !== false) {
        $line = trim($line);

        if ($line === '') {
            continue;
        }

        $record = json_decode($line, true);

        if (is_array($record)) {
            $records[] = $record;
        }
    }

    flock($fp, LOCK_UN);
    fclose($fp);

    return $records;
}

function session_path(string $sessionToken): string
{
    if (!preg_match('/^[a-f0-9]{64}$/', $sessionToken)) {
        json_response([
            'ok' => false,
            'error' => '不正なセッショントークンです'
        ], 400);
    }

    return SESSION_DIR . '/' . $sessionToken . '.json';
}

function load_session(string $sessionToken): array
{
    $path = session_path($sessionToken);

    if (!file_exists($path)) {
        json_response([
            'ok' => false,
            'error' => 'セッションが存在しません'
        ], 401);
    }

    $session = read_json_file($path);

    if ($session === []) {
        json_response([
            'ok' => false,
            'error' => 'セッションデータを読み込めません'
        ], 500);
    }

    return $session;
}

function save_session(array $session): void
{
    if (empty($session['session_token'])) {
        throw new RuntimeException('セッショントークンがありません');
    }

    $session['updated_at'] = now_string();
    write_json_file_locked(session_path((string)$session['session_token']), $session);
}

function load_settings(): array
{
    return read_json_file(SETTINGS_FILE, [
        'total_questions' => 5,
        'true_false_ratio' => 0.3,
        'true_false_instruction' => '動画の内容を示す設問文として、正しいものを○、誤っているものは×と回答してください。',
        'training_start_at' => '',
        'training_end_at' => '',
        'training_material_url' => '',
        'admin_token' => 'change-me-before-use'
    ]);
}

function save_settings(array $settings): void
{
    write_json_file_locked(SETTINGS_FILE, $settings);
}

function load_public_config(): array
{
    return read_json_file(CONFIG_FILE, []);
}

function save_public_config(array $config): void
{
    write_json_file_locked(CONFIG_FILE, $config);
}

function load_questions(): array
{
    $questions = read_json_file(QUESTIONS_FILE, []);

    return array_values(array_filter($questions, function (array $q): bool {
        return !empty($q['is_active']);
    }));
}

function load_all_questions(): array
{
    return read_json_file(QUESTIONS_FILE, []);
}

function save_questions(array $questions): void
{
    usort($questions, fn(array $a, array $b): int => (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
    write_json_file_locked(QUESTIONS_FILE, array_values($questions));
}

function load_trainings(): array
{
    return read_json_file(TRAININGS_FILE, []);
}

function save_trainings(array $trainings): void
{
    write_json_file_locked(TRAININGS_FILE, array_values($trainings));
}

function load_training_versions(): array
{
    return read_json_file(TRAINING_VERSIONS_FILE, []);
}

function save_training_versions(array $versions): void
{
    write_json_file_locked(TRAINING_VERSIONS_FILE, array_values($versions));
}

function find_question_by_id(array $questions, int $id): ?array
{
    foreach ($questions as $q) {
        if ((int)($q['id'] ?? 0) === $id) {
            return $q;
        }
    }

    return null;
}
