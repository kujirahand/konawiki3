# KonaWiki2 から KonaWiki3 への移行ガイド

KonaWiki2 で運用していたサイトを KonaWiki3 へ移行する手順をまとめます。ページテキストの変換だけでなく、go.php の短縮URLと、アクセスカウンター(#counter)の実績データを引き継ぐ方法を含みます。

なでしこ公式サイト(nadesi.com)の移行で実際に使った手順です。

## 移行の全体像

| 対象 | 引き継ぎ方法 |
| --- | --- |
| ページテキスト | `script/kona2to3.php` で DB からテキストへ書き出す |
| go.php の短縮URL(ID指定) | `data/alias.json` に ID→ページ名を登録する |
| ページID | `data/.kona3_page_id.json` (legacy page IDs) で旧IDを固定する |
| #counter の実績 | `script/kona2to3_counter.php` で subdb.sqlite へ移行する |
| 添付ファイル | `script/kona2to3_attach.php` でページごとのフォルダへ振り分ける |
| 設定 | `kona3dir.def.php` と `private/kona3conf.json.php` を用意する |

## 1. ページテキストの変換

KonaWiki2 の本体DB `konawiki.db` の `logs` テーブルから、全ページをテキストファイルに書き出します。

```sh
php script/kona2to3.php /path/to/konawiki.db /path/to/data-v3
```

- 階層ページはフォルダ付きで書き出されます(例: `過去のニュース/2026.txt`)
- 変換先は KonaWiki2 の `data/` と分けることをおすすめします(例: `data-v3/`)。移行中は旧サイトと並行して確認できます

### プラグインの差異の手直し

KonaWiki2 専用プラグインは KonaWiki3 では動きません。変換後のテキストを検索し、該当箇所を手直ししてください。

- `#counter` は KonaWiki3 に同名プラグインがあるため、そのまま残せます(実績データの移行は後述)
- KonaWiki3 に無いプラグイン(なでしこの移行では `#amazon` `#googleadsense` `#pluginslist`)は、使用箇所を削除しました
- 個別に移植したプラグインがある場合は、エンジンの `plugins/` へ配置してください

## 2. go.php の短縮URLの引き継ぎ

KonaWiki2 では `go.php?{ページID}` のような ID 指定の短縮URLが使われていました。KonaWiki3 の go アクションは `data/alias.json` を読むため、旧ID→ページ名の対応を登録します。

```json
{
  "1": "FrontPage",
  "6": "ダウンロード"
}
```

書式と仕様の詳細は [go.phpのエイリアス機能](go_alias.md) を参照してください。

- 未登録の数値IDは、トップページではなく数値の名前のページへそのまま通ります(KonaWiki2 と挙動が異なります)。実在するIDは全件登録してください
- ページが増えたら alias.json も合わせて更新してください

## 3. ページIDの引き継ぎ (legacy page IDs)

KonaWiki3 のページID(page_id)は、`private/info.sqlite` の `pages` テーブルへ初回アクセス順に採番されます。そのため、何もしないと KonaWiki2 の ID とは一致しません。IDに依存するデータ(#counter の実績など)を引き継ぐには、IDを固定する必要があります。

データフォルダに `.kona3_page_id.json` を置くと、その対応が優先されます。

```json
{
  "FrontPage": 1,
  "ダウンロード": 6
}
```

- 形式は「ページ名 → 旧ID」の JSON オブジェクトです
- ページが初めて作られるとき、このIDで `pages` テーブルに登録されます
- このファイルがあると、管理者にはページID移行の案内(versionup)が表示されます。alias.json を作成済みであれば、案内は消して問題ありません

## 4. #counter の実績データの引き継ぎ

### KonaWiki2 側の保存形式

- サブDB `konawiki_sub.db` の2テーブルが実績データです
  - `mcounter_total`: ページ別の累計アクセス数
  - `mcounter_day`: 日別のアクセス数(履歴表示はこれを月別に集計します)

### KonaWiki3 側の保存形式

- `private/subdb.sqlite` の2テーブルです(スキーマは `kona3engine/template/subdb.sql`)
  - `counter`: ページ別の累計(page_id がキー)
  - `counter_month`: 年月別のアクセス数(カウンター履歴画面が読みます)

### 移行スクリプト

`script/kona2to3_counter.php` が、上記の対応付けと投入をまとめて行います。

```sh
php script/kona2to3_counter.php /path/to/konawiki2/data /path/to/kona3dir.def.php
```

- 第1引数: KonaWiki2 の `konawiki.db` と `konawiki_sub.db` があるフォルダ
- 第2引数: 移行先サイトの `kona3dir.def.php`(省略時はこのリポジトリ直下のもの)
- 処理内容
  - `mcounter_day` を JST の年月で集計して `counter_month` へ投入(削除済みページは対象外)
  - データフォルダへ `counter-data.json`(移行データの控え)と `.kona3_page_id.json` を書き出す
  - `info.sqlite` の pages を旧IDにそろえ、全ページを旧IDで先行登録する
  - 既存のカウントの方が大きい場合は減らさないため、同じスナップショットでの再実行は安全です。ただし、これは「大きい方を採用する」方式であり、旧サイトと新サイトを並行稼働させた期間の増分同士を合算するものではありません。並行稼働した場合は、最後に旧サイトを止めてから最終のDBで再実行してください

### 注意点

- **セットアップ前にページへアクセスすると、アクセス順に連番が振られます**。移行スクリプトは既存の page_id の付け替えも行いますが、切り替え直前に実行するのが確実です
- 全ページを先行登録するのは、新規ページが未アクセスページの旧IDを横取りしてカウンターが混ざるのを防ぐためです
- `.kona3_page_id.json` はドットファイル、`subdb.sqlite` はバイナリファイルで、手作業コピーやFTP転送で漏れやすいファイルです。移行データは `counter-data.json`(テキスト)にも残るので、移行内容の確認や手作業での復旧に使えます。通常の復旧は、KonaWiki2 のDBから移行スクリプトを再実行するのが確実です
- 本番切り替え時に最新の KonaWiki2 DB を取り直したら、テキスト変換・alias.json 生成・カウンター移行を再実行してください(累計は切り替え直前まで増え続けます)

## ページの非公開の引き継ぎ

KonaWiki2 のページ単位の非公開フラグ(`logs.private`)は、KonaWiki3 ではメタ情報(`data/.meta/<ページ>.json`)の `private` フラグとして引き継ぎます。機能の詳細は [ページ単位の非公開](page_private.md) を参照してください。

```sh
php script/kona2to3_private.php /path/to/konawiki2/data /path/to/kona3dir.def.php
```

- 第1引数: KonaWiki2 の `konawiki.db` があるフォルダ
- 第2引数: 移行先サイトの `kona3dir.def.php`(省略時はカレントディレクトリ、なければスクリプトの隣のもの)
- **実行順**: 「1. ページテキストの変換」と、`kona2to3_counter.php` による `info.sqlite` へのページ登録の**後**に実行してください。`page_id` は `info.sqlite` の `pages` にある同名ページのIDを使い、無ければ KonaWiki2 の ID を使うためです
- 既存のメタ(タグなど)は保持され、`private` だけが追加されます(既存の `page_id` / `page` も書き換えません)。再実行しても安全です
- 既存のメタが読めない/壊れている場合や、`.meta` 配下の経路にシンボリックリンクがある場合は、上書きせずスキップして報告します
- ページ名に `..` や絶対パスを含む行はスキップし、最後に処理件数とスキップ件数を表示します
- 公開サイトに切り替える前に、非公開ページが未ログインで開けないことを確認してください

## meta_table の引き継ぎ

KonaWiki2 の `#meta_table` (物件情報のような「決まった項目の表」) は、定義と値を分けて引き継ぎます。機能の詳細は [meta_table](meta_table.md) を参照してください。

- **定義**: ページ本文の `{{#meta_table {JSON}}}` を、KonaWiki3 では `{{{#meta_table ... }}}` ブロックに書き直します。ページを一度表示すると、定義が `private/meta_table.json` に保存されます
- **値**: KonaWiki2 の `konawiki_sub.db` の `sublogs` (`plug_name='meta_table'`) を、ページメタの `meta_table` キーへ移行します

```sh
php script/kona2to3_meta_table.php /path/to/konawiki2/data /path/to/kona3dir.def.php
```

- 第1引数: KonaWiki2 の `konawiki.db` と `konawiki_sub.db` があるフォルダ
- 第2引数: 移行先サイトの `kona3dir.def.php` (省略時はカレントディレクトリ、なければスクリプトの隣のもの)
- **実行順**: ページテキストの変換と `kona2to3_counter.php` の**後**に実行してください (`kona2to3_private.php` と同じ理由です)
- 既存のメタ (タグ・`private` など) は保持されます。再実行しても安全です
- 既存のメタが読めない/壊れている場合、`.meta` 配下にシンボリックリンクがある場合、対応するページが無い行は、スキップして報告します。最後に処理件数とスキップ件数を表示します

## 5. 設定ファイル

### kona3dir.def.php

`index.php` と同じフォルダに置きます。データフォルダを KonaWiki2 と分ける例です。

```php
<?php
define('KONA3_DIR_ENGINE',  __DIR__ . '/kona3engine');
define('KONA3_DIR_SKIN',    __DIR__ . '/skin');
define('KONA3_DIR_DATA',    __DIR__ . '/data-v3');
define('KONA3_DIR_PRIVATE', __DIR__ . '/private-v3');
define('KONA3_DIR_CACHE',   __DIR__ . '/cache-v3');
```

- エンジンを別フォルダに置く場合は、その場所を指定してください
- **skin フォルダは kona3engine の中ではなく、エンジンの隣(リポジトリ直下)にあります**。`KONA3_DIR_SKIN` の指し先を間違えると、指定したスキンのCSSが当たらず標準CSSにフォールバックします
- 設定を変えた後は `cache` フォルダの中身を消してから表示を確認してください(古いテンプレートキャッシュが残っていると切り替わりません)

### private/kona3conf.json.php

サイトのタイトルやスキンなどを指定します。移行先の private フォルダに置いてください(移行スクリプトの対象フォルダと同じ場所です)。

## 6. 添付ファイルの引き継ぎ

KonaWiki2 の添付ファイルは、DB の `attach` テーブルで「ページID → 添付ID → 元ファイル名」を管理し、実ファイルは添付フォルダ内に `<添付ID>.<拡張子>` で保存されています。KonaWiki3 ではページのデータフォルダ (`data/<ページ名>/`) にファイルを置く方式のため、振り分けが必要です。

```sh
php script/kona2to3_attach.php /path/to/konawiki2/data /path/to/konawiki2/attach /path/to/kona3dir.def.php
```

- 第1引数: KonaWiki2 の `konawiki.db` があるフォルダ
- 第2引数: KonaWiki2 の添付フォルダ (サイトによって場所が異なります。`konawiki.ini.php` の `dir.attach` を確認してください)
- 処理内容
  - 各添付を `data/<ページ名>/<元ファイル名>` へコピーする
  - 移行先に同名で内容の異なるファイルがある場合は上書きせず、名前を変えてコピーする (再実行しても安全)
  - 実ファイルが見つからない行と、DB に無い実ファイルは、最後に一覧で報告する
- ページ内の添付一覧は `#attachfiles` プラグインで表示できます (KonaWiki2 と同名のプラグインを用意しました)

## 7. 移行後の確認

- 主要ページが表示され、タイトルとスキンが設定どおりになっていること
- `go.php?{旧ID}` が全件、正しいページへリダイレクトすること
- #counter を置いたページで、移行した累計値が表示され、アクセスで加算されること
- カウンター履歴(ログイン後、#counter のリンク先)で月別の値が見えること
- #attachfiles を置いたページで、移行した添付ファイル(画像・PDF)が表示・ダウンロードできること
