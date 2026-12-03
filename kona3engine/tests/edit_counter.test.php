<?php
require_once __DIR__ . '/test_common.inc.php';

// Test for the editor_show_counter admin setting (issue #410): the
// character counter in the editor can be hidden from the admin settings.
// Structural checks follow the editor_highlight_default pattern (#360).

$root = dirname(__DIR__);

$conf_src = file_get_contents($root . '/kona3conf.inc.php');
test_assert(__LINE__, strpos($conf_src, "'editor_show_counter' => ['label' => 'Editor Character Counter', 'default' => TRUE, 'type' => 'bool']") !== false, 'counter: editor_show_counter is defined as a bool config item (#410)');

$conf_ja_src = file_get_contents($root . '/lang/conf.ja.inc.php');
test_assert(__LINE__, strpos($conf_ja_src, "'editor_show_counter'") !== false, 'counter: ja lang has editor_show_counter (#410)');

$conf_en_src = file_get_contents($root . '/lang/conf.en.inc.php');
test_assert(__LINE__, strpos($conf_en_src, "'editor_show_counter'") !== false, 'counter: en lang has editor_show_counter (#410)');

$edit_inc = file_get_contents($root . '/action/edit.inc.php');
test_assert(__LINE__, strpos($edit_inc, '"editor_show_counter"') !== false, 'counter: edit action passes editor_show_counter to the template (#410)');
// kona3getConf() returns the default for a stored FALSE (empty check), so
// the flag must be read with isset() or the setting could never be off.
test_assert(__LINE__, strpos($edit_inc, "isset(\$kona3conf['editor_show_counter'])") !== false, 'counter: edit action reads editor_show_counter with isset so FALSE is honoured (#410)');

$edit_html = file_get_contents($root . '/template/edit.html');
test_assert(__LINE__, strpos($edit_html, 'id="editor_show_counter"') !== false, 'counter: edit.html has the editor_show_counter hidden input (#410)');
test_assert(__LINE__, strpos($edit_html, 'id="edit_counter"') !== false, 'counter: edit.html still has the edit_counter span (#410)');

$edit_js = file_get_contents($root . '/resource/edit.js');
test_assert(__LINE__, strpos($edit_js, 'editor_show_counter') !== false, 'counter: edit.js reads editor_show_counter (#410)');
test_assert(__LINE__, strpos($edit_js, 'function countText()') !== false, 'counter: countText() exists (#410)');

test_assert(__LINE__, file_exists($root . '/tests/js/edit_counter.test.js'), 'counter: JS behaviour test exists (#410)');
