<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(__DIR__) . '/plugins/meta_table.inc.php';
require_once dirname(__DIR__, 2) . '/script/kona2to3_meta_table.php';

global $kona3conf;
$kona3conf['page'] = 'mtgrp/A';

// saveValues -> loadValues の往復と、他のメタキーの保持
kona3db_savePageMeta('mtgrp/A', ['tags' => ['x']]);
test_eq(__LINE__, kona3plugins_meta_table_saveValues('mtgrp/A', ['価格' => '<b>1000</b>', 'タイプ' => '売土地']), TRUE, 'saveValues');
test_eq(__LINE__, kona3plugins_meta_table_loadValues('mtgrp/A'), ['価格' => '<b>1000</b>', 'タイプ' => '売土地'], 'loadValues roundtrip');
$meta = kona3db_loadPageMeta('mtgrp/A');
test_eq(__LINE__, $meta['tags'], ['x'], 'tags is kept');
test_eq(__LINE__, kona3plugins_meta_table_loadValues('mtgrp/none'), [], 'no values');

// 定義の保存
$def = ['fields' => ['タイプ', '価格', '備考'], 'select' => ['タイプ' => ['売土地', '中古']]];
test_eq(__LINE__, kona3plugins_meta_table_saveDef('mtgrp', $def), TRUE, 'saveDef');
$defs = kona3plugins_meta_table_loadDefs();
test_eq(__LINE__, $defs['mtgrp'], $def, 'loadDefs');
test_eq(__LINE__, kona3plugins_meta_table_fieldsFor('mtgrp/A', ['価格' => '1']), ['タイプ', '価格', '備考'], 'fieldsFor def');
test_eq(__LINE__, kona3plugins_meta_table_fieldsFor('other/A', ['b' => '1', 'a' => '2']), ['b', 'a'], 'fieldsFor keys');

// 定義ファイルが壊れているときは上書きしない
$defFile = kona3plugins_meta_table_defFile();
$good = file_get_contents($defFile);
file_put_contents($defFile, '{broken');
test_eq(__LINE__, kona3plugins_meta_table_saveDef('mtgrp2', $def), FALSE, 'saveDef refuses broken file');
test_eq(__LINE__, file_get_contents($defFile), '{broken', 'broken defs untouched');
test_eq(__LINE__, kona3plugins_meta_table_loadDefs(), [], 'loadDefs broken is empty');
file_put_contents($defFile, $good);

// 2グループを続けて保存しても両方残る
$defB = ['fields' => ['x'], 'select' => []];
test_eq(__LINE__, kona3plugins_meta_table_saveDef('mtgrpB', $defB), TRUE, 'saveDef group B');
$defs = kona3plugins_meta_table_loadDefs();
test_eq(__LINE__, $defs['mtgrp'], $def, 'group A kept');
test_eq(__LINE__, $defs['mtgrpB'], $defB, 'group B saved');

// #meta_table_show
$html = kona3plugins_meta_table_show_execute([]);
test_assert(__LINE__, strpos($html, '<table') !== FALSE, 'show has table');
test_assert(__LINE__, strpos($html, '&lt;b&gt;1000&lt;/b&gt;') !== FALSE, 'show escapes value');
test_assert(__LINE__, strpos($html, '<b>1000</b>') === FALSE, 'show has no raw html');
test_assert(__LINE__, strpos($html, '備考') !== FALSE, 'show has empty field row');
$kona3conf['page'] = 'mtgrp/none';
test_eq(__LINE__, kona3plugins_meta_table_show_execute([]), '', 'show empty');

// #meta_table_list (非公開の除外)
$dir = KONA3_DIR_DATA . '/mtgrp';
@mkdir($dir, 0777, TRUE);
file_put_contents("$dir/A.txt", 'a');
file_put_contents("$dir/B.txt", 'b');
file_put_contents("$dir/C.txt", 'c'); // 値なし
kona3plugins_meta_table_saveValues('mtgrp/B', ['価格' => '2000']);
kona3db_setPagePrivate('mtgrp/B', TRUE);
test_eq(__LINE__, array_keys(kona3plugins_meta_table_collect('mtgrp', FALSE)), ['mtgrp/A'], 'collect hides private');
test_eq(__LINE__, array_keys(kona3plugins_meta_table_collect('mtgrp', TRUE)), ['mtgrp/A', 'mtgrp/B'], 'collect logged in');
test_eq(__LINE__, kona3plugins_meta_table_filterPrivate(['mtgrp/A', 'mtgrp/B'], FALSE), ['mtgrp/A'], 'filterPrivate');
test_eq(__LINE__, kona3plugins_meta_table_groupPages('../x'), [], 'groupPages rejects ..');
unset($_SESSION[KONA3_SESSKEY_LOGIN]);
$html = kona3plugins_meta_table_list_execute(['mtgrp']);
test_assert(__LINE__, strpos($html, '>A</a>') !== FALSE, 'list has link label');
test_assert(__LINE__, strpos($html, '&lt;b&gt;1000') !== FALSE, 'list escapes value');
test_eq(__LINE__, kona3plugins_meta_table_list_execute(['nogroup']), '', 'list empty');

