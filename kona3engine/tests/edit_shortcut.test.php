<?php
require_once __DIR__ . '/test_common.inc.php';

// matchesShortcut / normalizeShortcutKey を DOM 非依存の edit_shortcut_core.js へ切り出したことのテスト (#428 R8)

$root = dirname(__DIR__);
$core_path = $root . '/resource/edit_shortcut_core.js';
$core = file_exists($core_path) ? file_get_contents($core_path) : '';
$edit_js = file_get_contents($root . '/resource/edit.js');
$edit_action = file_get_contents($root . '/action/edit.inc.php');

// --- 静的チェック ---
test_assert(__LINE__, file_exists($core_path), 'shortcut: core file exists (#428 R8)');
test_assert(__LINE__, strpos($core, 'function matchesShortcut(') !== false, 'shortcut: core has matchesShortcut() (#428 R8)');
test_assert(__LINE__, strpos($core, 'function normalizeShortcutKey(') !== false, 'shortcut: core has normalizeShortcutKey() (#428 R8)');
test_assert(__LINE__, strpos($core, 'document.') === false, 'shortcut: core does not touch the DOM (#428 R8)');
test_assert(__LINE__, strpos($core, 'module.exports') !== false, 'shortcut: core exports for Node tests (#428 R8)');
test_assert(__LINE__, strpos($edit_js, 'function matchesShortcut') === false, 'shortcut: edit.js no longer defines matchesShortcut (#428 R8)');
test_assert(__LINE__, strpos($edit_js, 'function normalizeShortcutKey') === false, 'shortcut: edit.js no longer defines normalizeShortcutKey (#428 R8)');
test_assert(__LINE__, strpos($edit_js, 'matchesShortcut(') !== false, 'shortcut: edit.js calls matchesShortcut (#428 R8)');
$core_pos = strpos($edit_action, "'edit_shortcut_core.js'");
$edit_pos = strpos($edit_action, "'edit.js'");
test_assert(__LINE__, $core_pos !== false && $edit_pos !== false && $core_pos < $edit_pos, 'shortcut: core loads before edit.js (#428 R8)');

// --- Node 振る舞いテスト ---
$node = trim((string) @shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
    $out = [];
    $code = 0;
    exec(escapeshellarg($node) . ' ' . escapeshellarg($root . '/tests/js/edit_shortcut_core.test.js') . ' 2>&1', $out, $code);
    test_assert(__LINE__, $code === 0, 'shortcut: node behaviour tests pass (#428 R8): ' . implode(' ', array_slice($out, -2)));
} else {
    echo "# shortcut: node not found, JS behaviour tests skipped\n";
}
