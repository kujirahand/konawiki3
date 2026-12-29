<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(__DIR__) . '/action/edit.inc.php';

// computeLineDiff を DOM 非依存の edit_diff_core.js へ切り出したことのテスト (#428 R8)
//
// 共通テストベクタ:
// このベクタは tests/js/edit_diff_core.test.js と共通で、PHP/JS 両実装の仕様を一本化するためのもの (#428 R8)。
// PHP の kona3_make_diff() の出力は、same はそのまま、'<< ' が mine、'>> ' が server に対応する。
// なお巨大テキスト時のフォールバックは PHP (位置合わせ) と JS (null) で異なるため、共通ベクタには含めない。

$root = dirname(__DIR__);
$core_path = $root . '/resource/edit_diff_core.js';
$core = file_exists($core_path) ? file_get_contents($core_path) : '';
$edit_js = file_get_contents($root . '/resource/edit.js');
$conflict_js = file_get_contents($root . '/resource/edit_conflict.js');
$edit_action = file_get_contents($root . '/action/edit.inc.php');

// --- 静的チェック ---
test_assert(__LINE__, file_exists($core_path), 'diff: core file exists (#428 R8)');
test_assert(__LINE__, strpos($core, 'function computeLineDiff(') !== false, 'diff: core has computeLineDiff() (#428 R8)');
test_assert(__LINE__, strpos($core, 'document.') === false, 'diff: core does not touch the DOM (#428 R8)');
test_assert(__LINE__, strpos($core, 'module.exports') !== false, 'diff: core exports for Node tests (#428 R8)');
test_assert(__LINE__, strpos($edit_js, 'function computeLineDiff') === false, 'diff: edit.js no longer defines computeLineDiff (#428 R8)');
test_assert(__LINE__, strpos($conflict_js, 'computeLineDiff(') !== false, 'diff: edit_conflict.js calls computeLineDiff (#428 R8)');
$core_pos = strpos($edit_action, "'edit_diff_core.js'");
$conflict_pos = strpos($edit_action, "'edit_conflict.js'");
$edit_pos = strpos($edit_action, "'edit.js'");
test_assert(__LINE__, $core_pos !== false && $conflict_pos !== false && $edit_pos !== false && $core_pos < $conflict_pos && $conflict_pos < $edit_pos, 'diff: core, conflict UI and editor load in dependency order (#428 R8)');

// --- Node 振る舞いテスト ---
$node = trim((string) @shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
    $out = [];
    $code = 0;
    exec(escapeshellarg($node) . ' ' . escapeshellarg($root . '/tests/js/edit_diff_core.test.js') . ' 2>&1', $out, $code);
    test_assert(__LINE__, $code === 0, 'diff: node behaviour tests pass (#428 R8): ' . implode(' ', array_slice($out, -2)));
} else {
    echo "# diff: node not found, JS behaviour tests skipped\n";
}

// --- 共通ベクタ: [mine, server, 期待する kona3_make_diff の出力] ---
$vectors = [
    'same' => ["a\nb", "a\nb", "a\nb"],
    'replace' => ["a\nx\nc", "a\ny\nc", "a\n<< x\n>> y\nc"],
    'insert' => ["a\nc", "a\nb\nc", "a\n>> b\nc"],
    'delete' => ["a\nb\nc", "a\nc", "a\n<< b\nc"],
];
foreach ($vectors as $name => $v) {
    test_eq(__LINE__, kona3_make_diff($v[0], $v[1]), $v[2], "diff: shared vector '{$name}' (#428 R8)");
}
