# 開発環境構築手順

## 技術構成

- Web サーバー: Nginx
- バックエンド: PHP 8.3 FPM
- フロントエンド: HTML / CSS / Vanilla JavaScript ES Modules
- 永続化: `data/*.json`、`data/*.jsonl`、`data/sessions/*.json`
- DB / ORM: 不使用
- マイグレーション方式: 起動時/API実行時に JSON ファイルを非破壊で補完する軽量マイグレーション
- テスト: `tests/run-tests.php`
- Lint: `php -l`、`node --check`、JSON parse、`nginx -t`

## 起動

Windows 側で Docker CLI が見つからない場合、この環境では WSL 側の Docker を使用します。

```bash
cd /mnt/c/WorkSpace/Projects/tccr
mkdir -p data/sessions public/videos
touch data/results.jsonl
chmod -R 777 data
docker compose up -d --force-recreate
```

Windows から開く URL:

```txt
http://localhost:8080/
http://localhost:8080/admin.html
```

## 検査

```bash
docker compose run --rm php sh -lc "php -l /var/www/html/public/api.php && php -l /var/www/html/app/bootstrap.php && php -l /var/www/html/app/http.php && php -l /var/www/html/app/storage.php && php -l /var/www/html/app/versioning.php && php -l /var/www/html/app/controllers/training_api.php && php -l /var/www/html/app/services/question_selector.php"
node --check public/js/main.js
node --check public/js/admin.js
node -e "JSON.parse(require('fs').readFileSync('data/questions.json','utf8')); JSON.parse(require('fs').readFileSync('data/settings.json','utf8')); JSON.parse(require('fs').readFileSync('public/config.json','utf8'))"
docker compose exec -T nginx nginx -t
docker compose run --rm php php /var/www/html/tests/run-tests.php
```

## 研修データ

- `data/trainings.json`: 研修マスタ
- `data/training_versions.json`: 研修バージョン
- `data/questions.json`: 互換用の旧問題マスタ。移行時に version 1 へコピーされる
- `data/settings.json`: 互換用の旧設定。移行時に version 1 へコピーされる
- `public/config.json`: 互換用の旧画面設定。移行時に version 1 へコピーされる
- `data/results.jsonl`: 受講結果。`training_version_id` を保持する。公開リポジトリでは空にする
- `data/sessions/*.json`: 受講中/完了セッション。`training_version_id` を保持する

## 公開用データ

このリポジトリでは実データ、受講結果、セッション、実研修動画を含めない。サンプルデータは `samples/` を参照する。管理トークンの初期値 `change-me-before-use` はサンプル用プレースホルダーであり、運用時は必ず変更する。
