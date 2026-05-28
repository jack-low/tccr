# Codex投入用プロンプト

あなたは熟練したPHP/JavaScriptエンジニアです。以下の仕様に従い、Docker + Nginx + PHP-FPM + Vanilla JavaScriptで動作する簡易研修CBTシステムを実装してください。

## 最重要要件

- DBは使わない。
- データはテキストベースで保存する。
- PHPとJavaScriptのみで実装する。
- フロントはES Modulesで分割する。
- HTMLはJSコード内に大きく直書きせず、`public/templates/*.html` から読み込む。
- JSはテンプレート内の `{title}` などを置換して画面を生成する。
- APIは `public/api.php` を入口にし、処理本体は `app/controllers/training_api.php` へ分離する。
- 同時アクセスを想定し、保存時は `flock()` を使う。
- 採点は必ずPHP側で行う。
- 正解はフロントに返さない。

## 開発環境

以下を作成する。

```txt
docker-compose.yml
nginx/default.conf
app/bootstrap.php
app/http.php
app/storage.php
app/services/question_selector.php
app/controllers/training_api.php
public/index.html
public/api.php
public/api-test.html
public/config.json
public/style.css
public/js/*.js
public/templates/*.html
data/questions.json
data/settings.json
data/results.jsonl
data/sessions/.gitkeep
```

## Docker構成

- Nginx: `nginx:1.27-alpine`
- PHP: `php:8.3-fpm-alpine`
- 公開ポート: `8080:80`
- Nginx root: `/var/www/html/public`
- PHP-FPM: `php:9000`

NginxのPHP設定では `try_files $uri =404;` を必ず入れ、存在しないPHPファイルをPHP-FPMへ投げない。

## 基本フロー

```txt
ログイン
↓
研修動画閲覧
↓
動画終了検知
↓
ランダム設問取得
↓
回答
↓
回答確認
↓
送信
↓
採点・保存
↓
終了
```

## ログイン仕様

入力項目:

- 職員ID
- 氏名

厳密な認証はしない。ログイン時に `session_token` を発行し、`data/sessions/{session_token}.json` に保存する。

## 動画仕様

動画ファイルは以下に配置する。

```txt
public/videos/training.mp4
```

動画の `ended` イベント後に `video_completed` APIを呼び、視聴完了扱いにする。

## 設問仕様

### 4択問題

```json
{
  "id": 1,
  "type": "choice4",
  "question_text": "設問文",
  "choices": {
    "A": "選択肢A",
    "B": "選択肢B",
    "C": "選択肢C",
    "D": "選択肢D"
  },
  "correct_choice": "A",
  "explanation": "解説",
  "is_active": true
}
```

### ○×問題

○×問題は以下のテンプレート形式で表示する。

```txt
動画の内容を示す設問文として、正しいものを○、誤っているものは×と回答してください。

「△△は、■■である。」

○ / ×
```

データ形式:

```json
{
  "id": 7,
  "type": "true_false",
  "instruction_text": "動画の内容を示す設問文として、正しいものを○、誤っているものは×と回答してください。",
  "statement_text": "△△は、■■である。",
  "choices": {
    "O": "○",
    "X": "×"
  },
  "correct_choice": "O",
  "explanation": "解説",
  "is_active": true
}
```

## 出題比率

4択を多めにする。

標準:

```txt
total_questions: 5
true_false_ratio: 0.3
```

5問出題時は原則として4択4問、○×1問に近くなるようにする。問題数が不足する場合は存在する問題から補完する。

## API仕様

POST JSONで受け取る。

### echo

疎通確認用。受信したJSONを返す。

### login

request:

```json
{
  "action": "login",
  "staff_id": "A001",
  "name": "山田 太郎"
}
```

response:

```json
{
  "ok": true,
  "session_token": "..."
}
```

### video_completed

```json
{
  "action": "video_completed",
  "session_token": "..."
}
```

### get_questions

```json
{
  "action": "get_questions",
  "session_token": "..."
}
```

正解は返さない。

### submit_answers

```json
{
  "action": "submit_answers",
  "session_token": "...",
  "answers": [
    {
      "question_id": 1,
      "selected_choice": "A"
    }
  ]
}
```

PHP側で採点し、`data/results.jsonl` に1行JSONで追記する。

## フロント設計

`public/index.html` は最小構成にする。

```html
<main id="app"></main>
<script type="module" src="js/main.js"></script>
```

JS構成:

```txt
public/js/main.js
public/js/api.js
public/js/config.js
public/js/dom.js
public/js/renderer.js
public/js/state.js
public/js/template.js
```

テンプレート構成:

```txt
public/templates/app.html
public/templates/choice4-question.html
public/templates/true-false-question.html
public/templates/choice.html
public/templates/confirm-item.html
public/templates/result.html
```

テンプレートでは `{title}` のようなプレースホルダーを使う。置換時は原則HTMLエスケープする。`choicesHtml` のようにHTML断片を差し込む箇所だけraw扱いする。

## デザイン要件

- 職員向け研修システムとして落ち着いたデザインにする。
- 青系を主色にする。
- 進行状況ステッパーを表示する。
- 各画面はカードUIにする。
- スマートフォンでも破綻しない。
- 4択問題と○×問題が視覚的にわかるようにする。

## 起動・検証

以下で起動できること。

```bash
mkdir -p data/sessions public/videos
touch data/results.jsonl
chmod -R 777 data
docker compose up -d --force-recreate
```

確認URL:

```txt
http://localhost:8080
http://localhost:8080/api-test.html
http://localhost:8080/api.php?health=1
```

PHP構文チェック:

```bash
find app public -name "*.php" -print0 | xargs -0 -n1 php -l
```

JSONチェック:

```bash
python -m json.tool data/questions.json >/dev/null
python -m json.tool data/settings.json >/dev/null
python -m json.tool public/config.json >/dev/null
```
