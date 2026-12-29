<?php
// 非公開ページの内容が、別の経路から未ログインのユーザーに漏れないこと (#449)
require_once __DIR__ . '/test_common.inc.php';
$engine = dirname(__DIR__);
require_once $engine . '/action/show.inc.php';
foreach (['include', 'file', 'filecode', 'filelist', 'mermaidfile', 'nako3', 'mailqform', 'ls',
    'recent', 'recent_meta', 'popular', 'tags', 'taglist', 'meta_table'] as $n) {
    require_once $engine . "/plugins/$n.inc.php";
}
require_once $engine . '/plugins/nako3/index.inc.php';

global $kona3conf;
$leak_saved_conf = $kona3conf;
$leak_saved_login = $_SESSION[KONA3_SESSKEY_LOGIN] ?? null;
$pid = getmypid();
$sec = "LeakSec$pid";
$pub = "LeakPub$pid";
$body = "BODY-MARK-$pid";
$tag = "leaktag$pid";
$tag_only = "leakonly$pid";
$data = KONA3_DIR_DATA;

file_put_contents("$data/$sec.txt", "TITLE-$body\n$body\n");
file_put_contents("$data/$pub.txt", "PUBLIC-$pid\n");
@mkdir("$data/$sec", 0777, true);
@mkdir("$data/$pub", 0777, true);
file_put_contents("$data/$sec/a.csv", $body);
file_put_contents("$data/$pub/a.csv", 'x');
foreach ([$sec => [$tag, $tag_only], $pub => [$tag]] as $p => $tags) {
    kona3db_savePageMeta($p, ['tags' => $tags, 'meta_table' => ['k' => $body]]);
    kona3tags_updatePageTags($p, $tags);
}
kona3db_setPagePrivate($sec, TRUE);
$sec_id = kona3db_getPageId($sec, TRUE);
$pub_id = kona3db_getPageId($pub, TRUE);
subdb_exec("INSERT OR REPLACE INTO counter (page_id, value, mtime) VALUES (?, ?, ?)", [$sec_id, 2000000002, time()]);
subdb_exec("INSERT OR REPLACE INTO counter (page_id, value, mtime) VALUES (?, ?, ?)", [$pub_id, 2000000001, time()]);
$kona3conf['page'] = "LeakHere$pid"; // 添付フォルダの無いページから見る

$login = function ($on) {
    if ($on) {
        kona3login('leaktest', '', 'normal', 1);
    } else {
        unset($_SESSION[KONA3_SESSKEY_LOGIN]);
    }
};
$nako = function () use ($sec) {
    global $nako3;
    nako3_parse_params($nako3, ["nakofile=$sec.txt"]);
    return $nako3['code'];
};
$fresh = function () {
    @unlink(KONA3_DIR_CACHE . '/recent_meta_index.json');
};
// [名前, 実行, 漏れてはいけない文字列]
$cases = [
    ['include', function () use ($sec) { return kona3plugins_include_execute([$sec]); }, $body],
    ['include(拡張子付き)', function () use ($sec) { return kona3plugins_include_execute(["$sec.txt"]); }, $body],
    ['file', function () use ($sec) { return kona3plugins_file_execute(["$sec.txt"]); }, $body],
    ['filecode', function () use ($sec) { return kona3plugins_filecode_execute(["$sec.txt"]); }, $body],
    ['filecode(添付)', function () use ($sec) { return kona3plugins_filecode_execute(["$sec/a.csv"]); }, $body],
    ['mermaidfile', function () use ($sec) { return kona3plugins_mermaidfile_execute(["$sec.txt"]); }, $body],
    ['nako3 nakofile', $nako, $body],
    ['recent_meta title', function () use ($fresh) { $fresh(); return kona3plugins_recent_meta_execute(['1000', 'title']); }, $body],
    ['recent_meta', function () use ($fresh) { $fresh(); return kona3plugins_recent_meta_execute(['1000']); }, $sec],
    ['popular', function () { return kona3plugins_popular_execute(['2']); }, $sec],
    ['tags', function () use ($tag) { return kona3plugins_tags_execute([$tag]); }, $sec],
    ['taglist', function () { return kona3plugins_taglist_execute([]); }, $tag_only],
    ['ls', function () { return kona3plugins_ls_execute([]); }, "$sec"],
];
foreach ($cases as list($name, $fn, $mark)) {
    $login(FALSE);
    $kona3conf['static_mode'] = FALSE;
    // ls は添付フォルダ (ページではない) も拾うため、ページへのリンクだけを見る
    $has = function ($html) use ($name, $mark) {
        return strpos($html, $name === 'ls' ? ">$mark</a>" : $mark) !== FALSE;
    };
    test_eq(__LINE__, $has($fn()), FALSE, "$name: 未ログインには漏れない");
    $login(TRUE);
    test_eq(__LINE__, $has($fn()), TRUE, "$name: ログイン中は従来どおり見える");
    if ($name !== 'taglist' && $name !== 'nako3 nakofile') {
        $kona3conf['static_mode'] = TRUE;
        test_eq(__LINE__, $has($fn()), FALSE, "$name: ログイン中でも静的出力には漏れない");
        $kona3conf['static_mode'] = FALSE;
    }
}

