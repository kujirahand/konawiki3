<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(dirname(__DIR__)) . '/script/kona2to3_private.php';

// 一時ページに非公開フラグを立てる
$page = 'PagePrivateTest/Sub' . getmypid();
kona3db_savePageMeta($page, ['tags' => ['a', 'b']]);

test_eq(__LINE__, kona3db_isPagePrivate($page), FALSE, "初期状態は公開");
test_eq(__LINE__, kona3db_setPagePrivate($page, TRUE), TRUE, "非公開にできる");
test_eq(__LINE__, kona3db_isPagePrivate($page), TRUE, "非公開になった");
$meta = kona3db_loadPageMeta($page);
test_eq(__LINE__, $meta['tags'], ['a', 'b'], "tags が保持される");
test_eq(__LINE__, $meta['private'], TRUE, "private が true");

// 公開に戻す
test_eq(__LINE__, kona3db_setPagePrivate($page, FALSE), TRUE, "公開に戻せる");
test_eq(__LINE__, kona3db_isPagePrivate($page), FALSE, "公開になった");
$meta = kona3db_loadPageMeta($page);
test_eq(__LINE__, array_key_exists('private', $meta), FALSE, "private キーが消える");
test_eq(__LINE__, $meta['tags'], ['a', 'b'], "公開に戻しても tags が保持される");

// メタの無いページ
test_eq(__LINE__, kona3db_isPagePrivate('NoMetaPage' . getmypid()), FALSE, "メタ無しは公開");

// メタの無いページに設定しても保存できる
$page2 = 'PagePrivateTestNew' . getmypid();
test_eq(__LINE__, kona3db_setPagePrivate($page2, TRUE), TRUE, "メタ無しのページにも設定できる");
test_eq(__LINE__, kona3db_isPagePrivate($page2), TRUE, "メタ無しのページが非公開になった");

// 移行スクリプトのメタファイルパス (kona3db_getPageMetaFile と同じ結果になること)
$data = '/tmp/data';
test_eq(__LINE__, kona2to3_private_metaFile($data, 'Top'), '/tmp/data/.meta/Top.json', "単一ページ");
test_eq(__LINE__, kona2to3_private_metaFile($data, 'dir/Page'), '/tmp/data/.meta/dir/Page.json', "階層ページ");
test_eq(__LINE__, kona2to3_private_metaFile($data, 'dir/Page.md'), '/tmp/data/.meta/dir/Page.json', ".md を除去");
test_eq(__LINE__, kona2to3_private_metaFile($data, 'x.php'), '/tmp/data/.meta/x.php.json', "他の拡張子は残す");
test_eq(__LINE__, kona2to3_private_metaFile(KONA3_DIR_DATA, $page), kona3db_getPageMetaFile($page), "エンジンのパス算出と一致");

// 危険なページ名はスキップ
test_eq(__LINE__, kona2to3_private_isSafeName('a/b'), TRUE, "通常名は可");
test_eq(__LINE__, kona2to3_private_isSafeName('../etc/passwd'), FALSE, ".. は不可");
test_eq(__LINE__, kona2to3_private_isSafeName('/etc/passwd'), FALSE, "絶対パスは不可");
test_eq(__LINE__, kona2to3_private_isSafeName(''), FALSE, "空は不可");

// 移行スクリプトの書き込み (既存メタとマージ)
$page3 = 'PagePrivateMig' . getmypid();
kona3db_getPageId($page3, TRUE);
file_put_contents(
    kona3db_getPageMetaFile($page3),
    json_encode(['tags' => ['t']])
);
test_eq(__LINE__, kona2to3_private_writeMeta(KONA3_DIR_DATA, $page3, 77), TRUE, "移行の書き込み");
test_eq(__LINE__, kona3db_isPagePrivate($page3), TRUE, "移行後は非公開");
$meta = kona3db_loadPageMeta($page3);
test_eq(__LINE__, $meta['tags'], ['t'], "移行でも tags が保持される");
test_eq(__LINE__, $meta['page_id'], 77, "page_id が入る");
test_eq(__LINE__, $meta['page'], $page3, "page が入る");

