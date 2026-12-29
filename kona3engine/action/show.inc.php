<?php

/** KonaWiki3 show */

require_once __DIR__ . '/go.inc.php';

/** alias-show.json file name (relative to KONA3_DIR_DATA) */
if (!defined('KONA3_ALIAS_SHOW_JSON_NAME')) {
    define('KONA3_ALIAS_SHOW_JSON_NAME', 'alias-show.json');
}

function kona3_action_show($actionMode = "")
{
    global $kona3conf;
    $page = $kona3conf["page"];
    $file_exists = FALSE;

    // check login
    kona3show_check_private($page);
    kona3show_check_page_private($page);

    // data/alias-show.json による常時エイリアス変換
    kona3show_redirect_alias_json($page);

    // detect file type
    $ext = '';
    $fname = '';
    $wiki_live = kona3show_detect_file($page, $fname, $ext);
    if ($wiki_live && $ext !== '__dir__' && kona3db_isFileHidden($fname)) {
        $wiki_live = FALSE;
        $ext = '.txt'; // 「ページが無い」表示にする (ファイルの種類も漏らさない)
    }

    // body
    if ($wiki_live) {
        // load file
        $txt = kona3lock_load($fname);
        if ($txt === FALSE) {
            $txt = kona3show_file_not_found($page, $ext);
        } else {
            $kona3conf['data_filename'] = $fname;
            $file_exists = TRUE;
            kona3show_redirect_alias($txt);
        }
    } else {
        $txt = kona3show_file_not_found($page, $ext);
    }

    // convert
    $ext = strtolower($ext);

    // メタデータからmodeを取得
    $meta = kona3db_loadPageMeta($page);
    $mode = (is_array($meta) && isset($meta['mode'])) ? $meta['mode'] : '';

    if ($ext == '.txt' || $ext == '.md') {
        if ($mode === 'Markdown') {
            $ext = '.md';
        } else if ($mode === 'KonaNotation') {
            $ext = '.txt';
        }
    }
    kona3setConf('page_ext', $ext);

    if ($ext == ".txt") {
        $page_body = konawiki_parser_convert($txt);
    } else if ($ext == ".md") {
        $page_body = kona3show_markdown_convert($txt);
    } else if ($ext == "__dir__") {
        $txt = "* {$page}\n\n#ls"; // ls
        $page_body = konawiki_parser_convert($txt);
    } else if ($ext == '.png' || $ext == '.gif' || $ext == '.jpg' || $ext == '.jpeg') {
        $txt = "#ref({$page})"; // images
        $page_body = konawiki_parser_convert($txt);
    } else if ($ext == '.pdf' || $ext == '.xlsx' || $ext == '.docx' || $ext == '.xls' || $ext == '.doc') {
        $txt = "{{{#ref\n{$page}\n}}}\n"; // pdf
        $page_body = konawiki_parser_convert($txt);
    } else {
        kona3error($page, "Sorry, System Error.");
        exit;
    }
    // counter
    $txt = str_replace("\r\n", "\n", $txt); // CRLF to LF
    $cnt_txt = mb_strlen($txt);
    if (kona3isLogin()) {
        $cnt_code = 0;
        include_once dirname(__DIR__) . '/plugins/countpages.inc.php';
        kona3countpages_extractFileCode($txt, $cnt_txt, $cnt_code);
    }

    // header and footer
    $allpage_header = '';
    $allpage_footer = '';
    if (!empty($kona3conf['allpage_header'])) {
        $allpage_header =
            "<div class='allpage_header'>" .
            konawiki_parser_convert(
                $kona3conf['allpage_header']
            ) .
            "</div><!-- end of .allpage_hader -->\n";
    }
    if (!empty($kona3conf['allpage_footer'])) {
        $allpage_footer =
            "<div class='allpage_footer'>" .
            konawiki_parser_convert(
                $kona3conf['allpage_footer']
            ) .
            "</div><!-- end of .allpage_footer -->\n";
    }
    // tags
    $tags = '';
    if ($file_exists) {
        $page_id = kona3db_getPageId($page, TRUE); // exists page
        
        // メタ情報ファイルからタグを読み込む
        $meta = kona3db_loadPageMeta($page);
        $tags_array = [];
        
        if ($meta !== null && isset($meta['tags']) && is_array($meta['tags'])) {
            $tags_array = $meta['tags'];
        } else {
            // フォールバック: データベースからタグを読み込む
            $tags_a = db_get('SELECT * FROM tags WHERE page_id=?', [$page_id]);
            if ($tags_a) {
                foreach ($tags_a as $t) {
                    $tags_array[] = $t['tag'];
                }
            }
        }
        
        // タグをHTMLに変換
        if (!empty($tags_array)) {
            $a = [];
            foreach ($tags_array as $tag) {
                $tag_h = kona3htmlspecialchars($tag);
                $tag_u = urlencode($tag);
                if (kona3static_isStaticMode()) {
                    // 静的版ではタグ一覧(plugin)の代わりに、生成済みのタグページへリンクする (docs/static_wiki.md 20章)
                    $a[] = "<a href='" . kona3htmlspecialchars(kona3static_tagUrl($tag)) . "'>$tag_h</a>";
                    continue;
                }
                $url = kona3getPageURL($page, 'plugin', '', "name=tags&tag=$tag_u");
                $a[] = "<a href='$url'>$tag_h</a>";
            }
            if (kona3static_isStaticMode()) {
                $taglist_url = kona3htmlspecialchars(kona3static_tagUrl());
                $tags = '<div class="desc" style="text-align:right;font-size:0.8em;color:gray;"><a href="' . $taglist_url . '">Tags</a>: ' .
                    implode('/', $a) . '</div>';
            } else {
                $taglist_url = kona3getPageURL($page, 'plugin', '', 'name=taglist');
                $tags = '<div class="desc" style="text-align:right;font-size:0.8em;color:gray;"><a href="' . $taglist_url . '">Tags</a>: ' .
                    implode('/', $a) . '</div>';
            }
        }
    }
    //
    $page_body =
        $allpage_header .
        $page_body .
        $allpage_footer .
        $tags;
    $is_login = kona3isLogin();
    $edit_button_html = $is_login ? kona3_getEditTokenForm(
        $page,
        'edit',
        lang('Edit'),
        'font-size: 0.8em; background-color: white; color: blue; padding: 0.4em;'
    ) : '';

    // section edit (issue #239)
    $section_edit = FALSE;
    if ($is_login && $file_exists && $actionMode != 'print' && !kona3static_isStaticMode() &&
        ($ext == '.txt' || $ext == '.md') &&
        (isset($kona3conf['editor_section_edit']) ? $kona3conf['editor_section_edit'] : TRUE)) {
        $section_edit = TRUE;
        $kona3conf['js'][] = kona3getResourceURL('edit_linenum.js', TRUE);
        $kona3conf['js'][] = kona3getResourceURL('edit_search_core.js', TRUE);
        $kona3conf['js'][] = kona3getResourceURL('show_section.js', TRUE);
    }

    // show
    $templateFile = 'show.html';
    if ($actionMode == 'print') {
        $templateFile = 'print.html';
    }

    kona3template($templateFile, [
        "page_title" => $page,
        "page_body"  => $page_body,
        "cnt_txt"    => $cnt_txt,
        "page_file"  => $fname,
        // for edit
        "is_login" => $is_login,
        "edit_button_html" => $edit_button_html,
        "section_edit" => $section_edit,
        "section_show_counter" => ($kona3conf['editor_show_counter'] ?? TRUE) ? '1' : '0',
    ]);
}

