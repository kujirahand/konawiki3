# Konawiki3

Konawiki3は、原稿の執筆、マニュアルの作成、情報の共有に特化して設計されたシンプルなWikiです。

- Konawiki3はWikiクローンです。
- [URL] http://kujirahand.com/konawiki3/
- [English README](README.md)

![Konawiki3's logo](https://raw.githubusercontent.com/kujirahand/konawiki3/refs/heads/master/kona3engine/resource/konawiki3-logo.png)

## Konawiki3の目標

Wiki内のデータは**ただのプレーンテキスト**ファイルなので、Gitと連携して詳細な差分を追跡することができます。テキストエディタの代わりにKonawiki3を使用できます。
小さくてシンプルなKonawikiを使って、ドキュメント管理をしましょう！
主開発者は、Konawikiを使って、技術書籍を何十冊も執筆してきました。

また、設定オプションにより、`Markdown` (マークダウン) とKonawikiの独自記法「[KonaNotation](docs/kona_notation.md) (Kona記法) 」を選んで、好きな記法でマークアップできます。
[プラグイン機能](kona3engine/plugins/README.md)を備えており、手軽に機能の拡張が可能です。

## テキストベースのWiki

`KonaNotation` と `Markdown` の両方をサポートするプレーンテキストファイルでページを記述できます。
これにより、Gitを使用した変更の追跡や、コンテンツの効率的な管理が容易になります。

また、各ページの `KonaNotation` と `Markdown` は簡単に切り替えることができます。
この柔軟性により、ニーズや好みに最適なマークアップ言語を選択できます。
設定での切り替えに加え、ファイルの拡張子で切り替えることも可能です。

`plain.txt` という名前のファイルは自動的に `KonaNotation` として扱われ、`plain.md` というファイルは自動的に `Markdown` として処理されます。

## 管理画面を通じた設定

Konawiki3は、管理画面を通じてさまざまな設定を行うことができます。設定ファイルを直接編集する必要はありません。
これには、サイトの外観、ユーザー管理、プラグインの有効化などが含まれます。
管理者ユーザーでログインした後、設定ページにアクセスして、サイトの動作をカスタマイズできます。

### HTTPS リバースプロキシ

TLS を終端するプロキシを使う場合、`X-Forwarded-Proto: https` を受け取ると HTTPS の URL を生成します。このヘッダーは、設定項目 `Trusted Proxy IPs` に登録した接続元からのみ受け入れます。既定値は `127.0.0.1,::1` で、Tailscale Serve など同一ホスト上のプロキシを想定しています。別のホストを使用する場合はプロキシの IP アドレスをカンマ区切りで設定し、空にするとヘッダーの信頼を無効にできます。プロキシはクライアントからの同ヘッダーを必ず上書きし、アプリに直接接続できる相手にも注意してください（同一ホスト上の他のプロセスもループバック経由で偽装できます）。

IP アドレスのほか `172.16.0.0/12` のような IPv4・IPv6 の CIDR 範囲も指定できます。範囲内のすべての接続元を信頼するため、信頼できるプロキシだけを含む最小の範囲にしてください。IPv4-mapped IPv6 アドレスは対応する IPv4 アドレスとして判定します。

`X-Forwarded-Proto` は単一の `https` のみ受け入れます。複数段プロキシで `https,http` などになる場合は、信頼する直前のプロキシで値を単一のプロトコルに正規化してください。`Forwarded` ヘッダーには対応していません。

## AI執筆支援機能

AIによる執筆支援機能を実装しています。これには、テキストの要約、校正、文章の言い換え、続きの自動執筆などが含まれます。
[ChatGPTのAPIキー](https://platform.openai.com/api-keys)を取得し、Konawikiの設定に指定することで、AI支援機能にアクセスできます。

## ページ整理のためのタグシステム

ファイルベースのタグシステムが組み込まれています。ページに `#tag(タグ名)` を追加することで、カテゴリごとにページを整理できます。
タグを使用してページを分類し、`#tags(タグ名)` を使用して特定のタグが付いたページの一覧を表示します。

詳細については、[タグシステムドキュメント](docs/TAG_SYSTEM.md)を参照してください。

## Konawiki3のインストール方法

PHPが動作するWebサーバーがあれば、Konawiki3を簡単にインストールできます。

### Gitコマンドを使用してインストールする方法

1. WebサーバーとPHPをインストールする
2. 以下のコマンドを実行してリポジトリをクローンし、パーミッションを変更する
3. ブラウザで `index.php` にアクセスして、管理者ユーザーを作成し、設定を行う

```sh
# clone the repository
git clone https://github.com/kujirahand/konawiki3.git
cd konawiki3
# chmod the data, cache, and private directories
chmod 755 data cache private
```


### ホスティングサーバーにアップローダーを使用してインストールする方法

1. [リリース](https://github.com/kujirahand/konawiki3/releases)からKonawiki3のzipファイルをダウンロードする
2. 解凍する
3. 以下のコマンドを実行してパーミッションを変更する
4. ブラウザで `index.php` にアクセスして、管理者ユーザーを作成し、設定を行う

```sh
chmod 755 data cache private
```

多くのレンタルサーバーのように、PHPがファイルの所有者の権限で動く場合は `755` で十分です。Webサーバーが別のユーザー(たとえば `www-data`)で動く場合は、ディレクトリ全体の所有者をそのユーザーにしてください。初回アクセス時に `kona3dir.def.php` などがトップディレクトリにも作成されます。

```sh
sudo chown -R www-data:www-data /path/to/konawiki3
```

`766` は指定しないでください。他のユーザーがディレクトリに入るための実行権限がなくなります。

詳しくは、[インストール手順](https://kujirahand.com/konawiki3/index.php?install)も参照してください。

### スクリプトでセットアップする場合

ブラウザを使わず、コマンドラインだけで新規Wikiと管理者ユーザーを作成できます。テスト用のWikiを手軽に用意する際にも使えます。

#### 手順1: 新規Wikiと管理者を同時に作成する

```sh
# パスワードはシェル履歴に残らないよう環境変数で渡すのがおすすめ
KONA3_ADMIN_PASSWORD='secret' php script/makewiki.php /path/to/wiki --admin=admin@example.com
```

- 管理者が作成されるのは `--admin` を付けたときだけです。環境変数 `KONA3_ADMIN_USER` を設定しただけでは作成されません。
- 管理者のIDが不正な場合やパスワードが不足している場合は、Wikiを作成する前にエラー(終了コード2)で終了します。

#### 手順2: 既存のWikiに管理者を追加する

```sh
php script/create_admin.php --wiki=/path/to/wiki admin@example.com 'secret'
# このリポジトリ自体に作る場合は --wiki を省略できる
KONA3_ADMIN_USER=admin@example.com KONA3_ADMIN_PASSWORD='secret' php script/create_admin.php
# 既存ユーザーの上書きは --force を付けたときだけ
```

#### 注意: 実行するOSユーザーについて

スクリプトで作成したファイル(`private/kona3adminuser.json.php` や `private/kona3json_iv.bin` など)は、実行したOSユーザーの所有になります。Webサーバーと違うユーザー(たとえば root での `sudo`)で実行すると、後からWeb側でそのファイルを書き換えるときに失敗する場合があります。Webサーバーと同じユーザーで実行するか、実行後に所有者を合わせてください。

```sh
# 例: Webサーバーが www-data の場合
chown -R www-data:www-data /path/to/wiki
```

### Dockerを使用する場合 (ローカル環境)

ターミナルから以下のコマンドを実行すると起動します。PHPのローカルサーバー機能を利用してKonawiki3を実行します。

```sh
docker-compose up --build
```

ブラウザで `http://localhost:8899` を開きます。ページはホスト側の `./data`、設定は `./private` に保存されるため、コンテナを作り直しても消えません。

ボリュームの設定がない以前の `docker-compose.yml` を使っていた場合、ページは古いコンテナの中にしかありません。コンテナを更新する**前に**、ホスト側へコピーしてください。

```sh
docker-compose cp app:/var/www/html/data/. ./data
docker-compose cp app:/var/www/html/private/. ./private
```

### Webサーバーの設定について (内部ディレクトリへのアクセス拒否)

Apacheでは、`data/`、`private/`、`docs/` に置いた `.htaccess` により直接アクセスが拒否されます。nginx など `.htaccess` が効かないサーバーでは、同等の設定をサーバー側で行う必要があります。PHPの内蔵サーバーでも `.htaccess` は効かないため、付属のルーターを指定して `php -S localhost:8899 script/router.php` のように起動してください(Dockerでは設定済みです)。特に `docs/` はファイルの有無からKonawiki3のバージョンが推測できてしまうため、`docs/` へのアクセスも拒否してください。

```nginx
location ~ ^/(data|private|docs)/ {
    deny all;
}
```

## (オプション) ライブラリのインストール

Git保存機能や簡易PDF生成機能を使用したい場合などは、composerを使用してインストールします。

```sh
cd kona3engine
composer install
```

ただし、レンタルサーバーによっては、PHPスクリプトからのGit操作が制限されている場合があります。
その場合はSSH経由でコミットするか、cron等で以下のように定期コミットを行ってください。

```sh
cd konawiki_path
git pull
git add ./data
git commit -a
git push
```

## 設定ページへのアクセス方法

最初に管理者ユーザーでログインし、設定ページにアクセスします。

```text
[URI] index.php?go&editConf
```

## プラグインの一覧

設置したKonawiki3のプラグイン一覧ページにアクセスします。

```text
[URI] index.php?FrontPage&plugin&name=pluginlist
```

## ローカルプラグイン

標準プラグイン(`kona3engine/plugins/`)とは別に、`data/.plugins/*.inc.php` に独自のプラグインを配置できます。
同名の場合は標準プラグインが優先されます。
別リポジトリでプラグインを管理する用途に便利です。詳細は [docs/plugins.md](docs/plugins.md) を参照してください。

## PDF出力 (オプション)

1.設定ページにアクセスし、PDF出力を TRUE に設定する
2.文字化けする場合は、`./vendor/fonts` にフォント(`.ttf`)を配置する - [PDF出力マニュアル](https://kujirahand.com/konawiki3/index.php?PDF%E5%87%BA%E5%8A%9B%E6%A9%9F%E8%83%BD)

## Gitサポート (オプション)

Wikiの差分をコミットしてGitリポジトリにプッシュできます。

```sh
# dataディレクトリにリモートリポジトリを設定します
cd data
git remote add origin git@github.com:hoge/fuga.git
```

そして、設定で `git_enabled` を `true` に設定します。

## 開発向け

タスクランナーの `just` を使用しています。
テストを実行するには、`just test` を実行します。
