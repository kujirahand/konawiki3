<?php

require_once __DIR__ . '/recent_common.inc.php';

/** 最近更新されたページを列挙する
 * - [書式] #recent(count[,title][,filter=xxx])
 * - [引数]
 * -- count ... 件数(省略すると10件)
 * -- title .... ページ名ではなくテキスト一行目を表示する(省略可)
 * -- filter ... 正規表現でフィルタする(省略可)
 * - [例]
 * -- #recent(10)
 */

function kona3plugins_recent_execute($args)
{
    // 引数解析・filter検証は共通処理 (#428 R6)
    $opt = kona3plugins_recent_parse_args($args);
    $limit = $opt['limit'];
    $title = $opt['title'];
    $head = "<h3>" . lang('Recent') . "</h3>";
    $pattern = kona3plugins_recent_filter_pattern($opt['filter']);
    if ($pattern === FALSE) {
        return $head . "<p>Invalid filter</p>";
    }
    // select - page_idをユニークにして最新のエントリを取得
    // 件数はフィルタ後に数えるため、SQLではLIMITしない (#428 R6)
    $r = db_get(
        "SELECT ph1.* FROM page_history ph1 " .
            "INNER JOIN ( " .
            "    SELECT page_id, MAX(mtime) as max_mtime " .
            "    FROM page_history " .
            "    WHERE mtime > 0 " .
            "    GROUP BY page_id " .
            "    ORDER BY max_mtime DESC " .
            ") ph2 ON ph1.page_id = ph2.page_id AND ph1.mtime = ph2.max_mtime " .
            "ORDER BY ph1.mtime DESC",
        []
    );
    if (!$r) {
        return $head . "<p>None</p>";
    }
    $list = "";
    $count = 0;
    foreach ($r as $v) {
        if ($count >= $limit) {
            break;
        }
        $page = kona3db_getPageNameById($v["page_id"]);
        if (kona3plugins_recent_is_excluded_page($page)) {
            continue;
        }
        if ($pattern !== '' && preg_match($pattern, $page) !== 1) {
            continue;
        }
        // 非公開ページは未ログインの一覧から除外する
        if (!kona3isLogin() && kona3db_isPagePrivate($page)) {
            continue;
        }
        $item = kona3plugins_recent_render_item($page, $v["mtime"], $title, FALSE);
        if ($item === NULL) {
            continue;
        }
        $list .= $item;
        $count++;
    }
    if ($list === "") {
        return $head . "<li>no recent page</li>";
    }
    return $head . "<ul class='recent'>$list</ul>";
}
