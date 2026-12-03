<?php
require_once __DIR__ . '/test_common.inc.php';

// Test for the show_char_count admin setting: the character count
// ("○○字") at the top of the page view (action=show) gets its own
// setting. Until now it was gated by show_counter, which is the
// *access* counter setting, so the two could not be controlled
// separately (the condition was changed to $show_counter in 9a4344a).

$root = dirname(__DIR__);

$conf_src = file_get_contents($root . '/kona3conf.inc.php');
test_assert(__LINE__, strpos($conf_src, "'show_char_count' => ['label' => 'Show Character Count', 'default' => FALSE, 'type' => 'bool']") !== false, 'charcount: show_char_count is defined as a bool config item');
test_assert(__LINE__, strpos($conf_src, "'show_counter' => ['label' => 'Show Counter', 'default' => FALSE, 'type' => 'bool']") !== false, 'charcount: show_counter (access counter) is still defined');

$conf_ja_src = file_get_contents($root . '/lang/conf.ja.inc.php');
test_assert(__LINE__, strpos($conf_ja_src, "'show_char_count'") !== false, 'charcount: ja lang has show_char_count');

$conf_en_src = file_get_contents($root . '/lang/conf.en.inc.php');
test_assert(__LINE__, strpos($conf_en_src, "'show_char_count'") !== false, 'charcount: en lang has show_char_count');

$show_html = file_get_contents($root . '/template/show.html');
$mojisu_pos = strpos($show_html, 'mojisu');
test_assert(__LINE__, $mojisu_pos !== false, 'charcount: show.html still has the mojisu block');
$before_mojisu = substr($show_html, 0, $mojisu_pos === false ? 0 : $mojisu_pos);
test_assert(__LINE__, strpos($before_mojisu, '{{ if $show_char_count }}') !== false, 'charcount: the mojisu block is gated by $show_char_count');
test_assert(__LINE__, strpos($before_mojisu, '{{ if $show_counter }}') === false, 'charcount: the mojisu block is no longer gated by $show_counter (access counter)');
