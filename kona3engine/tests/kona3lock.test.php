<?php
require_once __DIR__ . '/test_common.inc.php';

$lock_file = KONA3_DIR_DATA . '/kona3lock_test' . getmypid() . '.txt';

// 書き換え直後に、古いファイルサイズで途中までしか読まない不具合の再発防止
kona3lock_save($lock_file, 'short');
filesize($lock_file); // サイズをキャッシュさせる
$long = str_repeat('長い内容', 5000);
kona3lock_save($lock_file, $long);
test_assert(__LINE__, kona3lock_load($lock_file) === $long, 'lock: 長い内容に書き換えた直後も全文を読める');

filesize($lock_file);
kona3lock_save($lock_file, 'short');
test_eq(__LINE__, kona3lock_load($lock_file), 'short', 'lock: 短い内容に書き換えた直後も読める');

kona3lock_save($lock_file, '');
test_eq(__LINE__, kona3lock_load($lock_file), '', 'lock: 空ファイルは空文字列');

unlink($lock_file);
test_eq(__LINE__, kona3lock_load($lock_file), FALSE, 'lock: ファイルが無ければFALSE');
