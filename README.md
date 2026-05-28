# 簡易研修CBTシステム

PHP + Vanilla JS + HTMLテンプレート + テキストファイル保存で動く、簡易研修動画CBTシステムです。

## 構成

- フロント: HTML / CSS / ES Modules JavaScript
- バックエンド: PHP 8.3 FPM
- Webサーバー: Nginx
- データ保存: JSON / JSONL / sessions/*.json
- DB: 不使用

## 起動手順

```bash
mkdir -p data/sessions public/videos
touch data/results.jsonl
chmod -R 777 data
docker compose up -d --force-recreate
```

ブラウザで開きます。

```txt
http://localhost:8080
```

## 動画配置

研修動画を以下に配置してください。

```txt
public/videos/training.mp4
```

動画ファイル名を変更する場合は、以下を変更します。

```txt
public/config.json の videoPath
```

## API疎通確認

```txt
http://localhost:8080/api-test.html
```

または、以下でも確認できます。

```bash
curl -i 'http://localhost:8080/api.php?health=1'

curl -i -X POST http://localhost:8080/api.php \
  -H 'Content-Type: application/json' \
  -d '{"action":"echo","staff_id":"A001","name":"山田 太郎"}'
```

## 主要ファイル

```txt
public/index.html              最小HTML。JS moduleを読み込む。
public/js/*.js                 フロント処理。
public/templates/*.html        画面テンプレート。
public/config.json             画面文言、動画パス。
public/api.php                 API入口。
app/controllers/training_api.php API処理本体。
app/storage.php                JSON/JSONL保存処理。
data/questions.json            問題マスタ。
data/settings.json             出題数・比率設定。
data/results.jsonl             完了結果ログ。
data/sessions/*.json           進行中/完了セッション。
```

## 注意

Windowsでは拡張子の非表示により `api.php.txt` になる事故が多いため、必ずファイル拡張子を表示してください。

## 公開リポジトリのデータ方針

このリポジトリには実在する職員情報、所属、受講結果、セッション、実研修動画、機密トークンを含めません。

- 実行時の受講結果: `data/results.jsonl`
- 実行時のセッション: `data/sessions/*.json`
- 実研修動画: `public/videos/*.mp4`

上記は `.gitignore` の対象です。公開用サンプルは `samples/` を参照してください。

管理トークンの初期値 `change-me-before-use` はサンプル用のプレースホルダーです。運用時は必ず `data/settings.json` の `admin_token` を変更してください。
