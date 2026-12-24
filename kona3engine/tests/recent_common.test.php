<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(__DIR__) . '/plugins/recent_common.inc.php';
if (!function_exists('kona3show_detect_file')) {
    require_once dirname(__DIR__) . '/action/show.inc.php';
}

// --- kona3plugins_recent_parse_args (#428 R6)
$a = kona3plugins_recent_parse_args([]);
test_eq(__LINE__, $a, ['limit' => 10, 'title' => FALSE, 'filter' => ''], "引数なしは既定値");
$a = kona3plugins_recent_parse_args(['5']);
test_eq(__LINE__, $a['limit'], 5, "数値はlimit");
$a = kona3plugins_recent_parse_args([' 7 ']);
test_eq(__LINE__, $a['limit'], 7, "前後の空白は無視");
$a = kona3plugins_recent_parse_args(['count=20']);
test_eq(__LINE__, $a['limit'], 20, "count=N はlimit");
$a = kona3plugins_recent_parse_args(['title']);
test_eq(__LINE__, $a['title'], TRUE, "titleフラグ");
test_eq(__LINE__, $a['limit'], 10, "titleのみならlimitは既定値");
$a = kona3plugins_recent_parse_args(['filter=^Blog/']);
test_eq(__LINE__, $a['filter'], '^Blog/', "filter=正規表現");
$a = kona3plugins_recent_parse_args(['3', 'title', 'filter=abc']);
test_eq(__LINE__, $a, ['limit' => 3, 'title' => TRUE, 'filter' => 'abc'], "複合指定");

// --- kona3plugins_recent_filter_pattern
test_eq(__LINE__, kona3plugins_recent_filter_pattern(''), '', "空のfilterは空文字");
$p = kona3plugins_recent_filter_pattern('^Blog/');
test_assert(__LINE__, $p !== FALSE && $p !== '', "通常の正規表現はパターンになる");
test_eq(__LINE__, preg_match($p, 'Blog/2026'), 1, "パターンがマッチする");
test_eq(__LINE__, preg_match($p, 'Other/Blog'), 0, "パターンがマッチしない");
$p = kona3plugins_recent_filter_pattern('a#b');
test_assert(__LINE__, $p !== FALSE, "#を含むfilterもパターンになる");
test_eq(__LINE__, preg_match($p, 'xa#by'), 1, "#がエスケープされてマッチする");
test_eq(__LINE__, preg_match($p, 'xaby'), 0, "#は文字として扱われる");
test_eq(__LINE__, kona3plugins_recent_filter_pattern('['), FALSE, "不正な正規表現はFALSE");

// --- kona3plugins_recent_is_excluded_page
foreach (['FrontPage', 'MenuBar', 'GlobalBar', ''] as $name) {
    test_eq(__LINE__, kona3plugins_recent_is_excluded_page($name), TRUE, "除外ページ: `$name`");
}
test_eq(__LINE__, kona3plugins_recent_is_excluded_page('NormalPage'), FALSE, "通常ページは除外しない");

// --- kona3plugins_recent_render_item
$page_a = "TestRecentCommon_" . getmypid();
$file_a = kona3getWikiFile($page_a);
kona3lock_save($file_a, "<b>Title</b> & line\nsecond line");
$mtime = time();

$li = kona3plugins_recent_render_item($page_a, $mtime, FALSE, TRUE);
test_assert(__LINE__, $li !== NULL, "実在ページは表示される");
$url_h = htmlspecialchars(kona3getPageURL($page_a), ENT_QUOTES);
test_assert(__LINE__, strpos($li, "<a href='$url_h'>") !== FALSE, "URLがエスケープされている");
test_assert(__LINE__, strpos($li, $page_a) !== FALSE, "通常表示はページ名");
test_assert(__LINE__, strpos($li, 'second line') === FALSE, "通常表示では本文を出さない");
test_assert(__LINE__, strpos($li, '<li>') === 0 && substr($li, -5) === '</li>', "li要素で囲まれる");

// $require_live=FALSE ならファイルがなくても表示される
$li = kona3plugins_recent_render_item("NoSuchPage_" . getmypid(), $mtime, FALSE, FALSE);
test_assert(__LINE__, $li !== NULL, "require_live=FALSEなら実在確認しない");

// title モード: 先頭行のみ・エスケープ済み
$li = kona3plugins_recent_render_item($page_a, $mtime, TRUE, FALSE);
test_assert(__LINE__, $li !== NULL, "titleモードで表示される");
test_assert(__LINE__, strpos($li, '&lt;b&gt;Title&lt;/b&gt; &amp; line') !== FALSE, "先頭行がエスケープされて表示される");
test_assert(__LINE__, strpos($li, 'second line') === FALSE, "2行目は表示されない");

// title モード: 70字で切り詰め、切り詰めの後にエスケープ (タグ/実体参照が壊れない)
$page_b = "TestRecentCommonLong_" . getmypid();
$file_b = kona3getWikiFile($page_b);
kona3lock_save($file_b, str_repeat('<', 100) . "\nbody");
$li = kona3plugins_recent_render_item($page_b, $mtime, TRUE, FALSE);
test_assert(__LINE__, $li !== NULL, "長い先頭行も表示される");
// 70字 = 67字 + "..."
test_assert(__LINE__, strpos($li, str_repeat('&lt;', 67) . '...') !== FALSE, "70字に切り詰められる");
test_assert(__LINE__, strpos($li, str_repeat('&lt;', 68)) === FALSE, "切り詰め位置が正しい");
test_assert(__LINE__, strpos($li, '&lt...') === FALSE && strpos($li, '&l...') === FALSE, "実体参照が途中で切れない");

// 存在しないページ
$none = "NoSuchPage_" . getmypid();
test_eq(__LINE__, kona3plugins_recent_render_item($none, $mtime, FALSE, TRUE), NULL, "require_live=TRUEで不在ならNULL");
test_eq(__LINE__, kona3plugins_recent_render_item($none, $mtime, TRUE, FALSE), NULL, "titleモードで不在ならNULL");

// クリーンアップ
foreach ([$file_a, $file_b] as $f) {
    if (file_exists($f)) {
        unlink($f);
    }
}
