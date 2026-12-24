<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(__DIR__) . '/action/edit.inc.php';

// kona3edit_resolveTargetFile() の単体テスト (#428 R1)
$data = KONA3_DIR_DATA;
kona3setConf('def_text_ext', 'md');

$cleanup = function ($names) use ($data) {
    foreach ($names as $n) {
        @unlink("$data/$n");
    }
};
$cleanup(['ResolveMemo.txt', 'ResolveExist.txt', 'ResolveNew.txt', 'ResolveNew.md']);

// 明示拡張子ページ (ファイル実在): 拡張子は txt のまま、fname はそのファイル
file_put_contents("$data/ResolveMemo.txt", 'memo');
list($p, $ext, $fname, $old) = kona3edit_resolveTargetFile('ResolveMemo.txt', 'txt', 'Markdown');
test_eq(__LINE__, $ext, 'txt', '明示拡張子は page_mode で変わらない');
test_eq(__LINE__, $p, 'ResolveMemo', '末尾の拡張子が除去される');
test_eq(__LINE__, $fname, "$data/ResolveMemo.txt", 'fname は実在するファイル');
test_eq(__LINE__, $old, '', '拡張子が変わらないので old_fname は空');

// 明示拡張子ページ (ファイル未作成) でも page_mode で変わらない
list($p, $ext, $fname, $old) = kona3edit_resolveTargetFile('ResolveNew.md', 'md', 'KonaNotation');
test_eq(__LINE__, $ext, 'md', '未作成の明示拡張子ページも拡張子は固定');
test_eq(__LINE__, $fname, "$data/ResolveNew.md", '未作成でも明示された名前の fname');

// 既存ファイルがある通常ページ: page_mode が違っても拡張子は変わらない
file_put_contents("$data/ResolveExist.txt", 'exist');
list($p, $ext, $fname, $old) = kona3edit_resolveTargetFile('ResolveExist', 'txt', 'Markdown');
test_eq(__LINE__, $ext, 'txt', '既存ファイルがあれば page_mode が Markdown でも txt のまま');
test_eq(__LINE__, $fname, "$data/ResolveExist.txt", '既存ファイルのパス');
test_eq(__LINE__, $old, '', '拡張子が変わらないので old_fname は空');
test_eq(__LINE__, $p, 'ResolveExist', 'ページ名は変わらない');

// 新規ページ + page_mode
list($p, $ext, $fname, $old) = kona3edit_resolveTargetFile('ResolveNew', 'txt', 'Markdown');
test_eq(__LINE__, $ext, 'md', '新規 + Markdown → md');
test_eq(__LINE__, $fname, "$data/ResolveNew.md", '新規 Markdown の fname は .md');
test_eq(__LINE__, $old, "$data/ResolveNew.txt", '拡張子が変わる場合 old_fname は旧拡張子のパス');

list($p, $ext, $fname, $old) = kona3edit_resolveTargetFile('ResolveNew', 'md', 'KonaNotation');
test_eq(__LINE__, $ext, 'txt', '新規 + KonaNotation → txt');
test_eq(__LINE__, $fname, "$data/ResolveNew.txt", '新規 KonaNotation の fname は .txt');
test_eq(__LINE__, $old, "$data/ResolveNew.md", '旧 md のパスが old_fname');

// 新規ページで拡張子が変わらないケース
list($p, $ext, $fname, $old) = kona3edit_resolveTargetFile('ResolveNew', 'md', 'Markdown');
test_eq(__LINE__, $ext, 'md', '新規 + 同じ拡張子');
test_eq(__LINE__, $old, '', '変わらなければ old_fname は空');

// page_mode が空なら edit_ext のまま
list($p, $ext, $fname, $old) = kona3edit_resolveTargetFile('ResolveNew', 'txt', '');
test_eq(__LINE__, $ext, 'txt', 'page_mode 未指定なら edit_ext のまま');

$cleanup(['ResolveMemo.txt', 'ResolveExist.txt', 'ResolveNew.txt', 'ResolveNew.md']);
echo "=== Resolve Target File (#428 R1) Test Completed ===\n";