// 物件ごとのブロック形式 (見出しリンク + 縦型テーブル)
test_assert(__LINE__, strpos($html, "<div class='meta_table_list'>") === 0, 'list wrapper');
test_assert(__LINE__, strpos($html, "<div class='meta_table_list_item'>") !== FALSE, 'list item block');
test_assert(__LINE__, preg_match("#<div class='meta_table_list_title'><a href='[^']*'>A</a></div>#", $html) === 1, 'list title link');
test_assert(__LINE__, strpos($html, "<table class='meta_table_list'>") === FALSE, 'list is not horizontal table');
$kona3conf['page'] = 'mtgrp/A';
$show_table = kona3plugins_meta_table_show_execute([]);
test_eq(__LINE__, kona3plugins_meta_table_renderValues('mtgrp/A', kona3plugins_meta_table_loadValues('mtgrp/A')), $show_table, 'renderValues equals show');
test_assert(__LINE__, strpos($html, $show_table) !== FALSE, 'list contains same vertical table as show');
// 未ログイン時はバッジなし・非公開は除外
test_assert(__LINE__, strpos($html, 'meta_table_badge') === FALSE, 'no badge when logged out');
test_assert(__LINE__, strpos($html, '2000') === FALSE, 'private hidden when logged out');

// ログイン中は公開/非公開のバッジが付き、非公開も含まれる
kona3login('tester', 'tester@example.com', 'admin', 1);
$html = kona3plugins_meta_table_list_execute(['mtgrp']);
test_assert(__LINE__, strpos($html, "<span class='meta_table_badge meta_table_badge_public'>公開</span>") !== FALSE, 'public badge');
test_assert(__LINE__, strpos($html, "<span class='meta_table_badge meta_table_badge_private'>🔒 非公開</span>") !== FALSE, 'private badge');
test_assert(__LINE__, strpos($html, '>B</a>') !== FALSE, 'private included when logged in');
test_assert(__LINE__, strpos($html, '2000') !== FALSE, 'private value shown when logged in');
// バッジが正しい物件に付いていること (ブロック単位で確認)
$blocks = explode("<div class='meta_table_list_item'>", $html);
test_assert(__LINE__, strpos($blocks[1], '>A</a>') !== FALSE && strpos($blocks[1], 'meta_table_badge_public') !== FALSE && strpos($blocks[1], 'meta_table_badge_private') === FALSE, 'public badge on public page block');
test_assert(__LINE__, strpos($blocks[2], '>B</a>') !== FALSE && strpos($blocks[2], 'meta_table_badge_private') !== FALSE, 'private badge on private page block');

// 並び順: 公開を先、同じ公開状態では新しい (ページIDが大きい) ものを先、非公開は後ろ
kona3db_getPageId('mtgrp/A', TRUE);
kona3db_getPageId('mtgrp/B', TRUE);
file_put_contents("$dir/D.txt", 'd');
file_put_contents("$dir/E.txt", 'e');
kona3db_getPageId('mtgrp/D', TRUE); // A より後に登録 (公開)
kona3db_getPageId('mtgrp/E', TRUE); // 最後に登録 (非公開)
kona3db_setPagePrivate('mtgrp/E', TRUE);
test_eq(__LINE__, kona3plugins_meta_table_orderPages(['mtgrp/A', 'mtgrp/D']), ['mtgrp/D', 'mtgrp/A'], 'orderPages newer public first');
test_eq(__LINE__, kona3plugins_meta_table_orderPages(['mtgrp/D', 'mtgrp/A']), ['mtgrp/D', 'mtgrp/A'], 'orderPages is independent of input order');
test_eq(__LINE__, kona3plugins_meta_table_orderPages(['mtgrp/E', 'mtgrp/A']), ['mtgrp/A', 'mtgrp/E'], 'orderPages private after public even if newer');
test_eq(__LINE__, kona3plugins_meta_table_orderPages(['mtgrp/E', 'mtgrp/B', 'mtgrp/D', 'mtgrp/A']), ['mtgrp/D', 'mtgrp/A', 'mtgrp/E', 'mtgrp/B'], 'orderPages public (newer first) then private (newer first)');
// 未登録ページ (ページID 0) 同士はページ名の昇順で決定的に並ぶ
test_eq(__LINE__, kona3plugins_meta_table_orderPages(['mtgrpX/B', 'mtgrpX/A']), ['mtgrpX/A', 'mtgrpX/B'], 'orderPages unregistered pages by name');
kona3plugins_meta_table_saveValues('mtgrp/D', ['価格' => '3000']);
$html = kona3plugins_meta_table_list_execute(['mtgrp']);
$pos_d = strpos($html, '>D</a>');
$pos_a = strpos($html, '>A</a>');
$pos_b = strpos($html, '>B</a>');
test_assert(__LINE__, $pos_d !== FALSE && $pos_a !== FALSE && $pos_b !== FALSE, 'list has D, A, B');
test_assert(__LINE__, $pos_d < $pos_a && $pos_a < $pos_b, 'list order: newer public, older public, then private');
unset($_SESSION[KONA3_SESSKEY_LOGIN]);

