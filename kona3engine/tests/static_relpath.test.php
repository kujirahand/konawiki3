<?php
require_once __DIR__ . '/test_common.inc.php';

// 相対パス検証と動的リンク検査の一本化のテスト (#428 R3)
global $kona3conf;

function relpath_test_catch($fn)
{
    try {
        $fn();
    } catch (Kona3StaticException $e) {
        return $e;
    }
    return NULL;
}

// kona3static_isSafeRelPath
test_eq(__LINE__, kona3static_isSafeRelPath('a/b/index.html'), TRUE, 'isSafeRelPath: normal');
test_eq(__LINE__, kona3static_isSafeRelPath('日本語/ページ.html'), TRUE, 'isSafeRelPath: japanese');
test_eq(__LINE__, kona3static_isSafeRelPath(''), FALSE, 'isSafeRelPath: empty');
test_eq(__LINE__, kona3static_isSafeRelPath('/abs'), FALSE, 'isSafeRelPath: absolute');
test_eq(__LINE__, kona3static_isSafeRelPath('a/../b'), FALSE, 'isSafeRelPath: dotdot');
test_eq(__LINE__, kona3static_isSafeRelPath('a//b'), FALSE, 'isSafeRelPath: empty segment');
test_eq(__LINE__, kona3static_isSafeRelPath('a/./b'), FALSE, 'isSafeRelPath: dot segment');
test_eq(__LINE__, kona3static_isSafeRelPath('a\\b'), FALSE, 'isSafeRelPath: backslash');
test_eq(__LINE__, kona3static_isSafeRelPath("a\0b"), FALSE, 'isSafeRelPath: NUL');

// kona3static_writeFile
// macOS では /var がシンボリックリンクで、出力先として拒否されるため実パスにする
$tmp = realpath(sys_get_temp_dir()) . '/kona3_relpath_' . bin2hex(random_bytes(4));
mkdir($tmp, 0777, true);
$path = kona3static_writeFile($tmp, 'a/b/index.html', 'hello');
test_eq(__LINE__, file_get_contents($path), 'hello', 'writeFile: normal write');
$e = relpath_test_catch(function () use ($tmp) {
    kona3static_writeFile($tmp, 'a\\b.html', 'x');
});
test_assert(__LINE__, $e !== NULL, 'writeFile: backslash rejected (#428 R3)');
test_assert(__LINE__, $e !== NULL && strpos($e->getMessage(), 'Invalid output path') === 0, 'writeFile: backslash message');
$e = relpath_test_catch(function () use ($tmp) {
    kona3static_writeFile($tmp, 'a/../b.html', 'x');
});
test_assert(__LINE__, $e !== NULL, 'writeFile: dotdot rejected');
// 後始末
@unlink($tmp . '/a/b/index.html');
@rmdir($tmp . '/a/b');
@rmdir($tmp . '/a');
@rmdir($tmp);

// kona3static_checkNoDynamicLinks
$e = relpath_test_catch(function () {
    kona3static_checkNoDynamicLinks('<p>static only</p>', 'PageA');
});
test_assert(__LINE__, $e === NULL, 'checkNoDynamicLinks: no dynamic links');
$e = relpath_test_catch(function () {
    kona3static_checkNoDynamicLinks('<a href="index.php?Foo&edit">e</a>', 'PageA');
});
test_assert(__LINE__, $e !== NULL, 'checkNoDynamicLinks: dynamic link throws');
test_assert(__LINE__, $e !== NULL && strpos($e->getMessage(), '`PageA`') !== FALSE, 'checkNoDynamicLinks: message has page name');