// 公開ページは未ログインでも見えるまま。件数は非公開ページを除いて数える
$login(FALSE);
test_assert(__LINE__, strpos(kona3plugins_include_execute([$pub]), "PUBLIC-$pid") !== FALSE, 'include: 公開ページは取り込める');
test_assert(__LINE__, strpos(kona3plugins_popular_execute(['1']), $pub) !== FALSE, 'popular: 非公開ページは件数を消費しない');
test_assert(__LINE__, strpos(kona3plugins_tags_execute([$tag, 'sort=page', 'limit=1']), $pub) !== FALSE, 'tags: 公開ページが表示される');
test_assert(__LINE__, preg_match("/$tag <span class=\"tag-count\">\\(1\\)/", kona3plugins_taglist_execute([])) === 1, 'taglist: 件数に非公開ページを含めない');
test_eq(__LINE__, kona3plugins_mailqform_loadTokens($sec), null, 'mailqform: 非公開ページの定義は使えない');

// ファイル単位の判定
test_eq(__LINE__, kona3db_isFileHidden("$data/$sec/a.csv"), TRUE, '非公開ページの添付は隠す');
test_eq(__LINE__, kona3db_isFileHidden("$data/$pub/a.csv"), FALSE, '公開ページの添付は隠さない');
test_eq(__LINE__, kona3db_isFileHidden("$data/$sec.TXT"), TRUE, '拡張子の大文字小文字を区別しない');
test_eq(__LINE__, kona3db_isFileHidden("$data/./$sec.txt"), TRUE, '"." を挟んでも隠す');
test_eq(__LINE__, kona3db_isFileHidden("$data/.meta/$pub.json"), TRUE, '.meta は隠す');
$link = "$data/leaklink$pid.txt";
if (@symlink("$data/$sec.txt", $link)) {
    test_eq(__LINE__, kona3db_isFileHidden($link), TRUE, 'シンボリックリンク経由でも隠す');
    unlink($link);
}
$login(TRUE);
test_eq(__LINE__, kona3db_isFileHidden("$data/$sec/a.csv"), FALSE, 'ログイン中は隠さない');

// アクション側が判定を呼んでいること (exit するため静的に確認する)
foreach (['text', 'show', 'pdf', 'data'] as $a) {
    test_assert(__LINE__, strpos(file_get_contents("$engine/action/$a.inc.php"), 'kona3db_isFileHidden(') !== FALSE, "$a アクションがファイル単位で判定する");
}

// 後始末
subdb_exec("DELETE FROM counter WHERE page_id IN (?, ?)", [$sec_id, $pub_id]);
foreach ([$sec, $pub] as $p) {
    kona3tags_clearPageTags($p);
    @unlink("$data/$p.txt");
    @unlink("$data/$p/a.csv");
    @rmdir("$data/$p");
    @unlink(kona3db_getPageMetaFile($p));
}
$fresh();
$login(FALSE);
if ($leak_saved_login !== null) { $_SESSION[KONA3_SESSKEY_LOGIN] = $leak_saved_login; }
$kona3conf = $leak_saved_conf;
