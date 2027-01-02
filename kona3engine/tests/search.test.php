<?php
require_once __DIR__ . '/test_common.inc.php';
global $kona3conf, $_search_exclude;

// 検索の除外ディレクトリ
$search_php = dirname(__DIR__) . '/action/search.inc.php';
$search_dir = KONA3_DIR_DATA . '/search_test' . getmypid();
foreach (['vendor', 'node_modules', 'sub', 'secret'] as $d) {
    mkdir("$search_dir/$d", 0777, TRUE);
    file_put_contents("$search_dir/$d/page.txt", 'SearchKeyword');
}
$search_run = function () use ($search_dir) {
    $result = [];
    kona3search('SearchKeyword', $result, $search_dir, TRUE);
    $dirs = array_map(function ($f) { return basename(dirname($f)); }, $result);
    sort($dirs);
    return $dirs;
};

// 既定の除外 (先頭の vendor も除外されること)
$saved_exclude = isset($kona3conf['search.exclude']) ? $kona3conf['search.exclude'] : NULL;
unset($kona3conf['search.exclude']);
include_once $search_php;
$saved_search_exclude = $_search_exclude;
$_search_exclude = ['vendor', 'node_modules'];
test_eq(__LINE__, $search_run(), ['secret', 'sub'], '既定で vendor と node_modules を除外する');

// 設定 search.exclude が反映されること (読み込み時に決まるため別プロセスで確認)
$code = 'require ' . var_export(__DIR__ . '/test_common.inc.php', TRUE) . ';'
    . '$kona3conf["search.exclude"] = ["secret"];'
    . 'include ' . var_export($search_php, TRUE) . ';'
    . 'echo "EXCLUDE=" . json_encode($_search_exclude);';
$out = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');
test_assert(__LINE__, strpos($out, 'EXCLUDE=["secret"]') !== FALSE, "search.exclude の設定が反映される: $out");
$_search_exclude = ['secret'];
test_eq(__LINE__, $search_run(), ['node_modules', 'sub', 'vendor'], '指定したディレクトリを除外する');

// 後始末
$_search_exclude = $saved_search_exclude;
if ($saved_exclude !== NULL) {
    $kona3conf['search.exclude'] = $saved_exclude;
}
foreach (['vendor', 'node_modules', 'sub', 'secret'] as $d) {
    unlink("$search_dir/$d/page.txt");
    rmdir("$search_dir/$d");
}
rmdir($search_dir);
