<?php
// KonaWiki2 -> KonaWiki3 へ、meta_table の値 (sublogs, plug_name='meta_table') を移行するスクリプト (CLI専用)
//
// 使い方:
//   php script/kona2to3_meta_table.php <KonaWiki2のdataフォルダ> [kona3dir.def.php のパス]
//   - KonaWiki2のdataフォルダ: konawiki.db と konawiki_sub.db があるフォルダ
//   - kona3dir.def.php: 省略時は、カレントディレクトリの kona3dir.def.php、
//     なければこのスクリプトの隣 (リポジトリ直下) の kona3dir.def.php を使う
//
// やること:
//   sublogs の各行の body (JSON: 項目名→値) を、対応ページの
//   data/.meta/<ページ>.json の 'meta_table' キーへ書き込む (既存メタの他のキーは保持)。
//
// 実行順: ページテキストの変換と、info.sqlite へのページ登録 (kona2to3_counter.php) の後に実行する。
// 定義 (#meta_table ブロック) はページ本文に書かれているので、ページを一度表示すると
// private/meta_table.json に保存される。詳しくは docs/kona2to3-upgrade.md を参照。
// 再実行しても安全 (同じ内容を書き直すだけ)。

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo "This script is CLI only.\n";
    exit(1);
}

// メタファイルのパス・ページ名検査・書き込み先検査は kona2to3_private.php と共通
require_once __DIR__ . '/kona2to3_private.php';

/**
 * 1ページ分の meta_table の値を書き込む
 * 既存メタが読めない/壊れている場合は上書きせずスキップする。
 * @param string $data_dir
 * @param string $page ページ名
 * @param int $page_id
 * @param string $body K2 sublogs の body (JSON)
 * @return string|true 書き込みに成功したら true、スキップ/失敗時は理由の文字列
 */
function kona2to3_meta_table_writeMeta($data_dir, $page, $page_id, $body)
{
    $values = json_decode((string)$body, true);
    if (!is_array($values)) {
        return 'meta_table body is invalid JSON';
    }
    $clean = [];
    foreach ($values as $k => $v) {
        if (is_scalar($v) || $v === null) {
            $clean[(string)$k] = (string)$v;
        }
    }
    $file = kona2to3_private_metaFile($data_dir, $page);
    $meta = [];
    if (file_exists($file) || is_link($file)) {
        $raw = is_file($file) ? @file_get_contents($file) : false;
        if ($raw === false) {
            return 'existing meta is unreadable';
        }
        $old = json_decode($raw, true);
        if (!is_array($old)) {
            return 'existing meta is invalid JSON';
        }
        $meta = $old;
    }
    $check = kona2to3_private_checkTarget($data_dir, $file);
    if ($check !== true) {
        return $check;
    }
    $meta['meta_table'] = $clean;
    if (!array_key_exists('page_id', $meta)) {
        $meta['page_id'] = $page_id;
    }
    if (!array_key_exists('page', $meta)) {
        $meta['page'] = $page;
    }
    if (!isset($meta['created_at'])) {
        $meta['created_at'] = time();
    }
    $meta['updated_at'] = time();
    $json = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) {
        return 'write failed';
    }
    // 同じディレクトリの一時ファイルへ完全に書いてから rename で置き換える
    $tmp = @tempnam(dirname($file), 'meta_table_');
    if ($tmp === false) {
        return 'write failed';
    }
    if (file_put_contents($tmp, $json) !== strlen($json) ||
        !@chmod($tmp, 0666 & ~umask()) || !@rename($tmp, $file)) {
        @unlink($tmp);
        return 'write failed';
    }
    return true;
}

/**
 * K3 の info.sqlite から [ページ名 => page_id] を読む
 * @param string $info_file info.sqlite のパス
 * @return array|false ファイルが無ければ空配列、あるのに読めなければ false
 */
function kona2to3_meta_table_loadK3Ids($info_file)
{
    if (!file_exists($info_file)) {
        return [];
    }
    $ids = [];
    try {
        $idb = new PDO('sqlite:' . $info_file);
        $idb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $st = $idb->query('SELECT page_id, name FROM pages');
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $ids[(string)$r['name']] = intval($r['page_id']);
        }
    } catch (Throwable $e) {
        return false;
    }
    return $ids;
}