// 壊れたメタファイルは fail-closed (非公開扱い)
$page4 = 'PagePrivateBroken' . getmypid();
kona3db_savePageMeta($page4, ['tags' => ['x']]);
$broken_file = kona3db_getPageMetaFile($page4);
file_put_contents($broken_file, '{ broken json');
test_eq(__LINE__, kona3db_isPagePrivate($page4), TRUE, "壊れたメタは非公開扱い");

// 移行スクリプト: 壊れた既存メタはスキップし、上書きしない
$res = kona2to3_private_writeMeta(KONA3_DIR_DATA, $page4, 88);
test_eq(__LINE__, $res === TRUE, FALSE, "壊れたメタのページはスキップされる");
test_eq(__LINE__, file_get_contents($broken_file), '{ broken json', "壊れたメタは書き換わらない");
@unlink($broken_file);

// 移行スクリプト: 既存の page_id / page は保持される
// (kona3db_savePageMeta は page_id/page を実値で上書きするため、メタファイルへ直接書く)
$page5 = 'PagePrivateKeepId' . getmypid();
kona3db_getPageId($page5, TRUE);
file_put_contents(
    kona3db_getPageMetaFile($page5),
    json_encode(['page_id' => 5, 'page' => 'OrigName'])
);
test_eq(__LINE__, kona2to3_private_writeMeta(KONA3_DIR_DATA, $page5, 99), TRUE, "既存メタに移行できる");
$meta = kona3db_loadPageMeta($page5);
test_eq(__LINE__, $meta['page_id'], 5, "既存の page_id が保持される");
test_eq(__LINE__, $meta['page'], 'OrigName', "既存の page が保持される");
test_eq(__LINE__, $meta['private'], TRUE, "private が付く");
@unlink(kona3db_getPageMetaFile($page5));

// 壊れたメタがあるページは setPagePrivate でも上書きしない
$page6 = 'PagePrivateBrokenSet' . getmypid();
kona3db_getPageId($page6, TRUE);
$broken6 = kona3db_getPageMetaFile($page6);
file_put_contents($broken6, '{ broken json');
test_eq(__LINE__, kona3db_setPagePrivate($page6, FALSE), FALSE, "壊れたメタは setPagePrivate が拒否する");
test_eq(__LINE__, file_get_contents($broken6), '{ broken json', "壊れたメタは setPagePrivate で書き換わらない");
@unlink($broken6);

// 静的出力の収集から非公開ページとその添付が除外される
require_once __DIR__ . '/../kona3static_build.inc.php';
global $kona3conf;
$old_ext = $kona3conf['allow_upload_ext'] ?? null;
$kona3conf['allow_upload_ext'] = 'jpg';
$spage = 'PagePrivateStatic' . getmypid();
$spub = 'PagePublicStatic' . getmypid();
file_put_contents(KONA3_DIR_DATA . "/$spage.txt", "secret\n");
file_put_contents(KONA3_DIR_DATA . "/$spub.txt", "public\n");
kona3db_setPagePrivate($spage, TRUE);
@mkdir(KONA3_DIR_DATA . "/$spage", 0777, true);
@mkdir(KONA3_DIR_DATA . "/$spub", 0777, true);
file_put_contents(KONA3_DIR_DATA . "/$spage/a.jpg", 'x');
file_put_contents(KONA3_DIR_DATA . "/$spub/a.jpg", 'x');
$scan = kona3static_scanData();
test_eq(__LINE__, isset($scan['pages'][$spage]), FALSE, "静的収集: 非公開ページが除外される");
test_eq(__LINE__, isset($scan['pages'][$spub]), TRUE, "静的収集: 公開ページが含まれる");
test_eq(__LINE__, isset($scan['files']["$spage/a.jpg"]), FALSE, "静的収集: 非公開ページの添付が除外される");
test_eq(__LINE__, isset($scan['files']["$spub/a.jpg"]), TRUE, "静的収集: 公開ページの添付が含まれる");
$kona3conf['allow_upload_ext'] = $old_ext;
@unlink(KONA3_DIR_DATA . "/$spage.txt");
@unlink(KONA3_DIR_DATA . "/$spub.txt");
@unlink(KONA3_DIR_DATA . "/$spage/a.jpg");
@unlink(KONA3_DIR_DATA . "/$spub/a.jpg");
@rmdir(KONA3_DIR_DATA . "/$spage");
@rmdir(KONA3_DIR_DATA . "/$spub");
@unlink(kona3db_getPageMetaFile($spage));
