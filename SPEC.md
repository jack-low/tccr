# 簡易研修CBTシステム仕様書

## 1. 目的

職員がログイン情報を入力し、研修動画を視聴した後、確認テストに回答し、結果をテキストベースで保存する。

## 2. システムフロー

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

## 3. 技術構成

| 区分 | 内容 |
|---|---|
| Webサーバー | Nginx |
| バックエンド | PHP 8.3 FPM |
| フロント | HTML / CSS / JavaScript ES Modules |
| テンプレート | public/templates/*.html |
| DB | 不使用 |
| 保存 | JSON / JSONL |
| 同時利用対策 | session_token + flock() |

## 4. データ保存

### questions.json

問題マスタ。4択と○×に対応する。

### settings.json

出題数、○×比率、○×共通指示文を定義する。

### sessions/*.json

ユーザーごとの進行状態を保存する。

### results.jsonl

完了結果を1行1JSONで追記する。

## 5. 設問仕様

### 4択問題

```json
{
  "type": "choice4",
  "question_text": "設問文",
  "choices": {
    "A": "選択肢A",
    "B": "選択肢B",
    "C": "選択肢C",
    "D": "選択肢D"
  },
  "correct_choice": "A"
}
```

### ○×問題

○×問題は、共通指示文と判断対象文を分ける。

```json
{
  "type": "true_false",
  "instruction_text": "動画の内容を示す設問文として、正しいものを○、誤っているものは×と回答してください。",
  "statement_text": "△△は、■■である。",
  "choices": {
    "O": "○",
    "X": "×"
  },
  "correct_choice": "O"
}
```

## 6. 出題比率

4択問題を多めにする。

標準設定:

```txt
出題数: 5問
4択: 約4問
○×: 約1問
```

問題数が不足する場合は存在する問題から補完する。

## 7. API仕様

すべてPOST JSON。

### echo

疎通確認用。

### login

職員IDと氏名を受け取り、session_tokenを発行する。

### video_completed

動画視聴完了を保存する。

### get_questions

動画視聴完了後に問題を返す。正解は返さない。

### submit_answers

回答を受け取り、PHP側で採点し、results.jsonlへ保存する。

## 8. セキュリティ方針

ローカル即興用途のため厳密な認証は行わない。ただし以下は守る。

- 採点はサーバー側で実施する。
- 正解はフロントへ返さない。
- session_tokenはrandom_bytesで生成する。
- ファイル書き込みはflockで排他する。
- data/*.jsonlはNginxで直接公開しない。

