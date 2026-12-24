<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(__DIR__) . '/action/edit.inc.php';

// kona3edit_writePageFile() の競合分岐の単体テスト (#428 R1 第2段階)
// 成功パスは kona3db_writePage() を呼ぶため、ここでは競合パスだけを対象にする
$data = KONA3_DIR_DATA;
$fname = "$data/WritePageFileTest.md";

$cleanup = function () use ($fname) {
    @unlink($fname);
};
$cleanup();

// 既存ファイル (サーバー側の本文)
file_put_contents($fname, 'server text');

// 現行ハッシュと異なる a_hash で書き込む → 競合
$result = NULL;
$ret = kona3edit_writePageFile(
    'WritePageFileTest',
    $fname,
    '',
    'my edit',
    kona3getPageHash('stale'),
    'original',
    'form',
    0,
    0,
    '',
    $result
);

test_assert(__LINE__, $ret !== null, '競合時は null ではなくメッセージを返す');
// 言語設定に依存しないよう、form 形式の競合表示 (error div で包まれる) で判定する
test_assert(__LINE__, is_string($ret) && strpos($ret, "class='error'") !== false, '競合メッセージが error div で返る');
test_eq(__LINE__, file_get_contents($fname), 'server text', '競合時はファイルを上書きしない');
test_assert(__LINE__, $result !== TRUE, '競合時は result が TRUE にならない');

$cleanup();
echo "=== Write Page File Conflict (#428 R1) Test Completed ===\n";
