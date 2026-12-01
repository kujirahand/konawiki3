<?php
// KonaWiki2 -> KonaWiki3 へ添付ファイルを移行するスクリプト (CLI専用)
//
// 使い方:
//   php script/kona2to3_attach.php <KonaWiki2のdataフォルダ> <KonaWiki2の添付フォルダ> [kona3dir.def.php のパス]
//   - KonaWiki2のdataフォルダ: konawiki.db があるフォルダ
//   - KonaWiki2の添付フォルダ: <attach.id>.<拡張子> の形式でファイルが保存されたフォルダ
//   - kona3dir.def.php: 省略時は、このスクリプトを置いたリポジトリ直下の
//     kona3dir.def.php を使う
//
// やること:
//   konawiki.db の logs (id→name) と attach (id, log_id, name) を読み、
//   <添付フォルダ>/<attach.id>.<拡張子> を KONA3_DIR_DATA/<ページ名>/<元ファイル名> へコピーする。
//   コピー先に同名ファイルがある場合 (同一ページ内の重複も含む):
//     - 内容が同一 (サイズと md5) なら already としてスキップする
//     - 異なれば上書きせず <拡張子なし名>_<attach.id>.<拡張子> に変える
//       (それも使われていれば _<attach.id>_2, _<attach.id>_3 ... と空くまで試す)
//   添付フォルダ内で DB のどの行からも参照されていないファイルは、最後に not in DB として表示する (コピーしない)。
//   再実行しても安全 (同一内容は already になり、上書きしない)。

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo "This script is CLI only.\n";
    exit(1);
}
if (count($argv) < 3) {
    echo "[Usage] php kona2to3_attach.php (konawiki2 data dir) (konawiki2 attach dir) [kona3dir.def.php]\n";
    exit(1);
}
$kona2_dir = rtrim($argv[1], '/');
$attach_dir = rtrim($argv[2], '/');
$def_file = $argv[3] ?? (dirname(__DIR__) . '/kona3dir.def.php');
if (!file_exists($def_file)) {
    fwrite(STDERR, "kona3dir.def.php not found: $def_file\n");
    exit(1);
}
if (!is_dir($attach_dir)) {
    fwrite(STDERR, "attach dir not found: $attach_dir\n");
    exit(1);
}
require_once $def_file;
$data_dir = KONA3_DIR_DATA;
echo "def: $def_file\n";
echo "DATA: $data_dir\n";
echo "ATTACH(src): $attach_dir\n";

$kona2_db_file = $kona2_dir . '/konawiki.db';
if (!file_exists($kona2_db_file)) {
    fwrite(STDERR, "konawiki.db not found in: $kona2_dir\n");
    exit(1);
}
$k2 = new PDO('sqlite:' . $kona2_db_file);
$k2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$n = $k2->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='attach'")->fetchColumn();
if ($n == 0) {
    fwrite(STDERR, "KonaWiki2 DB has no table: attach (nothing to migrate)\n");
    exit(1);
}

$pages = []; // id => name
foreach ($k2->query('SELECT id, name FROM logs') as $r) {
    $pages[intval($r['id'])] = $r['name'];
}

$data_real = realpath($data_dir);
if ($data_real === false) {
    fwrite(STDERR, "DATA dir not found: $data_dir\n");
    exit(1);
}

// 2つのファイルが同一内容か (サイズと md5 で比較)
function same_file($a, $b)
{
    return filesize($a) === filesize($b) && md5_file($a) === md5_file($b);
}

