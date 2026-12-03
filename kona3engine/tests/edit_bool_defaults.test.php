<?php
require_once __DIR__ . '/test_common.inc.php';

// Test for issue #412: bool editor settings whose default is TRUE
// (editor_highlight_default / editor_line_number_default) could never
// be turned off, because the edit action read them with kona3getConf(),
// which treats a stored FALSE as "not set" (empty check) and returns
// the default. They must be read with isset() like editor_show_counter.

$root = dirname(__DIR__);
$edit_inc = file_get_contents($root . '/action/edit.inc.php');

foreach (['editor_highlight_default', 'editor_line_number_default', 'editor_show_counter'] as $key) {
    test_assert(__LINE__, strpos($edit_inc, "isset(\$kona3conf['{$key}'])") !== false, "bool-defaults: edit action reads {$key} with isset so FALSE is honoured (#412)");
    test_assert(__LINE__, strpos($edit_inc, "kona3getConf('{$key}', TRUE)") === false, "bool-defaults: edit action does not read {$key} via kona3getConf(..., TRUE) (#412)");
}
