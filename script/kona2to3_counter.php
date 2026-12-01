<?php
// KonaWiki2 -> KonaWiki3 へ #counter のアクセス数を移行するスクリプト (CLI専用)
//
// 使い方:
//   php script/kona2to3_counter.php <KonaWiki2のdataフォルダ> [kona3dir.def.php のパス]
//   - KonaWiki2のdataフォルダ: konawiki.db と konawiki_sub.db があるフォルダ
//   - kona3dir.def.php: 省略時は、このスクリプトを置いたリポジトリ直下の
//     kona3dir.def.php を使う
//
// やること:
//   1. KonaWiki2 の konawiki.db (logs) と konawiki_sub.db
//      (mcounter_total / mcounter_day) から移行データを作る
//   2. KonaWiki3 のデータフォルダへ counter-data.json (移行データの控え) と
//      .kona3_page_id.json (legacy page IDs) を書き出す
//   3. private/info.sqlite の pages を旧IDにそろえ、全ページを先行登録する
//   4. private/subdb.sqlite に counter / counter_month を用意し、
//      移行データを投入する (既存値の方が大きい場合はそちらを残す)
//
// 詳しくは docs/kona2to3-upgrade.md を参照。
// 再実行しても安全 (カウントが減ることはない)。

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo "This script is CLI only.\n";
    exit(1);
}
if (count($argv) < 2) {
    echo "[Usage] php kona2to3_counter.php (konawiki2 data dir) [kona3dir.def.php]\n";
    exit(1);
}
$kona2_dir = rtrim($argv[1], '/');
$def_file = $argv[2] ?? (dirname(__DIR__) . '/kona3dir.def.php');
if (!file_exists($def_file)) {
    fwrite(STDERR, "kona3dir.def.php not found: $def_file\n");
    exit(1);
}
require_once $def_file;
$data_dir = KONA3_DIR_DATA;
$private_dir = KONA3_DIR_PRIVATE;
$engine_dir = defined('KONA3_DIR_ENGINE') ? KONA3_DIR_ENGINE : (dirname(__DIR__) . '/kona3engine');
echo "def: $def_file\n";
echo "DATA: $data_dir\n";
echo "PRIVATE: $private_dir\n";

// ---------- 1) KonaWiki2 から移行データを作る ----------
$kona2_db_file = $kona2_dir . '/konawiki.db';
$kona2_sub_file = $kona2_dir . '/konawiki_sub.db';
if (!file_exists($kona2_db_file) || !file_exists($kona2_sub_file)) {
    fwrite(STDERR, "konawiki.db / konawiki_sub.db not found in: $kona2_dir\n");
    exit(1);
}
$k2 = new PDO('sqlite:' . $kona2_db_file);
$k2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pages = []; // name => id
$valid_ids = [];
foreach ($k2->query('SELECT id, name FROM logs ORDER BY id') as $r) {
    $pages[$r['name']] = intval($r['id']);
    $valid_ids[intval($r['id'])] = true;
}
$k2s = new PDO('sqlite:' . $kona2_sub_file);
$k2s->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach (['mcounter_total', 'mcounter_day'] as $tbl) {
    $n = $k2s->query(
        "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='$tbl'"
    )->fetchColumn();
    if ($n == 0) {
        fwrite(STDERR, "KonaWiki2 sub DB has no table: $tbl (nothing to migrate)\n");
        exit(1);
    }
}
if (!$pages) {
    fwrite(STDERR, "KonaWiki2 logs is empty (nothing to migrate)\n");
    exit(1);
}
$totals = []; // [id, total, mtime]
foreach ($k2s->query('SELECT log_id, total, mtime FROM mcounter_total ORDER BY log_id') as $r) {
    if (!isset($valid_ids[intval($r['log_id'])])) {
        continue; // 削除済みページは対象外
    }
    $totals[] = [intval($r['log_id']), intval($r['total']), intval($r['mtime'])];
}
// 日別を JST の年月で集計する (KonaWiki2 の履歴表示と同じ単位)
$monthly_map = []; // "id-year-month" => [id, year, month, value, mtime]
$tz = new DateTimeZone('Asia/Tokyo');
foreach ($k2s->query('SELECT log_id, stime, value, mtime FROM mcounter_day') as $r) {
    $lid = intval($r['log_id']);
    if (!isset($valid_ids[$lid])) {
        continue;
    }
    $d = (new DateTime('@' . intval($r['stime'])))->setTimezone($tz);
    $y = intval($d->format('Y'));
    $m = intval($d->format('n'));
    $key = "$lid-$y-$m";
    if (!isset($monthly_map[$key])) {
        $monthly_map[$key] = [$lid, $y, $m, 0, 0];
    }
    $monthly_map[$key][3] += intval($r['value']);
    $monthly_map[$key][4] = max($monthly_map[$key][4], intval($r['mtime']));
}
$monthly = array_values($monthly_map);
sort($monthly);
$data = ['pages' => $pages, 'totals' => $totals, 'monthly' => $monthly];
echo 'KonaWiki2: ' . count($pages) . ' pages, ' . count($totals) . ' totals, ' .
    count($monthly) . " monthly rows\n";