/**
 * K3 の data 配下に、ページのテキストファイル (.txt または .md) があるか
 * @param string $data_dir KONA3_DIR_DATA
 * @param string $page ページ名
 * @return bool
 */
function kona2to3_meta_table_pageExists($data_dir, $page)
{
    $base = rtrim($data_dir, '/') . '/' . $page;
    return is_file($base . '.txt') || is_file($base . '.md');
}

/**
 * page_id を決める。K3 の info.sqlite に同名ページがあればその id、無ければ K2 の logs.id
 * @param array $k3_ids [ページ名 => page_id]
 * @param string $name
 * @param int $log_id
 * @return int
 */
function kona2to3_meta_table_pageId($k3_ids, $name, $log_id)
{
    return isset($k3_ids[$name]) ? $k3_ids[$name] : $log_id;
}

function kona2to3_meta_table_main($argv)
{
    if (count($argv) < 2) {
        echo "[Usage] php kona2to3_meta_table.php (konawiki2 data dir) [kona3dir.def.php]\n";
        return 1;
    }
    $kona2_dir = rtrim($argv[1], '/');
    if (isset($argv[2])) {
        $def_file = $argv[2];
    } else if (file_exists(getcwd() . '/kona3dir.def.php')) {
        $def_file = getcwd() . '/kona3dir.def.php';
    } else {
        $def_file = dirname(__DIR__) . '/kona3dir.def.php';
    }
    if (!file_exists($def_file)) {
        fwrite(STDERR, "kona3dir.def.php not found: $def_file\n");
        return 1;
    }
    require_once $def_file;
    $data_dir = KONA3_DIR_DATA;
    $private_dir = KONA3_DIR_PRIVATE;
    echo "def: $def_file\n";
    echo "DATA: $data_dir\n";

    $kona2_db_file = $kona2_dir . '/konawiki.db';
    $kona2_sub_file = $kona2_dir . '/konawiki_sub.db';
    foreach ([$kona2_db_file, $kona2_sub_file] as $f) {
        if (!file_exists($f)) {
            fwrite(STDERR, basename($f) . " not found in: $kona2_dir\n");
            return 1;
        }
    }
    $k2 = new PDO('sqlite:' . $kona2_db_file);
    $k2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $names = [];
    foreach ($k2->query('SELECT id, name FROM logs') as $r) {
        $names[intval($r['id'])] = (string)$r['name'];
    }
    $sub = new PDO('sqlite:' . $kona2_sub_file);
    $sub->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $rows = $sub->query("SELECT log_id, body FROM sublogs WHERE plug_name='meta_table' ORDER BY log_id")
        ->fetchAll(PDO::FETCH_ASSOC);

    // K3 側の page_id (あれば優先)
    $info_file = $private_dir . '/info.sqlite';
    $k3_ids = kona2to3_meta_table_loadK3Ids($info_file);
    if ($k3_ids === false) {
        fwrite(STDERR, "info.sqlite exists but cannot be read: $info_file (aborted)\n");
        return 1;
    }
    if (!file_exists($info_file)) {
        echo "info.sqlite not found; using KonaWiki2 ids\n";
    }

    $done = 0;
    $skipped = 0;
    foreach ($rows as $r) {
        $log_id = intval($r['log_id']);
        if (!isset($names[$log_id])) {
            echo "SKIP (no page for log_id): $log_id\n";
            $skipped++;
            continue;
        }
        $name = $names[$log_id];
        if (!kona2to3_private_isSafeName($name)) {
            echo "SKIP (invalid page name): $name\n";
            $skipped++;
            continue;
        }
        if (!kona2to3_meta_table_pageExists($data_dir, $name)) {
            echo "SKIP (page file not found in K3 data): $name\n";
            $skipped++;
            continue;
        }
        $page_id = kona2to3_meta_table_pageId($k3_ids, $name, $log_id);
        $res = kona2to3_meta_table_writeMeta($data_dir, $name, $page_id, $r['body']);
        if ($res !== true) {
            echo "SKIP ($res): $name\n";
            $skipped++;
            continue;
        }
        echo "meta_table: $name\n";
        $done++;
    }
    echo "done. processed=$done skipped=$skipped\n";
    return 0;
}

// 直接実行されたときだけ処理する (テストから require してもよい)
if (isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    exit(kona2to3_meta_table_main($argv));
}