$total = 0;
$copied = 0;
$already = 0;
$missing = []; // [ページ名, 元ファイル名]
$used = [];    // ページ名 => [ファイル名 => true]
$dst_ok = [];  // ページ名 => 移行先フォルダ (使えない場合は false)
$referenced = []; // DB から参照されている添付フォルダ内のファイル名 => true
foreach ($k2->query('SELECT id, log_id, name FROM attach ORDER BY id') as $r) {
    $total++;
    $aid = intval($r['id']);
    $lid = intval($r['log_id']);
    $name = (string)$r['name'];
    $page = $pages[$lid] ?? null;
    $ext = pathinfo($name, PATHINFO_EXTENSION);
    $src_name = $aid . ($ext !== '' ? ".$ext" : '');
    // DB から参照されているファイルとして先に記録する
    // (ページが無い行のファイルが「DBに無い」と誤報告されないように)
    $referenced[$src_name] = true;
    if ($page === null) {
        echo "SKIP: attach id=$aid has no page (log_id=$lid)\n";
        $missing[] = ["(log_id=$lid)", $name];
        continue;
    }
    $src = $attach_dir . '/' . $src_name;
    // シンボリックリンクは、添付フォルダの外のファイルを持ち込む恐れがあるため対象外
    if (is_link($src) || !is_file($src)) {
        $missing[] = [$page, $name];
        continue;
    }
    // ファイル名は basename に限定し、ドットで始まる名前や '..' を無害化する
    $fname = str_replace(['/', '\\', '..'], '_', basename(str_replace('\\', '/', $name)));
    $fname = ltrim($fname, '.');
    if ($fname === '') {
        $fname = (string)$aid . ($ext !== '' ? ".$ext" : '');
    }
    // 移行先フォルダを用意し、data の配下であることを確認する (ページごとに1回)
    if (!array_key_exists($page, $dst_ok)) {
        // ページ名の '..' は除去する (kona3getWikiFile と同じ方針)
        $dst_dir = $data_dir . '/' . str_replace('..', '', $page);
        $dst_ok[$page] = false;
        if (!is_dir($dst_dir) && !mkdir($dst_dir, 0777, true)) {
            fwrite(STDERR, "mkdir failed: $dst_dir\n");
        } else {
            $real = realpath($dst_dir);
            if ($real === false || strpos($real, $data_real . DIRECTORY_SEPARATOR) !== 0) {
                echo "SKIP: [$page] destination is outside of DATA (symlink?): $dst_dir\n";
            } else {
                $dst_ok[$page] = $dst_dir;
            }
        }
    }
    $dst_dir = $dst_ok[$page];
    if ($dst_dir === false) {
        $missing[] = [$page, $name];
        continue;
    }
    // 空いている名前を探す: 元の名前 -> <名前>_<id> -> <名前>_<id>_2, _3 ...
    // 「使われている」= 今回このページに割り当て済み、または移行先に実在する
    $base = pathinfo($fname, PATHINFO_FILENAME);
    $fext = pathinfo($fname, PATHINFO_EXTENSION);
    $dot_ext = ($fext !== '' ? ".$fext" : '');
    $cand = $fname;
    $seq = 1;
    $is_same = false;
    while (true) {
        $path = $dst_dir . '/' . $cand;
        if (!isset($used[$page][$cand])) {
            if (!is_link($path) && !file_exists($path)) {
                break; // 空き
            }
            if (is_file($path) && !is_link($path) && same_file($src, $path)) {
                $is_same = true;
                break;
            }
        }
        $seq++;
        $cand = $base . '_' . $aid . ($seq > 2 ? '_' . ($seq - 1) : '') . $dot_ext;
    }
    $used[$page][$cand] = true;
    if ($cand !== $fname) {
        echo "RENAME: [$page] $fname -> $cand (name already in use)\n";
    }
    if ($is_same) {
        echo "already: [$page] $cand\n";
        $already++;
        continue;
    }
    if (!copy($src, $dst_dir . '/' . $cand)) {
        fwrite(STDERR, "copy failed: $src -> $dst_dir/$cand\n");
        $missing[] = [$page, $name];
        continue;
    }
    $copied++;
}

// DB に無い実ファイル (コピーはしない)
$not_in_db = [];
foreach (scandir($attach_dir) as $f) {
    if ($f[0] === '.' || !is_file($attach_dir . '/' . $f)) {
        continue;
    }
    if (!isset($referenced[$f])) {
        $not_in_db[] = $f;
    }
}
if ($not_in_db) {
    echo "\n--- not in DB (not copied): " . count($not_in_db) . " ---\n";
    foreach (array_slice($not_in_db, 0, 20) as $f) {
        echo "  $f\n";
    }
    if (count($not_in_db) > 20) {
        echo "  ... and " . (count($not_in_db) - 20) . " more\n";
    }
}

if ($missing) {
    echo "\n--- not found / not copied ---\n";
    foreach ($missing as $m) {
        echo "  [{$m[0]}] {$m[1]}\n";
    }
}
echo "\ntotal=$total copied=$copied already=$already missing=" . count($missing) .
    " not_in_db=" . count($not_in_db) . "\n";
echo "done.\n";