// ---------- 共通処理 ----------
function apply_sql_file($pdo, $file)
{
    $sql = file_get_contents($file);
    $sql = str_replace('CREATE TABLE ', 'CREATE TABLE IF NOT EXISTS ', $sql);
    $sql = str_replace('CREATE UNIQUE INDEX ', 'CREATE UNIQUE INDEX IF NOT EXISTS ', $sql);
    $sql = str_replace('CREATE INDEX ', 'CREATE INDEX IF NOT EXISTS ', $sql);
    foreach (explode(';', $sql) as $stmt) {
        $bare = trim(preg_replace('#/\*.*?\*/#s', '', $stmt));
        if ($bare === '') {
            continue;
        }
        if (stripos($bare, 'INSERT INTO meta') === 0) {
            $n = $pdo->query("SELECT COUNT(*) FROM meta WHERE name='dbversion'")->fetchColumn();
            if ($n > 0) {
                continue;
            }
        }
        $pdo->exec($stmt);
    }
}

function table_exists($pdo, $name)
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=?");
    $st->execute([$name]);
    return $st->fetchColumn() > 0;
}

// ---------- 2) counter-data.json と legacy page IDs ----------
if (!is_dir($data_dir)) {
    mkdir($data_dir, 0777, true);
}
$json_file = $data_dir . '/counter-data.json';
file_put_contents($json_file, json_encode($data, JSON_UNESCAPED_UNICODE) . "\n");
echo "wrote $json_file\n";
$legacy_file = $data_dir . '/.kona3_page_id.json';
file_put_contents(
    $legacy_file,
    json_encode($pages, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n"
);
echo "wrote $legacy_file (" . count($pages) . " pages)\n";

// ---------- 3) info.sqlite の pages を旧IDにそろえる ----------
if (!is_dir($private_dir)) {
    mkdir($private_dir, 0777, true);
}
$info_file = $private_dir . '/info.sqlite';
$info_sql_file = $engine_dir . '/template/info.sql';
try {
    $idb = null;
    $need_template = false;
    if (file_exists($info_file)) {
        $idb = new PDO('sqlite:' . $info_file);
        $idb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $n_tables = $idb->query(
            "SELECT COUNT(*) FROM sqlite_master WHERE type='table'"
        )->fetchColumn();
        if ($n_tables == 0) {
            // テーブルが1つも無い空ファイルは、エンジンの初期化を邪魔するので消す
            $idb = null;
            unlink($info_file);
            echo "info.sqlite: removed an empty file (no tables)\n";
            $need_template = true;
        } else {
            // 必要なテーブルのどれかが欠けていたらテンプレートで補う
            foreach (['pages', 'page_history', 'tags', 'users', 'meta', 'email_logs'] as $tbl) {
                if (!table_exists($idb, $tbl)) {
                    $need_template = true;
                    break;
                }
            }
        }
    } else {
        $need_template = true;
    }
    if ($need_template) {
        if (!file_exists($info_sql_file)) {
            echo "info.sqlite: SKIPPED - template not found: $info_sql_file\n";
            $idb = null;
        } else {
            if ($idb === null) {
                $idb = new PDO('sqlite:' . $info_file);
                $idb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            }
            apply_sql_file($idb, $info_sql_file);
            echo "info.sqlite: initialized from template/info.sql\n";
        }
    }
    if ($idb === null) {
        // テンプレートが無いなどで pages を用意できない場合は、page_id と
        // カウンターが対応しない状態を作らないよう、ここで中止する
        fwrite(STDERR, "info.sqlite is not ready; aborted before seeding counters.\n");
        exit(1);
    }
    // --- IDの付け替え計画を作る ---
    // 対象: 旧IDと違うIDで登録済みの移行対象ページ、および、
    //       他ページの旧IDを占有している無関係なページ (新しいIDへ退避)
    $rows = $idb->query('SELECT page_id, name FROM pages')->fetchAll(PDO::FETCH_ASSOC);
    $by_id = [];   // cur_id => name
    $by_name = []; // name => cur_id
    foreach ($rows as $r) {
        $by_id[intval($r['page_id'])] = $r['name'];
        $by_name[$r['name']] = intval($r['page_id']);
    }
    $legacy_max = intval(max($pages));
    $cur_max = $by_id ? intval(max(array_keys($by_id))) : 0;
    $fresh = max($legacy_max, $cur_max) + 1; // 退避先IDの採番
    $moves = []; // cur_id => final_id
    foreach ($pages as $name => $lid) {
        $lid = intval($lid);
        if (isset($by_name[$name]) && $by_name[$name] !== $lid) {
            $moves[$by_name[$name]] = $lid;
        }
        if (isset($by_id[$lid]) && $by_id[$lid] !== $name) {
            // 旧IDの占有者は退避 (そのページ自身が移行対象で移動予定の場合を除く)
            if (!isset($moves[$lid])) {
                $moves[$lid] = $fresh++;
            }
        }
    }
    // 付け替えと全ページ登録は1つのトランザクションで行う
    // (途中で失敗した場合に付け替えだけが確定するのを防ぐ)
    $idb->beginTransaction();
    if ($moves) {
        // 一時IDは既存ID・最終IDの最大値より上から行ごとに割り当てる
        // (固定オフセット方式だと大きなIDがある環境で衝突するため)
        $temp_base = max($fresh, intval(max(array_values($moves)))) + 1;
        $idb->exec('CREATE TEMP TABLE idmap (old_id INTEGER PRIMARY KEY, tmp_id INTEGER, new_id INTEGER)');
        $st = $idb->prepare('INSERT INTO idmap VALUES (?, ?, ?)');
        $tmp = $temp_base;
        foreach ($moves as $old => $new) {
            $st->execute([$old, $tmp++, $new]);
        }
        foreach (['pages', 'page_history', 'tags'] as $tbl) {
            if (!table_exists($idb, $tbl)) {
                continue;
            }
            $idb->exec("UPDATE $tbl SET page_id =
                          (SELECT tmp_id FROM idmap WHERE old_id = page_id)
                        WHERE page_id IN (SELECT old_id FROM idmap)");
            $idb->exec("UPDATE $tbl SET page_id =
                          (SELECT new_id FROM idmap WHERE tmp_id = page_id)
                        WHERE page_id IN (SELECT tmp_id FROM idmap)");
        }
        echo "info.sqlite: remapped " . count($moves) . " page ids to legacy ids\n";
    }
    // 全ページを旧IDで登録 (既存はそのまま)
    $now = time();
    $st_ins = $idb->prepare(
        'INSERT OR IGNORE INTO pages (page_id, name, ctime, mtime) VALUES (?, ?, ?, ?)'
    );
    foreach ($pages as $name => $lid) {
        $st_ins->execute([intval($lid), $name, $now, $now]);
    }
    $idb->commit();
    $n_pages = $idb->query('SELECT COUNT(*) FROM pages')->fetchColumn();
    echo "info.sqlite: $n_pages pages registered\n";
} catch (Throwable $e) {
    if (isset($idb) && $idb instanceof PDO && $idb->inTransaction()) {
        $idb->rollBack();
    }
    fwrite(STDERR, "info.sqlite setup failed: " . $e->getMessage() . "\n");
    fwrite(STDERR, "Aborted before seeding counters.\n");
    exit(1);
}

// ---------- 4) subdb.sqlite ----------
$subdb_file = $private_dir . '/subdb.sqlite';
$pdo = null;
try {
    $pdo = new PDO('sqlite:' . $subdb_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->query('SELECT 1 FROM sqlite_master LIMIT 1');
} catch (Exception $e) {
    $bak = $subdb_file . '.bak-' . date('YmdHis');
    rename($subdb_file, $bak);
    echo "subdb.sqlite was broken; moved to $bak\n";
    $pdo = new PDO('sqlite:' . $subdb_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}
$schema_file = $engine_dir . '/template/subdb.sql';
if (file_exists($schema_file)) {
    apply_sql_file($pdo, $schema_file);
} else {
    $pdo->exec('CREATE TABLE IF NOT EXISTS counter (
        page_id INTEGER PRIMARY KEY, value INTEGER DEFAULT 0, mtime INTEGER DEFAULT 0)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS counter_month (
        counter_id INTEGER PRIMARY KEY, page_id INTEGER, year INTEGER, month INTEGER,
        value INTEGER DEFAULT 0, mtime INTEGER DEFAULT 0)');
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS counter_month_index
        ON counter_month (page_id, year, month)');
}
$pdo->beginTransaction();
// mtime は、採用した value の側のものを残す (値と時刻の対応を壊さない)
$stmt_total = $pdo->prepare(
    'INSERT INTO counter (page_id, value, mtime) VALUES (?, ?, ?)
     ON CONFLICT(page_id) DO UPDATE SET
       value = MAX(value, excluded.value),
       mtime = CASE
         WHEN excluded.value > value THEN excluded.mtime
         WHEN excluded.value = value THEN MAX(mtime, excluded.mtime)
         ELSE mtime END'
);
foreach ($totals as $row) {
    $stmt_total->execute($row);
}
$stmt_month = $pdo->prepare(
    'INSERT INTO counter_month (page_id, year, month, value, mtime) VALUES (?, ?, ?, ?, ?)
     ON CONFLICT(page_id, year, month) DO UPDATE SET
       value = MAX(value, excluded.value),
       mtime = CASE
         WHEN excluded.value > value THEN excluded.mtime
         WHEN excluded.value = value THEN MAX(mtime, excluded.mtime)
         ELSE mtime END'
);
foreach ($monthly as $row) {
    $stmt_month->execute($row);
}
$pdo->commit();

$n_total = $pdo->query('SELECT COUNT(*) FROM counter')->fetchColumn();
$sum = $pdo->query('SELECT SUM(value) FROM counter')->fetchColumn();
$n_month = $pdo->query('SELECT COUNT(*) FROM counter_month')->fetchColumn();
echo "subdb.sqlite: counter rows=$n_total sum=$sum, counter_month rows=$n_month\n";
echo "done.\n";