// 定義のパース
$p = kona3plugins_meta_table_parseDef(['{"name":"物件","fields":["a","b"],"select":{"a":["x","y"],"zz":["q"]}}']);
test_eq(__LINE__, $p['def'], ['fields' => ['a', 'b'], 'select' => ['a' => ['x', 'y']]], 'parseDef');
test_assert(__LINE__, is_string(kona3plugins_meta_table_parseDef(['{"fields":["a"]}'])), 'parseDef no name');
test_assert(__LINE__, is_string(kona3plugins_meta_table_parseDef(['{"name":"g"}'])), 'parseDef no fields');
test_assert(__LINE__, is_string(kona3plugins_meta_table_parseDef(['not json'])), 'parseDef bad json');
test_assert(__LINE__, is_string(kona3plugins_meta_table_parseDef(['{"name":"a/b","fields":["a"]}'])), 'parseDef bad name');
test_assert(__LINE__, strpos(kona3plugins_meta_table_pageBody(), '#meta_table_show') !== FALSE, 'pageBody');

// 移行スクリプトの writeMeta
$tmp = sys_get_temp_dir() . '/kona3_mt_mig_' . getmypid();
@mkdir("$tmp/.meta", 0777, TRUE);
file_put_contents("$tmp/.meta/P1.json", json_encode(['tags' => ['t'], 'page_id' => 7]));
test_eq(__LINE__, kona2to3_meta_table_writeMeta($tmp, 'P1', 1, '{"価格":"100"}'), TRUE, 'writeMeta merge');
$m = json_decode(file_get_contents("$tmp/.meta/P1.json"), TRUE);
test_eq(__LINE__, $m['meta_table'], ['価格' => '100'], 'writeMeta values');
test_eq(__LINE__, $m['tags'], ['t'], 'writeMeta keeps tags');
test_eq(__LINE__, $m['page_id'], 7, 'writeMeta keeps page_id');
test_eq(__LINE__, kona2to3_meta_table_writeMeta($tmp, 'dir/P2', 2, '{"a":"b"}'), TRUE, 'writeMeta new');
test_assert(__LINE__, is_file("$tmp/.meta/dir/P2.json"), 'writeMeta creates file');
file_put_contents("$tmp/.meta/Bad.json", '{broken');
test_assert(__LINE__, kona2to3_meta_table_writeMeta($tmp, 'Bad', 3, '{"a":"b"}') !== TRUE, 'writeMeta skips broken meta');
test_eq(__LINE__, file_get_contents("$tmp/.meta/Bad.json"), '{broken', 'broken meta untouched');
test_assert(__LINE__, kona2to3_meta_table_writeMeta($tmp, 'P3', 4, 'not json') !== TRUE, 'writeMeta skips invalid body');
// 移行先ページの存在確認と page_id の優先順位
@mkdir("$tmp/dir", 0777, TRUE);
file_put_contents("$tmp/Has.txt", 'a');
file_put_contents("$tmp/dir/HasMd.md", 'b');
test_eq(__LINE__, kona2to3_meta_table_pageExists($tmp, 'Has'), TRUE, 'pageExists txt');
test_eq(__LINE__, kona2to3_meta_table_pageExists($tmp, 'dir/HasMd'), TRUE, 'pageExists md');
test_eq(__LINE__, kona2to3_meta_table_pageExists($tmp, 'NoPage'), FALSE, 'pageExists none');
test_eq(__LINE__, kona2to3_meta_table_pageId(['Has' => 42], 'Has', 5), 42, 'pageId prefers K3');
test_eq(__LINE__, kona2to3_meta_table_pageId([], 'Has', 5), 5, 'pageId falls back to K2');
// info.sqlite からの page_id 読み込み
$infoOk = "$tmp/info_ok.sqlite";
$pdo = new PDO('sqlite:' . $infoOk);
$pdo->exec('CREATE TABLE pages (page_id INTEGER PRIMARY KEY, name TEXT, ctime INTEGER, mtime INTEGER)');
$pdo->exec("INSERT INTO pages (page_id, name) VALUES (7, 'Has'), (9, 'dir/X')");
$pdo = null;
test_eq(__LINE__, kona2to3_meta_table_loadK3Ids($infoOk), ['Has' => 7, 'dir/X' => 9], 'loadK3Ids reads pages');
file_put_contents("$tmp/info_bad.sqlite", 'this is not a sqlite database, just garbage text........');
test_eq(__LINE__, kona2to3_meta_table_loadK3Ids("$tmp/info_bad.sqlite"), FALSE, 'loadK3Ids broken file');
test_eq(__LINE__, kona2to3_meta_table_loadK3Ids("$tmp/info_none.sqlite"), [], 'loadK3Ids missing file');
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $f) {
    $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
}
@rmdir($tmp);

