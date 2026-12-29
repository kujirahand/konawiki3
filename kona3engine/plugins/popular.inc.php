<?php

/** 人気のあるページを列挙する
 * - [書式] #popular(count)
 * - [引数]
 * -- count ... 件数(省略可)
 */

function kona3plugins_popular_execute($args)
{
    global $kona3conf;

    $page = $kona3conf['page'];
    $limit = array_shift($args);
    $limit = intval($limit);
    if ($limit <= 0) {
        $limit = 10;
    }

    // can i use popular?
    if (!db_table_exists("counter", "subdb")) {
        return "<h3>" . lang('Popular') . "</h3><p>---</p>";
    }

    $head = "<h3>" . lang('Popular') . "</h3>";
    $r = subdb_get(
        "SELECT * FROM counter " .
            "WHERE mtime > 0 " .
            "ORDER BY value DESC",
        []
    );
    if (!$r) {
        return $head . "<p>None</p>";
    }
    $list = "";
    $count = 0; // 件数は除外後に数える
    foreach ($r as $v) {
        if ($count >= $limit) {
            break;
        }
        $page_id = $v['page_id'];
        $page = kona3db_getPageNameById($page_id);
        // FrontPage/MenuBar を除外
        if (
            $page == $kona3conf['FrontPage'] || $page == "MenuBar" ||
            $page == "GlobalBar" || $page == "SideBar" || $page == ''
        ) {
            continue;
        }
        // 非公開ページは未ログインの一覧から除外する
        if (kona3db_isPageHidden($page)) {
            continue;
        }
        $count++;
        $mtime = $v["mtime"];
        $url = kona3getPageURL($page);
        $page_h = kona3text2html($page);
        $value = $v["value"];
        $list .=
            "<li>" .
            "<a href='$url'>$page_h " .
            "<span class='popular_info'>($value)</span></a>" .
            "</li>";
    }
    $list = "<ul class='recent'>$list</ul>";
    return $head . $list;
}
