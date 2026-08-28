# md-blog-system — Markdown個人ブログ

PHPが動くレンタルサーバーへFTPで置き、設定とMarkdown記事を書くだけで使える個人ブログです。ビルド作業やComposer、データベースは不要です。

配布元: https://github.com/ayakashiromae/md-blog-system

## 1. 前提条件

- PHP 8.1以上
- Apacheの `mod_rewrite`
- PHP拡張 `mbstring`

レンタルサーバーの管理画面にある「PHPバージョン」「PHP設定」「サーバー情報」などで確認できます。分からない場合は、サーバー会社のヘルプで「PHP 8.1」「mod_rewrite」「mbstring」を検索するか、問い合わせてください。

## 2. 使い方

### ⓪ ファイルを手に入れる

GitHub のページ( https://github.com/ayakashiromae/md-blog-system )で緑色の **Code** ボタン → **Download ZIP** を押し、ダウンロードした ZIP を展開します。展開してできたフォルダーが「このフォルダー」です。

### ① FTPでアップロードする

このフォルダーの中身をすべて、サーバーの公開フォルダーへアップロードします。`.htaccess` は名前が点で始まるため、FTPソフトで隠しファイルも表示・転送する設定にしてください。`vendor/` も必要です。`tests/` と `docker-compose.yml` はローカル確認・開発用なので、本番サーバーへのアップロードを省略しても動きます。

### ② config.iniを書く

`config.example.ini` を `config.ini` という名前でコピーして使います。コピーした `config.ini` をテキストエディターで開き、文字コードをUTF-8にして編集します。

- `[site] title`（必須）: ブログ名
- `base_url`（必須）: スキームとドメインだけの公開URL（例: `https://example.com`）。パスは含めません
- `path_prefix`（必須）: サブフォルダー設置なら `/blog`、ドメイン直下なら空文字 `""`
- `description`（任意）: ブログの短い説明。既定値は空文字
- `language`（任意）: ページの言語。既定値は `ja`
- `timezone`（任意）: 公開日の判定に使うタイムゾーン。既定値は `Asia/Tokyo`
- `per_page`（任意）: 1ページに表示する記事数。既定値は `10`
- `[author] name`, `bio`, `icon`（任意）: 名前、自己紹介、`uploads/` に置いた画像名。既定値は空で、空でも表示上問題ありません
- `[links]`（任意）: `表示名 = "URL"` の形で追加するリンク。既定ではリンクなし
- `[theme] accent`（任意）: テーマ色。既定値は `#1f8a4c`
- `font`（任意）: `system` または `serif`。既定値は `system`

タグをカテゴリ分けしたい場合は、`config.ini` に `[tag_groups]` を追記し、`執筆・メモ = "Markdown, メモ"` のように「グループ名 = タグをカンマ区切り」で書きます。サイドバーのタグがグループごとの折りたたみ表示になり、どのグループにも書かれていないタグは自動的に「その他」に入ります。`[tag_groups]` を書かなければ、今までどおりの一覧表示のままです。「その他」という表示名を変えたい場合は `[site] other_group_label` で任意の名前に変更できます。また `[site] tag_groups_open = true` にすると、サイドバーのグループを最初から開いた状態で表示できます（既定は閉じた状態）。

値に日本語や記号を含む場合は `title = "私のブログ"` のようにダブルクォートで囲みます。

サブフォルダーへ設置する場合も、`base_url = "https://example.com/blog"` とは書きません。`base_url = "https://example.com"`、`path_prefix = "/blog"` と分けて指定します。

`base_url` を空にすると、RSSのリンクや各ページのcanonical URLが相対パスなどの意図しない値になるため、必ず公開先のドメインを指定してください。

### ③ articles/へMarkdownを置く

ファイル名は `2026-08-01-my-first-post.md` のようにします。URLは日付部分を除いた `/my-first-post/` になります。親切な別名として `/2026-08-01-my-first-post/` でも開けます。英数字とハイフンの短い名前がおすすめです。

記事の先頭には次の情報を書きます。

```markdown
---
title: はじめての記事
tags: [日記, お知らせ]
published: true
date: 2026-08-01
description: 一覧に表示する短い説明です。
---
ここから本文です。
```

`title` は必須です。本文の見出しは `##` から使ってください（記事タイトルは自動的に見出し1として表示されます）。`tags` は `日記, お知らせ` とも書けます。`published: false` にすると非表示です。`published` の省略時は公開されます。`date` を省略するとファイル名の先頭の日付を使います。今日より未来の日付は、その日になるまで一覧にも個別ページにも表示されません。対応していない項目を書いても記事は表示され、その項目だけ無視されます。

同じ日付の記事が複数ある場合は `/day/2026-08-01/` にまとまります。タグ、月別アーカイブ、RSS（`/feed.xml`）は自動で作られます。

## 3. 画像の使い方

画像を `uploads/` にFTPで置き、記事に次のように書きます。

```markdown
![画像の説明](写真.jpg)
```

記事内の相対画像名は自動的に `uploads/` を参照します。`https://...` で始まる画像URLはそのまま使われます。

## 4. ローカルで確認する

Dockerが使えるパソコンでは、このフォルダーで次を実行します。

```sh
docker compose up -d
```

ブラウザーで <http://localhost:8080> を開きます。確認後は停止します。

```sh
docker compose down
```

## 5. FAQ / うまく表示されないとき

- 「設定が必要です」と出る: `config.ini` がアップロード済みか、ダブルクォートやセクション名が正しいか確認します。
- トップ以外が404になる: `.htaccess` が転送されているか、サーバーで `mod_rewrite` が有効か確認します。
- 403や読み取りエラーになる: フォルダーとファイルのパーミッションを、レンタルサーバー推奨値（一般にフォルダー755、ファイル644）にします。
- 記事がない: `articles/` が空でないか、拡張子が `.md` か、記事の先頭の `---` で囲んだ部分に `title` があるか確認します。
- Windowsのメモ帳で保存する場合は、文字コードにUTF-8（BOMなし）を選んでください。
- 記事がまだ出ない: `published: false` でないか、日付が未来になっていないか、`timezone` が正しいか確認します。
- サブフォルダーでリンクが合わない: `path_prefix = "/blog"` のように、公開URLのパスと一致させます。
- 画面が真っ白になる: PHP 8.1以上と `mbstring` が使えるか確認し、サーバーのエラーログも確認します。

テンプレートを編集する場合、`{{name}}` はHTMLとして安全にエスケープされます。記事本文など、アプリが生成したHTMLだけが `{{{name}}}` でそのまま差し込まれます。

## 6. 同梱ライブラリ

Markdown表示に [Parsedown 1.8.0](https://github.com/erusev/parsedown) を使用しています。ライセンスは MIT License です。全文は `vendor/Parsedown.LICENSE.txt` にあります。

## 7. ライセンス

このプロジェクト本体のコードは MIT License です(Copyright (c) 2026 しろかけごはん)。詳しくは同梱の `LICENSE` を参照してください。同梱の Parsedown 1.8.0 も MIT License で、ライセンス全文は `vendor/Parsedown.LICENSE.txt` にあります。
