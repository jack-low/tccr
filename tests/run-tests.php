<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$backupDir = sys_get_temp_dir() . '/tccr-test-backup-' . bin2hex(random_bytes(4));
$paths = [
    TRAININGS_FILE,
    TRAINING_VERSIONS_FILE,
    SETTINGS_FILE,
    QUESTIONS_FILE,
    RESULTS_FILE,
    CONFIG_FILE
];

mkdir($backupDir, 0777, true);

foreach ($paths as $path) {
    if (file_exists($path)) {
        copy($path, $backupDir . '/' . md5($path));
    }
}

try {
    migrate_training_versioning();
    assert_true(file_exists(TRAININGS_FILE), 'trainings.json is created');
    assert_true(file_exists(TRAINING_VERSIONS_FILE), 'training_versions.json is created');

    $trainings = load_trainings();
    $versions = load_training_versions();
    assert_true(count($trainings) >= 1, 'training master exists');
    assert_true(count($versions) >= 1, 'training version exists');

    $training = $trainings[0];
    $published = find_training_version((string)$training['current_published_version_id']);
    assert_true($published !== null, 'current published version is resolvable');
    assert_same('published', (string)$published['status'], 'version 1 is published');
    assert_true((int)$published['version_number'] >= 1, 'published version has version number');

    foreach (read_jsonl_file(RESULTS_FILE) as $result) {
        assert_true(!empty($result['training_version_id']), 'existing result has training_version_id');
        assert_true(array_key_exists('department_code', $result), 'existing result has department_code');
    }

    assert_same('change-me-before-use', (string)load_settings()['admin_token'], 'sample admin token is placeholder');

    $draft = create_draft_version((string)$training['id'], (string)$published['id'], 'test');
    assert_same('draft', (string)$draft['status'], 'draft version can be created');
    assert_true((int)$draft['version_number'] !== (int)$published['version_number'], 'draft version number is unique');

    $draft['title'] = 'Test Draft Version';
    replace_training_version($draft);
    $updatedDraft = find_training_version((string)$draft['id']);
    assert_same('Test Draft Version', (string)$updatedDraft['title'], 'draft version can be edited');

    $publishedAgain = find_training_version((string)$published['id']);
    assert_same('published', (string)$publishedAgain['status'], 'published version remains protected before publish');

    $newPublished = publish_training_version((string)$training['id'], (string)$draft['id']);
    assert_same('published', (string)$newPublished['status'], 'draft can be published');

    $oldPublished = find_training_version((string)$published['id']);
    assert_same('archived', (string)$oldPublished['status'], 'old published version becomes archived');

    $current = get_current_published_version((string)$training['id']);
    assert_same((string)$draft['id'], (string)$current['id'], 'new enrollments use latest published version');

    $historyVersion = find_training_version((string)$oldPublished['id']);
    assert_true(count($historyVersion['questions'] ?? []) > 0, 'archived version keeps historical content');

    $republished = publish_training_version((string)$training['id'], (string)$oldPublished['id']);
    assert_same('published', (string)$republished['status'], 'archived version can be republished');

    echo "OK: training versioning tests passed\n";
} finally {
    foreach ($paths as $path) {
        $backupPath = $backupDir . '/' . md5($path);

        if (file_exists($backupPath)) {
            copy($backupPath, $path);
        }
    }
}

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('Assertion failed: ' . $message);
    }
}

function assert_same(string $expected, string $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException("Assertion failed: {$message}. Expected {$expected}, got {$actual}");
    }
}