/**
 * alias-show.json でページ名を変換した場合のリダイレクト先URLを返す(変換しない場合は FALSE)
 * 変換が終端に到達しない場合(循環・段数超過)は、リダイレクトの無限ループを避けるため FALSE を返す。
 *
 * @param string $page
 * @param array|NULL $aliases 省略時は data/alias-show.json を読み込む
 * @return string|FALSE
 */
function kona3show_get_alias_json_url($page, $aliases = NULL)
{
    if ($aliases === NULL) {
        $aliases = kona3go_loadAliasList(KONA3_DIR_DATA . '/' . KONA3_ALIAS_SHOW_JSON_NAME);
    }
    if (empty($aliases)) {
        return FALSE;
    }
    list($target, $terminated) = kona3go_resolveAliasEx($page, $aliases);
    // 循環・段数超過の場合はリダイレクトしない
    if (!$terminated || $target === '' || $target === $page) {
        return FALSE;
    }
    return kona3getPageURL($target, 'show');
}

function kona3show_redirect_alias_json($page)
{
    $url = kona3show_get_alias_json_url($page);
    if ($url === FALSE) {
        return;
    }
    if (kona3static_isStaticMode()) {
        throw new Kona3StaticRedirectException($url);
    }
    header("location: $url");
    echo "<a href='$url'>JUMP</a>";
    exit;
}

