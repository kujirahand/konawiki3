<?php

/** 現在のページの添付ファイル一覧を表示する
 * - [書式] #attachfiles
 * - [引数] なし
 * - 添付フォルダ (data/<ページ名>/) 内のファイルをファイル名順に列挙する
 * - 画像はサムネイル、それ以外はファイル名のリンクで表示する
 */

function kona3plugins_attachfiles_execute($args)
{
    global $kona3conf;
    $page = $kona3conf['page'];
    $dir = kona3getWikiFile($page, FALSE);
    if (!is_dir($dir)) {
        return '';
    }
    $names = [];
    foreach (scandir($dir) as $name) {
        // ドットファイルと '..' を含む名前は表示しない
        if ($name === '' || $name[0] === '.' || strpos($name, '..') !== FALSE) {
            continue;
        }
        // シンボリックリンクは (data の外を指す恐れがあるため) 表示しない
        if (is_link($dir . '/' . $name) || !is_file($dir . '/' . $name)) {
            continue;
        }
        $names[] = $name;
    }
    if (count($names) == 0) {
        return '';
    }
    sort($names, SORT_STRING);

    $html = "<ul class='attachfiles'>\n";
    $count = 0;
    foreach ($names as $name) {
        $url = kona3plugins_attachfiles_url($page, $name);
        if ($url === '') {
            continue;
        }
        $url = kona3htmlspecialchars($url);
        $label = kona3htmlspecialchars($name);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'], TRUE)) {
            $html .= "<li><a href='{$url}'><img src='{$url}' alt='{$label}' style='max-width:200px;'></a>" .
                "<br><a href='{$url}'>{$label}</a></li>\n";
        } else {
            $html .= "<li><a href='{$url}'>{$label}</a></li>\n";
        }
        $count++;
    }
    $html .= "</ul>\n";
    return ($count > 0) ? $html : '';
}

// 添付ファイルのURLを返す (ref プラグインと同じ形式)
function kona3plugins_attachfiles_url($page, $name)
{
    $rel = str_replace('\\', '/', $page) . '/' . $name;
    if (kona3static_isStaticMode()) {
        if (kona3static_isCopyable($rel)) {
            return kona3static_attachUrl($rel);
        }
        return '';
    }
    $segs = [];
    foreach (explode('/', $rel) as $seg) {
        $segs[] = urlencode($seg);
    }
    global $kona3conf;
    $script = !empty($kona3conf['scriptname']) ? $kona3conf['scriptname'] : 'index.php';
    return $script . "?" . implode('/', $segs) . "&data";
}
