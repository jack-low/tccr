<?php

declare(strict_types=1);

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function read_json_request(): array
{
    $rawBody = file_get_contents('php://input');

    if ($rawBody === false) {
        json_response([
            'ok' => false,
            'error' => 'リクエスト本文を読み込めません'
        ], 400);
    }

    if (trim($rawBody) === '') {
        return [];
    }

    $json = json_decode($rawBody, true);

    if (!is_array($json)) {
        json_response([
            'ok' => false,
            'error' => 'Invalid JSON: ' . json_last_error_msg(),
            'raw_body' => $rawBody
        ], 400);
    }

    return $json;
}

function now_string(): string
{
    return date('Y-m-d H:i:s');
}

function require_string(array $input, string $key): string
{
    $value = trim((string)($input[$key] ?? ''));

    if ($value === '') {
        json_response([
            'ok' => false,
            'error' => $key . ' は必須です'
        ], 400);
    }

    return $value;
}
