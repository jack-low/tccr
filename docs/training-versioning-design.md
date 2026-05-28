# 研修コンテンツのバージョン管理設計

## 現行構成の読み替え

このシステムは DB を使わず、JSON / JSONL ファイルを保存層としている。そのため、仕様上の `trainings` と `training_versions` は以下の JSON ファイルに読み替える。

- `data/trainings.json`: 研修マスタ
- `data/training_versions.json`: 研修バージョン

外部キーやユニーク制約は DB 制約ではなく、保存前バリデーションとテストで担保する。

## データ方針

研修マスタは恒久的な `id` と `code` を持ち、現在公開中の `current_published_version_id` を保持する。研修内容、画面文言、動画パス、研修資料URL、出題設定、問題は training version に閉じ込める。試験結果は JSONL の履歴として保存し、各レコードに `training_version_id` と `department_code` を持たせる。

既存の `public/config.json`、`data/settings.json`、`data/questions.json` は非破壊で残し、初回移行時に version 1 の `published` として `data/training_versions.json` へコピーする。既存の `results.jsonl` と `sessions/*.json` には `training_id` と `training_version_id` を補完する。

## バージョン状態

- `draft`: 編集可能
- `published`: 受講者向けに公開中。直接編集不可
- `archived`: 過去版。管理画面と当該履歴から参照可能。直接編集不可。必要に応じてコピーして draft 化、または選択して再公開できる。

同一研修内で published は 1 つだけにする。draft は複数許容するが、公開時に必須項目を検証する。

## 受講者側の参照

新規ログイン時は最新の published version を session に固定する。以後の動画完了、出題、回答送信は session の `training_version_id` を使うため、受講中に管理者が新バージョンを公開しても開始時点の内容で継続できる。

## 管理 API

既存の POST JSON 方式に合わせ、REST パスではなく `action` で追加する。

- `admin_trainings`
- `admin_training_detail`
- `admin_training_versions`
- `admin_training_version_detail`
- `admin_create_training_version`
- `admin_update_training_version`
- `admin_publish_training_version`
- `admin_archive_training_version`

既存の研修設定、問題編集、CSV 取込、動画登録は選択中 draft version に対して行う。published / archived に対する直接更新はエラーにする。公開操作は draft / archived に対して可能で、公開時に既存 published を archived にする。

## 結果確認

受講者ログイン時に `department_code` を必須入力とする。結果確認 API は日別、得点分布、所属別、バージョン別の集計を返す。管理画面では `department_code` と `training_version_id` で結果を絞り込める。

## 権限

本システムには認証基盤がないため、管理操作は `X-Admin-Token` ヘッダーまたは payload の `admin_token` で簡易トークンを検証する。初期値は `data/settings.json` の `admin_token` に保存する。受講者 API は published version のみ利用できる。

## ロールバック

DB マイグレーションではなく JSON 補完のため、ロールバックは `data/trainings.json` と `data/training_versions.json` を退避し、既存の `public/config.json`、`data/settings.json`、`data/questions.json` を使う形に戻す。既存ファイルは移行で削除しない。
