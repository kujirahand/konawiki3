<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(__DIR__) . '/action/show.inc.php'; // kona3show_markdown_convert (.md 変換用)
require_once dirname(__DIR__) . '/plugins/center.inc.php';

global $kona3conf;
$saved_ext = isset($kona3conf['page_ext']) ? $kona3conf['page_ext'] : null;
$restore_ext = function () use ($saved_ext) {
    global $kona3conf;
    if ($saved_ext === null) {
        unset($kona3conf['page_ext']);
    } else {
        $kona3conf['page_ext'] = $saved_ext;
    }
};

// 引数が無ければ空 (形式によらない)
test_eq(__LINE__, kona3plugins_center_execute([]), '', '引数なしは空');
test_eq(__LINE__, kona3plugins_center_execute(['']), '', '空の本文は空');
test_eq(__LINE__, kona3plugins_center_execute(["  \n"]), '', '空白だけの本文は空');

// --- Konawiki 記法 (.txt) ---
$kona3conf['page_ext'] = '.txt';
// 単純な本文は HTML 全体が決まる
test_eq(__LINE__, kona3plugins_center_execute(['テスト']),
    "<div style='text-align:center'><p>テスト\n</p>\n</div>", '.txt: 全体が中央寄せdivで囲まれる');
// リンク記法が変換される
$html = kona3plugins_center_execute(['[[FrontPage]]']);
test_assert(__LINE__, strpos($html, '<a href=') !== FALSE, '.txt: リンク記法が変換される');
// 生の HTML タグはエスケープされる
$html = kona3plugins_center_execute(['<b>太字</b>']);
test_assert(__LINE__, strpos($html, '<b>太字</b>') === FALSE, '.txt: 生のHTMLタグは通らない');
test_assert(__LINE__, strpos($html, '&lt;b&gt;') !== FALSE, '.txt: 生のHTMLタグはエスケープされる');

// --- Markdown (.md) ---
$kona3conf['page_ext'] = '.md';
$html = kona3plugins_center_execute(['テスト']);
test_assert(__LINE__, strpos($html, "<div style='text-align:center'>") === 0, '.md: 中央寄せのdivで始まる');
test_assert(__LINE__, strpos($html, '<p>テスト</p>') !== FALSE, '.md: 本文がMarkdown変換される');
// 生の HTML タグはエスケープされる
$html = kona3plugins_center_execute(['<b>太字</b>']);
test_assert(__LINE__, strpos($html, '<b>太字</b>') === FALSE, '.md: 生のHTMLタグは通らない');
test_assert(__LINE__, strpos($html, '&lt;b&gt;') !== FALSE, '.md: 生のHTMLタグはエスケープされる');

$restore_ext();
