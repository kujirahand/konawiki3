<?php
require_once __DIR__ . '/test_common.inc.php';

// アップロード共通関数 kona3upload_* (issue #428 R2)
// edit / attach で複製されていた処理を kona3upload.inc.php に一本化した。
// 挙動は edit 側に寄せたため、attach では次の点が変わる:
// - サニタイズで ( ) , も '_' に置換される
// - 許可拡張子の判定で大文字小文字を区別しない (PNG 等が許可される)
// - 連番付けが pathinfo ベースになる (ファイル名中の拡張子文字列を壊さない)

require_once dirname(__DIR__) . '/action/edit.inc.php'; // 互換ラッパの確認用

global $kona3conf;
$orig_allow = isset($kona3conf['allow_upload_ext']) ? $kona3conf['allow_upload_ext'] : null;

// --- kona3upload_sanitize_name
test_eq(__LINE__, kona3upload_sanitize_name('../evil.png'), 'evil.png', 'upload sanitize: path traversal removed');
test_eq(__LINE__, kona3upload_sanitize_name('my pic<1>.png'), 'my_pic_1_.png', 'upload sanitize: special chars replaced');
test_eq(__LINE__, kona3upload_sanitize_name('photo(1).png'), 'photo_1_.png', 'upload sanitize: parentheses replaced (attach now matches edit)');
test_eq(__LINE__, kona3upload_sanitize_name('a,b.png'), 'a_b.png', 'upload sanitize: comma replaced (attach now matches edit)');
test_eq(__LINE__, kona3upload_sanitize_name(''), '', 'upload sanitize: empty stays empty');

// --- kona3upload_is_allowed_ext
$kona3conf['allow_upload_ext'] = 'txt;png;jpg';
test_assert(__LINE__, kona3upload_is_allowed_ext('png') === true, 'upload allowed: png');
test_assert(__LINE__, kona3upload_is_allowed_ext('PNG') === true, 'upload allowed: PNG uppercase (attach behavior change)');
test_assert(__LINE__, kona3upload_is_allowed_ext('Jpg') === true, 'upload allowed: Jpg mixed case');
test_assert(__LINE__, kona3upload_is_allowed_ext('php') === false, 'upload allowed: php rejected');
test_assert(__LINE__, kona3upload_is_allowed_ext('PHP') === false, 'upload allowed: PHP uppercase rejected');
test_assert(__LINE__, kona3upload_is_allowed_ext('') === false, 'upload allowed: empty rejected');
$kona3conf['allow_upload_ext'] = 'PNG;JPG';
test_assert(__LINE__, kona3upload_is_allowed_ext('png') === true, 'upload allowed: config uppercase also normalized');

// --- kona3upload_is_allowed_image
$kona3conf['allow_upload_ext'] = 'txt;png;jpg;pdf';
test_assert(__LINE__, kona3upload_is_allowed_image('png') === true, 'upload image: png');
test_assert(__LINE__, kona3upload_is_allowed_image('PNG') === true, 'upload image: PNG uppercase');
test_assert(__LINE__, kona3upload_is_allowed_image('pdf') === false, 'upload image: pdf is not an image');
test_assert(__LINE__, kona3upload_is_allowed_image('gif') === false, 'upload image: gif not in allow_upload_ext');

// --- kona3upload_unique_path
$tmpdir = sys_get_temp_dir() . '/kona3_upload_common_' . getmypid() . '_' . mt_rand();
mkdir($tmpdir);
file_put_contents($tmpdir . '/a.png', 'x');
file_put_contents($tmpdir . '/a_1.png', 'x');
test_eq(__LINE__, basename(kona3upload_unique_path($tmpdir, 'a.png')), 'a_2.png', 'upload unique: serial number added');
test_eq(__LINE__, basename(kona3upload_unique_path($tmpdir, 'b.png')), 'b.png', 'upload unique: new name unchanged');
// 旧 attach の str_replace 方式では 'a.png.png' が 'a_1.png' に化けたケース
file_put_contents($tmpdir . '/a.png.png', 'x');
test_eq(__LINE__, basename(kona3upload_unique_path($tmpdir, 'a.png.png')), 'a.png_1.png', 'upload unique: double extension kept (attach bug fix)');
file_put_contents($tmpdir . '/README', 'x');
test_eq(__LINE__, basename(kona3upload_unique_path($tmpdir, 'README')), 'README_1', 'upload unique: no extension');
foreach (glob($tmpdir . '/*') as $f) {
    unlink($f);
}
rmdir($tmpdir);

// --- 互換ラッパ (kona3edit_upload_*) が共通関数へ委譲すること
test_eq(__LINE__, kona3edit_upload_sanitize_name('a,b.png'), kona3upload_sanitize_name('a,b.png'), 'wrapper: sanitize delegates');
test_assert(__LINE__, kona3edit_upload_is_allowed('png') === kona3upload_is_allowed_ext('png'), 'wrapper: is_allowed delegates');
test_assert(__LINE__, kona3edit_upload_is_allowed_image('png') === kona3upload_is_allowed_image('png'), 'wrapper: is_allowed_image delegates');

// --- static checks: attach / edit が共通関数を使うこと
$engine = dirname(__DIR__);
$src_attach = file_get_contents($engine . '/action/attach.inc.php');
test_assert(__LINE__, strpos($src_attach, 'kona3upload_sanitize_name(') !== false, 'static: attach uses kona3upload_sanitize_name');
test_assert(__LINE__, strpos($src_attach, 'kona3upload_is_allowed_ext(') !== false, 'static: attach uses kona3upload_is_allowed_ext');
test_assert(__LINE__, strpos($src_attach, 'kona3upload_unique_path(') !== false, 'static: attach uses kona3upload_unique_path');
test_assert(__LINE__, strpos($src_attach, "str_replace('.'.\$ext") === false, 'static: attach old str_replace numbering removed');
$src_edit = file_get_contents($engine . '/action/edit.inc.php');
test_assert(__LINE__, strpos($src_edit, 'kona3upload_sanitize_name(') !== false, 'static: edit uses kona3upload_sanitize_name');
test_assert(__LINE__, strpos($src_edit, 'kona3upload_unique_path(') !== false, 'static: edit uses kona3upload_unique_path');

// 後片付け (設定を元に戻す)
if ($orig_allow === null) {
    unset($kona3conf['allow_upload_ext']);
} else {
    $kona3conf['allow_upload_ext'] = $orig_allow;
}
