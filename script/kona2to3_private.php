<?php
// KonaWiki2 -> KonaWiki3 へ、ページ単位の「非公開」フラグ (logs.private) を移行するスクリプト (CLI専用)
//
// 使い方:
//   php script/kona2to3_private.php <KonaWiki2のdataフォルダ> [kona3dir.def.php のパス]
//   - KonaWiki2のdataフォルダ: konawiki.db があるフォルダ
//   - kona3dir.def.php: 省略時は、カレントディレクトリの kona3dir.def.php、
//     なければこのスクリプトの隣 (リポジトリ直下) の kona3dir.def.php を使う
//
// やること:
//   KonaWiki2 の logs テーブルで private != 0 のページについて、
//   data/.meta/<ページ>.json に private=true を書き込む (既存のメタは保持してマージ)。
//
// 実行順: ページテキストの変換と、info.sqlite へのページ登録
// (kona2to3_counter.php) の後に実行する。詳しくは docs/kona2to3-upgrade.md を参照。
// 再実行しても安全 (同じ内容を書き直すだけ)。

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo "This script is CLI only.\n";
    exit(1);
}

/**
 * メタ情報ファイルのパスを返す (kona3db_getPageMetaFile と同じ規則)
 * 編集可能拡張子 (.txt / .md) を除去し、階層はそのまま data/.meta/ 以下に置く。
 * @param string $data_dir KONA3_DIR_DATA
 * @param string $page ページ名
 * @return string
 */
function kona2to3_private_metaFile($data_dir, $page)
{
    if (preg_match('#\.(txt|md)$#', $page)) {
        $page = preg_replace('#\.(txt|md)$#', '', $page);
    }
    return rtrim($data_dir, '/') . '/.meta/' . $page . '.json';
}

/**
 * 移行してよいページ名か ('..'・絶対パス・制御文字・バックスラッシュを含むものは不可)
 * @param string $page
 * @return bool
 */
function kona2to3_private_isSafeName($page)
{
    if (!is_string($page) || $page === '') {
        return false;
    }
    if (strpos($page, '..') !== false) {
        return false;
    }
    if ($page[0] === '/' || preg_match('#^[A-Za-z]:#', $page)) {
        return false;
    }
    if (preg_match('/[\x00-\x1F\x7F\\\\]/', $page)) {
        return false;
    }
    return true;
}

/**
 * 書き込み先 $file が .meta ルート配下にあり、経路にシンボリックリンクが無いか確認する
 * 親ディレクトリが無ければ mkdir してから確認する。
 * @param string $data_dir
 * @param string $file メタファイルのパス
 * @return string|true 問題なければ true、だめならスキップ理由
 */
function kona2to3_private_checkTarget($data_dir, $file)
{
    $root = rtrim($data_dir, '/') . '/.meta';
    if (is_link($root)) {
        return 'symlink in path';
    }
    if (!is_dir($root) && !@mkdir($root, 0777, true) && !is_dir($root)) {
        return 'cannot create meta dir';
    }
    $root_real = realpath($root);
    if ($root_real === false) {
        return 'cannot resolve meta dir';
    }
    // .meta ルートから親ディレクトリまでの各階層にリンクが無いか確認しながら作る
    $dir = dirname($file);
    $rel = substr($dir, strlen($root));
    if (strpos($dir, $root) !== 0) {
        return 'outside of meta dir';
    }
    $cur = $root;
    foreach (explode('/', trim($rel, '/')) as $seg) {
        if ($seg === '') {
            continue;
        }
        $cur .= '/' . $seg;
        if (is_link($cur)) {
            return 'symlink in path';
        }
        if (!is_dir($cur) && !@mkdir($cur, 0777) && !is_dir($cur)) {
            return 'cannot create meta dir';
        }
    }
    if (is_link($file)) {
        return 'symlink in path';
    }
    $dir_real = realpath($dir);
    if ($dir_real === false ||
        ($dir_real !== $root_real && strpos($dir_real, $root_real . '/') !== 0)) {
        return 'outside of meta dir';
    }
    return true;
}

/**
 * 1ページ分のメタを書き込む
 * 既存メタが読めない/壊れている場合は上書きせずスキップする。
 * 既存の page_id / page は保持し、無い場合だけ補完する。
 * @param string $data_dir
 * @param string $page ページ名
 * @param int $page_id
 * @return string|true 書き込みに成功したら true、スキップ/失敗時は理由の文字列
 */
function kona2to3_private_writeMeta($data_dir, $page, $page_id)
{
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
    $meta['private'] = true;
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
    if ($json === false || file_put_contents($file, $json, LOCK_EX) === false) {
        return 'write failed';
    }
    return true;
}

function kona2to3_private_main($argv)
{
    if (count($argv) < 2) {
        echo "[Usage] php kona2to3_private.php (konawiki2 data dir) [kona3dir.def.php]\n";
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
    if (!file_exists($kona2_db_file)) {
        fwrite(STDERR, "konawiki.db not found in: $kona2_dir\n");
        return 1;
    }
    $k2 = new PDO('sqlite:' . $kona2_db_file);
    $k2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $rows = $k2->query('SELECT id, name FROM logs WHERE private != 0 ORDER BY id')
        ->fetchAll(PDO::FETCH_ASSOC);

    // K3 側の page_id (あれば優先)
    $k3_ids = [];
    $info_file = $private_dir . '/info.sqlite';
    if (file_exists($info_file)) {
        $idb = new PDO('sqlite:' . $info_file);
        $idb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        try {
            foreach ($idb->query('SELECT page_id, name FROM pages') as $r) {
                $k3_ids[$r['name']] = intval($r['page_id']);
            }
        } catch (Throwable $e) {
            echo "info.sqlite: pages table not readable; using KonaWiki2 ids\n";
        }
    }

    $done = 0;
    $skipped = 0;
    foreach ($rows as $r) {
        $name = (string)$r['name'];
        if (!kona2to3_private_isSafeName($name)) {
            echo "SKIP (invalid page name): $name\n";
            $skipped++;
            continue;
        }
        $page_id = isset($k3_ids[$name]) ? $k3_ids[$name] : intval($r['id']);
        $res = kona2to3_private_writeMeta($data_dir, $name, $page_id);
        if ($res !== true) {
            echo "SKIP ($res): $name\n";
            $skipped++;
            continue;
        }
        echo "private: $name\n";
        $done++;
    }
    echo "done. processed=$done skipped=$skipped\n";
    return 0;
}

// 直接実行されたときだけ処理する (テストから require してもよい)
if (isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    exit(kona2to3_private_main($argv));
}
