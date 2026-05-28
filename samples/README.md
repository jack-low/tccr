# サンプルデータ

このフォルダは公開リポジトリ用のサンプルです。実在する職員、所属、受講結果、研修動画は含めません。

## 内容

- `data/settings.sample.json`: 管理トークンをプレースホルダーにした設定例
- `data/trainings.sample.json`: 研修マスタ例
- `data/training_versions.sample.json`: version 1 published の研修コンテンツ例
- `data/results.sample.jsonl`: 結果ログの形式例

## 使い方

必要に応じて `samples/data/*.sample.*` を参考に、実行用の `data/` にコピーしてから編集してください。運用では `admin_token` を必ず変更し、実データを Git にコミットしないでください。
