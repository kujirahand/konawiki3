<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(__DIR__) . '/plugins/attachfiles.inc.php';

global $kona3conf;
$original_page = isset($kona3conf['page']) ? $kona3conf['page'] : 'FrontPage';

$test_page = "TestAttachfilesPage_" . time();
$kona3conf['page'] = $test_page;

// 添付フォルダとダミーファイルを作成
$dir = kona3getWikiFile($test_page, FALSE);
@mkdir($dir, 0777, true);
file_put_contents($dir . '/photo.jpg', 'dummy-jpg');
file_put_contents($dir . '/doc.pdf', 'dummy-pdf');
file_put_contents($dir . '/.htaccess', 'deny from all');

$html = kona3plugins_attachfiles_execute([]);
test_assert(__LINE__, strpos($html, 'photo.jpg') !== FALSE, "画像ファイル名が含まれる");
test_assert(__LINE__, strpos($html, 'doc.pdf') !== FALSE, "PDFファイル名が含まれる");
test_assert(__LINE__, strpos($html, '<img') !== FALSE, "画像は<img>で表示される");
test_assert(__LINE__, preg_match("#<img src='[^']*photo\\.jpg[^']*'#", $html) === 1, "<img>が画像を指す");
test_assert(__LINE__, strpos($html, 'max-width:200px') !== FALSE, "サムネイルの幅が指定される");
test_assert(__LINE__, substr_count($html, '<img') === 1, "PDFは<img>にならない");
test_assert(__LINE__, strpos($html, "&amp;data") !== FALSE, "dataアクション形式のURLになる");
test_assert(__LINE__, strpos($html, 'htaccess') === FALSE, "ドットファイルは表示されない");
test_assert(__LINE__, strpos($html, 'doc.pdf') < strpos($html, 'photo.jpg'), "ファイル名順に並ぶ");

// HTML特殊文字を含むファイル名はエスケープされる
file_put_contents($dir . '/a&b.txt', 'amp');
$html = kona3plugins_attachfiles_execute([]);
test_assert(__LINE__, strpos($html, 'a&amp;b.txt') !== FALSE, "ファイル名の & が &amp; にエスケープされる");
test_assert(__LINE__, strpos($html, 'a&b.txt') === FALSE, "生の & を含むファイル名は出力されない");

// シンボリックリンクは一覧に含まれない
$link_path = $dir . '/linked.txt';
$outside = $dir . '/../attachfiles_outside_' . time() . '.txt';
file_put_contents($outside, 'outside');
if (@symlink($outside, $link_path)) {
    $html = kona3plugins_attachfiles_execute([]);
    test_assert(__LINE__, strpos($html, 'linked.txt') === FALSE, "シンボリックリンクは表示されない");
    test_assert(__LINE__, strpos($html, 'photo.jpg') !== FALSE, "リンク以外の通常ファイルは表示される");
} else {
    echo "SKIP: symlink() を作成できないため、シンボリックリンクのテストを省略\n";
}

// 添付が無いページは空文字列
$kona3conf['page'] = "TestAttachfilesNone_" . time();
test_eq(__LINE__, kona3plugins_attachfiles_execute([]), '', "添付フォルダが無ければ空文字列");

// フォルダはあるがファイルが無い (ドットファイルのみ) 場合も空文字列
$empty_page = "TestAttachfilesEmpty_" . time();
$kona3conf['page'] = $empty_page;
$empty_dir = kona3getWikiFile($empty_page, FALSE);
@mkdir($empty_dir, 0777, true);
file_put_contents($empty_dir . '/.hidden', 'x');
test_eq(__LINE__, kona3plugins_attachfiles_execute([]), '', "ドットファイルのみなら空文字列");

// スクリプト名 (index.php 以外で設置した場合) がURLに反映される
$has_scriptname = array_key_exists('scriptname', $kona3conf);
$original_scriptname = $has_scriptname ? $kona3conf['scriptname'] : null;
$kona3conf['scriptname'] = 'index2.php';
$url = kona3plugins_attachfiles_url($test_page, 'photo.jpg');
test_assert(__LINE__, strpos($url, 'index2.php?') === 0, "scriptname が index2.php ならURLが index2.php? で始まる");
unset($kona3conf['scriptname']);
$url = kona3plugins_attachfiles_url($test_page, 'photo.jpg');
test_assert(__LINE__, strpos($url, 'index.php?') === 0, "scriptname 未設定ならURLは index.php? で始まる");
$kona3conf['scriptname'] = '';
$url = kona3plugins_attachfiles_url($test_page, 'photo.jpg');
test_assert(__LINE__, strpos($url, 'index.php?') === 0, "scriptname が空ならURLは index.php? で始まる");
if ($has_scriptname) {
    $kona3conf['scriptname'] = $original_scriptname;
} else {
    unset($kona3conf['scriptname']);
}

// 後片付け
foreach ([$dir, $empty_dir] as $d) {
    foreach (scandir($d) as $f) {
        if ($f === '.' || $f === '..') {
            continue;
        }
        // リンクは is_file が偽でも (リンク切れ) 消せるように is_link も見る
        if (is_file($d . '/' . $f) || is_link($d . '/' . $f)) {
            unlink($d . '/' . $f);
        }
    }
    @rmdir($d);
}
@unlink($outside);
$kona3conf['page'] = $original_page;