function kona3show_redirect_alias($txt)
{
    $target = kona3show_find_alias_target($txt);
    if ($target === FALSE) {
        return;
    }
    $url = kona3getPageURL($target, 'show');
    if (kona3static_isStaticMode()) {
        throw new Kona3StaticRedirectException($url);
    }
    header("location: $url");
    echo "<a href='$url'>JUMP</a>";
    exit;
}

function kona3show_find_alias_target($txt)
{
    if (!preg_match('/^\s*!!alias\s*\(\s*([^)]+?)\s*\)\s*$/m', $txt, $m)) {
        return FALSE;
    }
    $target = trim($m[1]);
    if ($target === '') {
        return FALSE;
    }
    return $target;
}

function kona3show_check_private($page, $showLoginLink = TRUE)
{
    if (kona3static_isStaticMode() && kona3getConf('wiki_private')) {
        throw new Kona3StaticException('Private wiki cannot be exported as static files.');
    }
    if (kona3getConf('wiki_private')) {
        if (!kona3isLogin()) {
            header('HTTP/1.0 403 Forbidden');
            if (!$showLoginLink) { // for FILE
                echo "Forbidden";
                exit;
            }
            // show login page
            $url = kona3getPageURL($page, "login");
            $msg_private = lang('Private Mode');
            $msg_please_login = lang('Please login.');
            kona3error(
                $page,
                "<div>$msg_private</div><div>&nbsp;</div>" .
                    "<div><a href='$url'>$msg_please_login</a></div>"
            );
            exit;
        }
    }
}

/**
 * ページ単位の非公開 (メタの private フラグ) のチェック
 * 非公開ページを未ログインで開くと、wiki_private と同じ 403 を返す。
 */
function kona3show_check_page_private($page, $showLoginLink = TRUE)
{
    if (kona3static_isStaticMode()) {
        return;
    }
    if (kona3db_isPagePrivate($page) && !kona3isLogin()) {
        header('HTTP/1.0 403 Forbidden');
        if (!$showLoginLink) { // for FILE
            echo "Forbidden";
            exit;
        }
        // show login page
        $url = kona3getPageURL($page, "login");
        $msg_private = lang('Private Mode');
        $msg_please_login = lang('Please login.');
        kona3error(
            $page,
            "<div>$msg_private</div><div>&nbsp;</div>" .
                "<div><a href='$url'>$msg_please_login</a></div>"
        );
        exit;
    }
}

function kona3show_file_not_found($page, &$ext)
{
    global $kona3conf;
    $kona3conf["page_not_found"] = TRUE;
    // show page not found
    $PageNotFound = lang('Page Not Found.');
    $txt = "* {$page}\n{$PageNotFound}\n";
    return $txt;
}

function kona3show_detect_file($page, &$fname, &$ext)
{
    // is text file?
    $ext = '.' . kona3getConf('def_text_ext', 'md');
    $fname = koan3getWikiFileText($page);
    if (file_exists($fname)) {
        $ext = "." . kona3getFileExt($fname);
        return TRUE;
    }
    // dir?
    $fname = kona3getWikiFile($page, FALSE);
    if (is_dir($fname)) {
        $ext = '__dir__';
        return TRUE;
    }
    // direct
    $fname = kona3getWikiFile($page, FALSE, '', FALSE);
    if (file_exists($fname)) {
        $ext = '';
        if (preg_match('#(\.[a-zA-Z0-9_]+)$#', $fname, $m)) {
            $ext = $m[1];
        }
        return TRUE;
    }
    return FALSE;
}

function kona3show_markdown_convert($txt)
{
    require_once dirname(__DIR__) . '/kona3parser_md.inc.php';
    return kona3markdown_parser_convert($txt);
}
