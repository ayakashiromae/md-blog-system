# `/mdblog/` サブパス配備

## 配備手順

1. サーバー上にこのリポジトリを clone し、リポジトリルートへ移動します。
2. 設定ファイルを作成し、ブログ名や本番ドメインなどを編集します。

   ```sh
   cp deploy/subpath/config.ini.subpath.example config.ini
   ```

3. `mdblog` コンテナと既存 nginx コンテナが通信できるよう、共有の docker network を用意します。既存 nginx が使っているネットワーク名がわかる場合はそれを `PROXY_NETWORK` に指定し、わからない場合は新規ネットワークを作成して**既存 nginx コンテナ側もそのネットワークへ接続**します。

   ```sh
   # 既存ネットワークを使う場合(推奨。docker network create は不要)
   PROXY_NETWORK=既存ネットワーク名 docker compose -f deploy/subpath/docker-compose.yml up -d

   # 新規ネットワークを作る場合
   docker network create mdblog_test
   docker compose -f deploy/subpath/docker-compose.yml up -d
   docker network connect mdblog_test <既存nginxコンテナ名>   # nginx側もこのネットワークに繋ぐ
   ```

   `mdblog` コンテナはポートを公開しないため、nginx から見て `http://mdblog:80` で到達できるのは同一ネットワークに参加している場合のみです。

4. `deploy/subpath/nginx-location.snippet` を既存 nginx コンテナから参照できる場所へ配置します(bind mount するか、既存 nginx イメージ/設定ディレクトリにコピー)。例えば docker-compose で nginx を動かしている場合:

   ```yaml
   volumes:
     - /path/to/md-blog-php/deploy/subpath/nginx-location.snippet:/etc/nginx/snippets/mdblog-location.conf:ro
   ```

   そのうえで、既存 vhost の `server { ... }` ブロック内に以下を追記します。

   ```nginx
   include /etc/nginx/snippets/mdblog-location.conf;
   ```

5. nginx 設定を検査してから reload します(既存 nginx がコンテナの場合は `docker exec <既存nginxコンテナ名> nginx -t` のように実行)。

   ```sh
   nginx -t
   nginx -s reload
   ```

## ローカル動作確認(本番適用前の再現テスト)

`docker-compose.test.yml` は nginx:alpine を前段に置き、`nginx-location.snippet` を実際に `include` して `127.0.0.1:8090` で動作を再現できます(本番の `config.ini` には触れず、`config.ini.test` を上書きマウントします)。

```sh
docker network create mdblog_test
docker compose -f deploy/subpath/docker-compose.test.yml up -d
curl -i http://127.0.0.1:8090/mdblog/
# ... 確認後
docker compose -f deploy/subpath/docker-compose.test.yml down
docker network rm mdblog_test
```

## ロールバック

1. vhost から `include /etc/nginx/snippets/mdblog-location.conf;` の行を外し、`nginx -t` の成功を確認して nginx を reload します。
2. アプリコンテナを停止します。

   ```sh
   docker compose -f deploy/subpath/docker-compose.yml down
   ```

3. (手順3で新規ネットワークを作成した場合)不要になった `docker network connect` を元に戻す場合は `docker network disconnect mdblog_test <既存nginxコンテナ名>` を実行し、`docker network rm mdblog_test` で削除できます。
