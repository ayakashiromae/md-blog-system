# Changelog

このプロジェクトの変更履歴です。

## 0.2.0

- サイドバーのタグを `config.ini` の `[tag_groups]` でカテゴリ分け表示できるようにしました。任意設定で、既定は従来どおりのフラット表示です。

## 0.1.0

- 初版リリース。
- ビルド工程なし・Composer不要のリクエスト時描画Markdownブログエンジン。
- front matter(title / tags / published / date / description)対応、未来日付の予約公開、同日複数記事のday一覧、タグ別・月別アーカイブ、RSS(`feed.xml`)。
- Parsedown 1.8.0(MIT License)を同梱。
- config.iniによる設定(サイト情報・著者情報・リンク・テーマ色/フォント)。
