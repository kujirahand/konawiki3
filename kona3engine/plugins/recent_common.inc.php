<?php

/** recent / recent_meta プラグインの共通処理 (issue #428 R6) */

/** 引数を解析する
 * @return array ['limit'=>int, 'title'=>bool, 'filter'=>string]
 */
function kona3plugins_recent_parse_args($args)
{
    $limit = 10;
    $title = FALSE;
    $filter = '';
    foreach ($args as $arg) {
        $arg = trim($arg);
        if (preg_match('#^\d+$#', $arg)) {
            $limit = intval($arg);
        } else if (preg_match('#count=(\d+)$#', $arg, $m)) {
            $limit = intval($m[1]);
        } else if ($arg == 'title') {
            $title = TRUE;
        } else if (preg_match('#^filter=([^\,\)]+)#', $arg, $m)) {
            $filter = $m[1];
        }
    }
    return ['limit' => $limit, 'title' => $title, 'filter' => $filter];
}

/** filter(正規表現)から検証済みパターンを返す
 * - デリミタ(#)をエスケープする
 * - 空なら '' 、不正な正規表現なら FALSE を返す
 */
function kona3plugins_recent_filter_pattern($filter)
{
    if ($filter === '') {
        return '';
    }
    $pattern = '#' . str_replace('#', '\\#', $filter) . '#';
    if (@preg_match($pattern, '') === FALSE) {
        return FALSE;
    }
    return $pattern;
}

/** 一覧から除外するページか */
function kona3plugins_recent_is_excluded_page($page)
{
    return $page == "FrontPage" || $page == "MenuBar" || $page == "GlobalBar" || $page == "";
}

/** 1件分の <li> を返す。表示できないときは NULL
 * - $require_live が TRUE か $title が TRUE のとき、ページの実在を確認する
 */
function kona3plugins_recent_render_item($page, $mtime, $title, $require_live)
{
    $fname = '';
    $ext = '';
    if ($require_live || $title) {
        if (!kona3show_detect_file($page, $fname, $ext)) {
            return NULL;
        }
    }
    $url = htmlspecialchars(kona3getPageURL($page), ENT_QUOTES);
    $page_h = kona3text2html($page);
    $mtime_h = kona3date($mtime);
    if ($title) {
        // 先頭行だけ読み、エスケープの前に切り詰める
        $fp = @fopen($fname, 'r');
        $line = $fp ? trim((string)fgets($fp)) : '';
        if ($fp) {
            fclose($fp);
        }
        if (mb_strlen($line) > 70) {
            $line = mb_strimwidth($line, 0, 70, "...");
        }
        $page_h = htmlspecialchars($line, ENT_QUOTES);
    }
    return "<li><a href='$url'>$page_h $mtime_h</a></li>";
}