// kona3db_updatePageMeta (ロック付き read-modify-write)
$up = 'mtupd/P' . getmypid();
test_eq(__LINE__, kona3db_updatePageMeta($up, function ($m) {
    $m['private'] = TRUE;
    return $m;
}), TRUE, 'updatePageMeta 1st');
test_eq(__LINE__, kona3db_updatePageMeta($up, function ($m) {
    $m['tags'] = ['t'];
    return $m;
}), TRUE, 'updatePageMeta 2nd');
$m = kona3db_loadPageMeta($up);
test_eq(__LINE__, $m['private'], TRUE, 'updatePageMeta keeps first key');
test_eq(__LINE__, $m['tags'], ['t'], 'updatePageMeta keeps second key');
$before = file_get_contents(kona3db_getPageMetaFile($up));
test_eq(__LINE__, kona3db_updatePageMeta($up, function ($m) {
    return FALSE;
}), FALSE, 'updatePageMeta abort');
test_eq(__LINE__, file_get_contents(kona3db_getPageMetaFile($up)), $before, 'updatePageMeta abort keeps meta');
$upb = 'mtupd/Broken' . getmypid();
kona3db_getPageId($upb, TRUE);
$upbFile = kona3db_getPageMetaFile($upb);
@mkdir(dirname($upbFile), 0777, TRUE);
file_put_contents($upbFile, '{ broken json');
test_eq(__LINE__, kona3db_updatePageMeta($upb, function ($m) {
    $m['x'] = 1;
    return $m;
}), FALSE, 'updatePageMeta rejects broken meta');
test_eq(__LINE__, file_get_contents($upbFile), '{ broken json', 'updatePageMeta leaves broken meta');

// kona3plugins_meta_table_saveEntry
$se = 'mtentry/New' . getmypid();
test_eq(__LINE__, kona3plugins_meta_table_saveEntry($se, ['価格' => '1']), '', 'saveEntry new page');
$seFile = kona3getWikiFile($se, TRUE, '.txt');
test_assert(__LINE__, is_file($seFile), 'saveEntry creates file');
test_eq(__LINE__, kona3plugins_meta_table_loadValues($se), ['価格' => '1'], 'saveEntry saves values');
test_assert(__LINE__, kona3db_getPageId($se, FALSE) !== 0, 'saveEntry registers page');
// 既存ページは本文を変えずに値だけ更新する
file_put_contents($seFile, 'custom body');
test_eq(__LINE__, kona3plugins_meta_table_saveEntry($se, ['価格' => '2']), '', 'saveEntry existing page');
test_eq(__LINE__, file_get_contents($seFile), 'custom body', 'saveEntry keeps body');
test_eq(__LINE__, kona3plugins_meta_table_loadValues($se), ['価格' => '2'], 'saveEntry updates values');
// 凍結ページは非管理者ではエラー (テストでは未ログイン = 非管理者)
$sf = 'mtentry/Frozen' . getmypid();
$sfFile = kona3getWikiFile($sf, TRUE, '.txt');
@mkdir(dirname($sfFile), 0777, TRUE);
file_put_contents($sfFile, "#freeze\nbody");
if (!kona3isAdmin() && kona3pageIsFrozen($sf)) {
    kona3db_savePageMeta($sf, ['meta_table' => ['価格' => 'old']]);
    test_assert(__LINE__, kona3plugins_meta_table_saveEntry($sf, ['価格' => 'new']) !== '', 'saveEntry frozen is error');
    test_eq(__LINE__, kona3plugins_meta_table_loadValues($sf), ['価格' => 'old'], 'saveEntry frozen keeps values');
}
