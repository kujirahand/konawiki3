<?php

/**
 * konawiki3 main library
 */
// --------------------------------------------------------------
require_once __DIR__ . '/konawiki_version.inc.php';
global $kona3conf;
$kona3conf['KONAWIKI_VERSION'] = KONAWIKI_VERSION;
// --------------------------------------------------------------
// Page name limits (issue #133)
// ページ名はそのまま data/ 以下のファイル名になるため、次の2つを上限とする。
// - ページ名全体の文字数 (設定 page_name_max_length で変更可能、0で無制限)
// - 1階層分 (「/」で区切った各部分) のファイル名としてのバイト数。
//   多くのファイルシステムでファイル名は255バイトが上限のため、
//   拡張子 (.txt/.md/.json/.html など) の分を差し引いて245バイトとする。
if (!defined('KONA3_PAGE_NAME_MAX_LENGTH')) {
    define('KONA3_PAGE_NAME_MAX_LENGTH', 200);
}
if (!defined('KONA3_PAGE_NAME_MAX_SEGMENT_BYTES')) {
    define('KONA3_PAGE_NAME_MAX_SEGMENT_BYTES', 245);
}
// --------------------------------------------------------------
require_once __DIR__ . '/kona3login.inc.php';
require_once __DIR__ . '/kona3upload.inc.php';
// --------------------------------------------------------------
// param
function kona3param($key, $def = NULL)
{
    if (isset($_REQUEST[$key])) {
        return $_REQUEST[$key];
    } else {
        return $def;
    }
}

/** get $_POST[$key] with default value */
function kona3post($key, $def = NULL)
{
    if (isset($_POST[$key])) {
        return $_POST[$key];
    } else {
        return $def;
    }
}

function kona3parseURI($uri)
{
    // (ex) /path/index.php?PageName&Action&Status&p1=***&p2=***
    // (ex) /path/index.php?page=PageName&action=Action&status=Status
    global $kona3conf;
    $preAction = empty($_GET['action']) ? FALSE : $_GET['action'];
    $path_args = array();
    list($script_path, $paramStr) = explode('?', $uri . '?');
    $a = explode('&', $paramStr);
    foreach ($a as $p) {
        if (strpos($p, '=') !== false) {
            list($key, $val) = explode('=', $p, 2);
        } else {
            $key = $p;
            $val = "";
        }
        $key = urldecode($key);
        $val = urldecode($val);
        if ($val == "") {
            $path_args[] = $key;
        }
    }
    // check PageName & Action
    array_push($path_args, NULL, NULL, NULL);
    // page
    $page = array_shift($path_args);
    if (isset($path_args['page'])) $page = $path_args['page'];
    if ($page == "") $page = $kona3conf["FrontPage"];
    $action = array_shift($path_args);
    if (isset($path_args['action'])) $action = $path_args['action'];
    if ($action == "") $action = "show";
    $status = array_shift($path_args);
    if (isset($path_args['status'])) $action = $path_args['status'];

    // Check invalid page name like /../../..
    $page = str_replace('..', '', $page);
    $page = str_replace('//', '', $page);
    $page = preg_replace('#^/#', '', $page);
    // Check invalid action
    if (!preg_match('#^[a-zA-Z0-9_]+$#', $action)) {
        $action = '__INVALID__';
    }
    // Check invalid status
    if ($status != '') {
        if (!preg_match('#^[a-zA-Z0-9_]*$#', $status)) {
            $status = '__INVALID__';
        }
    }
    // set action go
    if ($preAction) {
        $action = $preAction;
    }
    return [$page, $action, $status, $path_args, $script_path];
}

function kona3lib_parseURI()
{
    global $kona3conf;
    $uri = isset($_SERVER["REQUEST_URI"]) ? $_SERVER["REQUEST_URI"] : "";
    $script_name = isset($_SERVER["SCRIPT_NAME"]) ? $_SERVER["SCRIPT_NAME"] : "";
    $host = isset($_SERVER["HTTP_HOST"]) ? $_SERVER["HTTP_HOST"] : "localhost";
    list($page, $action, $status, $_path_args, $script_path) = kona3parseURI($uri);
    // set to conf
    $kona3conf['page']   = $_GET['page']   = $page;
    $kona3conf['action'] = $_GET['action'] = $action;
    $kona3conf['status'] = $_GET['status'] = $status;
    //
    $script = $kona3conf['scriptname'] = basename($script_name);
    $script_dir = preg_replace("#/{$script}$#", "", $script_path);
    $kona3conf['baseurl'] = sprintf(
        "%s://%s%s",
        kona3request_scheme(),
        $host,
        $script_dir
    );
    kona3getPageTitleLink();
}
function kona3getPageTitleLink()
{
    global $kona3conf;

    $page_title = $page = $kona3conf["page"];
    $page_title_ = kona3text2html($page_title);
    $page_url = $kona3conf['page_url'] = kona3getPageURL($page);
    // if page_title has directories
    if (strpos($page_title, '/') >= 0) {
        $titles = explode('/', $page_title);
        $title_a = array();
        $title_links = array();
        foreach ($titles as $title) {
            $title_a[] = $title;
            $name = implode('/', $title_a);
            $name_html = kona3text2html($title);
            $name_link = kona3getPageURL($name);
            $title_links[] = "<a href='$name_link'>$name_html</a>";
        }
        $page_title_a = implode('/', $title_links);
    } else {
        $page_title_a = "<a href='{$page_url}'>{$page_title_}</a>";
    }
    $kona3conf['page_title'] = $page_title;
    $kona3conf['page_title_a'] = $page_title_a;
}

// execute
function kona3lib_execute()
{
    global $kona3conf;
    $action = $kona3conf["action"];
    $actionFile = kona3getEngineFName("action", $action);
    $actionFunc = "kona3_action_{$action}";
    $page = $kona3conf['page'];
    if (!file_exists($actionFile)) {
        $action_html = kona3htmlspecialchars($action);
        kona3error($page, "Invalid Action `$action_html`");
        exit;
    }
    include_once($actionFile);
    if (!function_exists($actionFunc)) {
        kona3error($page, "[System Error] Action not found.");
        exit;
    }
    call_user_func($actionFunc);
}

// get file path from kona3engine dir
function kona3getEngineFName($dir, $pname)
{
    global $kona3conf;
    $pname = kona3getPName($pname);
    $af = KONA3_DIR_ENGINE . "/$dir/$pname.inc.php";
    return $af;
}

// get config data
function kona3getConf($key, $def = FALSE)
{
    global $kona3conf;
    if (empty($kona3conf[$key])) {
        return $def;
    }
    return $kona3conf[$key];
}

// set config data, and return old value
function kona3setConf($key, $value, $def = FALSE)
{
    global $kona3conf;
    $old = isset($kona3conf[$key]) ? $kona3conf[$key] : $def;
    $kona3conf[$key] = $value;
    return $old;
}

// pname(Plugin name) is only alhpabet and number and %_-
function kona3getPName($pname)
{
    // sanitize path
    $pname = preg_replace("/([^a-zA-Z0-9\_\-\%]+)/", "", $pname);
    return $pname;
}

// get ext from file path
function kona3getFileExt($path)
{
    if (preg_match('#\.([a-zA-Z0-9_]+)$#', $path, $m)) {
        return $m[1];
    }
    return '';
}

// 編集できるファイル形式のリスト (issue #53)
// ページ名の末尾がこのリストの拡張子の場合だけ、そのファイルを直接編集する。
// それ以外の拡張子 (php, html, json など) はページ名の一部として扱い、
// ファイル名には別途 .txt / .md を付与する (例: xxxx.php → xxxx.php.txt)。
// 判定は小文字の 'txt' / 'md' との完全一致のみとする。大文字の .TXT / .MD は
// 直接編集の対象ではなくページ名の一部として扱う (kona3getWikiName() や
// ページ一覧・静的出力の \.(txt|md)$ 判定も大文字小文字を区別するため、
// ここだけ区別しないと保存先・メタ・一覧で扱いが食い違う。agy レビュー指摘)
function kona3getEditableExtList()
{
    return ['txt', 'md'];
}

// $ext が直接編集できる拡張子かどうか (先頭の '.' は除いて判定する)
function kona3isEditableExt($ext)
{
    $ext = ltrim((string)$ext, '.');
    return in_array($ext, kona3getEditableExtList(), TRUE);
}

// ページ名の末尾にある直接編集できる拡張子 (.txt / .md) を取り除いた名前を返す
// それ以外の拡張子はページ名の一部なので取り除かない
// (例: "Page.txt" → "Page", "xxxx.php" → "xxxx.php", "dir/Page.md" → "dir/Page")
function kona3stripEditableExt($wikiname)
{
    $ext = kona3getFileExt($wikiname);
    if ($ext !== '' && kona3isEditableExt($ext)) {
        return substr($wikiname, 0, strlen($wikiname) - strlen($ext) - 1);
    }
    return $wikiname;
}

// wikiname to filename (for text)
function koan3getWikiFileText($wikiname)
{
    include_once __DIR__ . '/kona3db.inc.php';

    // メタデータからmodeを取得
    $meta = function_exists('kona3db_loadPageMeta') ? kona3db_loadPageMeta($wikiname) : null;
    $mode = (is_array($meta) && isset($meta['mode'])) ? $meta['mode'] : '';

    $path_txt = kona3getWikiFile($wikiname, TRUE, '.txt');
    $path_md = kona3getWikiFile($wikiname, TRUE, '.md');

    $exists_txt = file_exists($path_txt);
    $exists_md = file_exists($path_md);

    // 1. メタデータにmodeがある場合、対応するファイルを優先
    if ($mode === 'Markdown') {
        if ($exists_md) {
            return $path_md;
        }
        if ($exists_txt) {
            return $path_txt;
        }
    } else if ($mode === 'KonaNotation') {
        if ($exists_txt) {
            return $path_txt;
        }
        if ($exists_md) {
            return $path_md;
        }
    }

    // 2. メタデータにmodeがない場合
    // 両方ある場合は、設定のデフォルトを確認
    if ($exists_txt && $exists_md) {
        $default_ext = kona3getConf('def_text_ext', 'md');
        if ($default_ext == 'md') {
            return $path_md;
        } else {
            return $path_txt;
        }
    }

    // 片方だけある場合
    if ($exists_md) {
        return $path_md;
    }
    if ($exists_txt) {
        return $path_txt;
    }

    // どちらもない場合はデフォルト
    $default_ext = kona3getConf('def_text_ext', 'md');
    return ($default_ext == 'md') ? $path_md : $path_txt;
}

// wikiname to filename
function kona3getWikiFile($wikiname, $autoExt = true, $ext = '.txt', $force_encode = FALSE)
{
    global $kona3conf;
    $path_data = KONA3_DIR_DATA;

    // encode
    if (empty($kona3conf['enc_pagename'])) {
        $kona3conf['enc_pagename'] = FALSE;
    }
    $encode = $kona3conf['enc_pagename'];
    if ($force_encode) {
        $encode = $force_encode;
    }

    // check path traversal (1/2)
    $wikiname = str_replace('..', '', $wikiname);

    // make path
    $wikiname = kona3getRelativePath($wikiname);
    $paths = explode("/", $wikiname);
    $rpath = array();
    foreach ($paths as $p) {
        $enc = $p;
        if ($encode) $enc = urlencode($p);
        // remove path travasal (2/2)
        $enc = str_replace('..', '', $enc);
        $rpath[] = $enc;
    }
    $res = $path_data . "/" . implode("/", $rpath);
    if ($autoExt) $res .= $ext;
    return $res;
}

// wikiname to url
function kona3getWikiUrl($wikiname)
{
    global $kona3conf;
    $path_url = $kona3conf["url.data"];
    $file_path = kona3getRelativePath($wikiname);
    $paths = explode("/", $file_path);
    $rpath = array();
    foreach ($paths as $p) {
        $rpath[] = urlencode($p);
    }
    $base = $path_url . (($path_url != '') ? '/' : '');
    $result = $base . implode("/", $rpath);
    return $result;
}

// get wiki data
function kona3getWikiPage($wikiname, $def = '')
{
    // 実際に存在するファイルを解決する (メタデータのmode → def_text_ext の優先順)
    // def_text_ext の拡張子だけで探すと、既存の MenuBar.txt 等が表示されなくなる (#302 フォローアップ)
    $file = koan3getWikiFileText($wikiname);
    if (file_exists($file)) {
        $text = @file_get_contents($file);
        if (kona3getFileExt($file) === 'txt') {
            require_once __DIR__ . '/kona3parser.inc.php';
            $html = konawiki_parser_convert($text);
            return $html;
        } else {
            require_once __DIR__ . '/kona3parser_md.inc.php';
            $html = kona3markdown_parser_convert($text);
            return $html;
        }
    }
    return $def;
}

// サイトナビ (#340 方向2): href がナビに載せてよいリンクかを判定し、指しているページ名を返す
// 戻り値: null (除外) または ['page' => ?string, 'external' => bool]
// $href はエンティティをデコード済みで trim 済みの値を受け取る
function kona3navParseHref($href)
{
    $href = (string)$href;
    if ($href === '' || $href[0] === '#') {
        return null;
    }
    // 制御文字や空白を含む href は、ブラウザが除去して解釈するため
    // スキーム判定をすり抜ける (java<TAB>script: など)。丸ごと除外する
    if (preg_match('/[\x00-\x20\x7F]/', $href)) {
        return null;
    }
    if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $href, $m)) {
        $scheme = strtolower($m[1]);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null; // javascript: mailto: data: tel: など
        }
        return ['page' => null, 'external' => true];
    }
    if (substr($href, 0, 2) === '//') {
        return ['page' => null, 'external' => true]; // プロトコル相対
    }
    // 相対 URL: 最初の / ? # より前に ':' があるものはスキーム風なので除外する
    $first_delim = strcspn($href, '/?#');
    $colon = strpos($href, ':');
    if ($colon !== false && $colon < $first_delim) {
        return null;
    }
    $url = explode('#', $href, 2)[0];
    $parts = explode('?', $url, 2);
    $path = $parts[0];
    $query = isset($parts[1]) ? $parts[1] : '';
    $index_name = kona3getConf('url.index');
    if (!is_string($index_name) || $index_name === '') {
        $index_name = 'index.php';
    }
    $base = basename($path);
    $is_index = ($path === '' || $base === 'index.php' || $base === $index_name);
    if ($is_index && $query !== '') {
        $segs = explode('&', $query);
        $seg0 = $segs[0];
        if ($seg0 !== '' && strpos($seg0, '=') === false) {
            $page = urldecode($seg0); // kona3lib_parseURI と同じデコード
            if (!isset($segs[1]) || $segs[1] === '' || $segs[1] === 'show') {
                return ['page' => $page, 'external' => false];
            }
            return null; // edit, search, plugin などはタブに載せない
        }
    }
    return ['page' => null, 'external' => false];
}

// サイトナビ: 変換済み HTML からリンク一覧を抽出する (I/O なし)
function kona3extractNavLinks($html)
{
    $html = (string)$html;
    if ($html === '') {
        return [];
    }
    $links = [];
    $seen = [];
    if (!preg_match_all('/<a\b([^>]*)>(.*?)<\/a>/is', $html, $matches, PREG_SET_ORDER)) {
        return [];
    }
    foreach ($matches as $m) {
        if (!preg_match('/(?<![\w-])href\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $m[1], $hm)) {
            continue;
        }
        if (isset($hm[4]) && $hm[4] !== '') {
            $raw = $hm[4];
        } else if (isset($hm[3]) && $hm[3] !== '') {
            $raw = $hm[3];
        } else {
            $raw = isset($hm[2]) ? $hm[2] : '';
        }
        $href = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $info = kona3navParseHref($href);
        if ($info === null) {
            continue;
        }
        // label
        $label = html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $label = trim(preg_replace('/[\s\x{00A0}\x{3000}]+/u', ' ', $label));
        if ($label === '') {
            if (!is_string($info['page'])) {
                continue;
            }
            $label = $info['page'];
        }
        // 重複は最初の 1 件だけ (内部ページは正規化したページ名で判定する)
        if (is_string($info['page'])) {
            $key = 'page:' . $info['page'];
        } else if ($info['external']) {
            $key = 'ext:' . explode('#', $href, 2)[0];
        } else {
            $key = 'href:' . explode('#', $href, 2)[0];
        }
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $links[] = [
            'label' => $label,
            'href' => $href,
            'page' => $info['page'],
            'external' => $info['external'],
        ];
        if (count($links) >= 100) {
            break; // ナビ用途の上限 (異常に多いリンクから守る)
        }
    }
    return $links;
}

// サイトナビ: GlobalBar のリンク一覧 (ヘッダーとフッターで使うためリクエスト内でキャッシュする)
function kona3getSiteNavLinks($refresh = false)
{
    static $cache = [];
    // href の形式が変わる静的モードの有無をキーに含める
    $key = !empty($GLOBALS['kona3conf']['static_mode']) ? 'static' : 'dynamic';
    if ($refresh || !isset($cache[$key])) {
        $cache[$key] = kona3extractNavLinks(kona3getWikiPage('GlobalBar', ''));
    }
    return $cache[$key];
}

// サイトナビ: 現在ページ (とその祖先) に一致するリンクを最大 1 件 active にする
function kona3markActiveNavLinks($links, $page)
{
    $page = (string)$page;
    // 候補ページ => 深さ
    $cands = [];
    if ($page !== '') {
        $parts = explode('/', $page);
        for ($depth = count($parts); $depth >= 1; $depth--) {
            $cands[implode('/', array_slice($parts, 0, $depth))] = $depth;
        }
    }
    $best = -1;
    $best_depth = 0;
    foreach ($links as $i => $link) {
        $links[$i]['active'] = false;
        if (!empty($link['external'])) {
            continue;
        }
        $depth = 0;
        if (is_string($link['page'])) {
            foreach ($cands as $p => $d) {
                if ((string)$p === $link['page']) {
                    $depth = $d;
                    break;
                }
            }
        } else {
            $href = explode('#', $link['href'], 2)[0];
            foreach ($cands as $p => $d) {
                $p = (string)$p;
                if ($href === kona3getPageURL($p) || $href === kona3getPageURL($p, 'show')) {
                    $depth = $d;
                    break;
                }
            }
        }
        if ($depth > $best_depth) {
            $best_depth = $depth;
            $best = $i;
        }
    }
    if ($best >= 0) {
        $links[$best]['active'] = true;
    }
    return $links;
}

// サイトナビ: タブ列 ('tabs') またはフッターのリンク列 ('footer') の HTML を返す
function kona3getSiteNavHTML($variant, $page)
{
    if ($variant !== 'tabs' && $variant !== 'footer') {
        return '';
    }
    $links = kona3markActiveNavLinks(kona3getSiteNavLinks(), $page);
    if (count($links) === 0) {
        return '';
    }
    $h = function ($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    };
    $items = '';
    foreach ($links as $link) {
        $href = $h($link['href']);
        $label = $h($link['label']);
        if ($variant === 'tabs') {
            if ($link['active']) {
                $items .= "    <li class=\"is-active\"><a href=\"{$href}\" aria-current=\"page\">{$label}</a></li>\n";
            } else if ($link['external']) {
                $items .= "    <li class=\"is-external\"><a href=\"{$href}\">{$label}</a></li>\n";
            } else {
                $items .= "    <li><a href=\"{$href}\">{$label}</a></li>\n";
            }
        } else {
            $items .= "<li><a href=\"{$href}\">{$label}</a></li>";
        }
    }
    if ($variant === 'tabs') {
        $aria = $h(lang('Site Navigation'));
        return "<nav id=\"kona3_sitenav\" class=\"kona3-sitenav\" aria-label=\"{$aria}\">\n" .
            "  <ul>\n{$items}  </ul>\n</nav>\n";
    }
    $aria = $h(lang('Site Links'));
    return "<nav class=\"kona3-footer-nav\" aria-label=\"{$aria}\">\n" .
        "  <ul>{$items}</ul>\n</nav>\n";
}

// relative path from KONA3_DIR_DATA
function kona3getRelativePath($wikiname)
{
    global $kona3conf;
    $path_data = KONA3_DIR_DATA;

    // check "file:/path/to/file"
    if (substr($wikiname, 0, 5) == 'file:') {
        $wikiname = substr($wikiname, 5);
        $len = strlen($path_data);
        if (substr($wikiname, 0, $len) === $path_data) {
            $wikiname = substr($wikiname, $len);
            if (substr($wikiname, 0, 1) == '/') {
                $wikiname = substr($wikiname, 1);
            }
        }
    }

    // check /path/to/data_dir/wikiname => /wikiname
    if (substr($wikiname, 0, strlen($path_data)) === $path_data) {
        $wikiname = substr($wikiname, strlen($path_data));
    }

    return $wikiname;
}


// show error page
function kona3error($title, $msg)
{
    if (!empty($GLOBALS['kona3conf']['static_mode'])) {
        throw new Kona3StaticException(trim(strip_tags("$title: $msg")));
    }
    $title = kona3htmlspecialchars($title);
    $err = "<div class='error_box'>" .
        "<h3 class='error'>$title</h3>" .
        "<div class='error pad'>$msg</div>" .
        "</div>";
    kona3template("message.html", array(
        'page_body'  => $err,
    ));
    exit;
}
function kona3showMessage($title, $msg, $tpl = '')
{
    if (!empty($GLOBALS['kona3conf']['static_mode'])) {
        throw new Kona3StaticException(trim(strip_tags("$title: $msg")));
    }
    $title = kona3htmlspecialchars($title);
    $body = "<div>" .
        "<h3>$title</h3>" .
        "<div class='pad'>$msg</div>" .
        "</div>";
    if ($tpl == '') {
        $tpl = 'message.html';
    }
    kona3template($tpl, array(
        'page_body'  => $body,
    ));
    exit;
}

function kona3template_prepare($name, $params)
{
    global $kona3conf;
    // header tags
    $head_tags = "";
    if (isset($kona3conf['header.tags'])) {
        foreach ($kona3conf['header.tags'] as $tag) {
            $head_tags .= $tag . "\n";
        }
    }
    $kona3conf['head_tags'] = $head_tags;

    // 静的出力モードのフラグ (テンプレートが未定義変数を参照しないよう常に定義する)
    $kona3conf['static_mode'] = !empty($kona3conf['static_mode']);

    // 編集画面モードのフラグ (issue #153: 編集画面では共通ヘッダー/フッターを出さない)
    $kona3conf['edit_screen'] = !empty($kona3conf['edit_screen']);

    // css tags
    $css = "";
    if (isset($kona3conf['css'])) {
        $csslist = $kona3conf['css'];
        $csslist = array_unique($csslist);
        foreach ($csslist as $c) {
            $css .= "<link rel=\"stylesheet\" type=\"text/css\"\n" .
                " href=\"{$c}\">\n";
        }
    }
    $kona3conf['css_tags'] = $css;

    // js tags
    $js = "";
    if (isset($kona3conf['js'])) {
        $jslist = $kona3conf['js'];
        $jslist = array_unique($jslist);
        foreach ($jslist as $j) {
            $js .= "<script type=\"text/javascript\"\n" .
                " src=\"$j\"></script>\n";
        }
    }
    $kona3conf['js_tags'] = $js;

    // FrontPage URL
    if (empty($kona3conf['FrontPage'])) {
        $kona3conf['FrontPage'] = 'FrontPage';
    }
    $kona3conf['FrontPage_url'] =
        kona3getPageURL($kona3conf['FrontPage']);

    // data file 
    if (empty($kona3conf['page'])) {
        $kona3conf['page'] = 'FrontPage';
    }
    if (empty($kona3conf['data_filename'])) {
        $kona3conf['data_filename'] =
            koan3getWikiFileText($kona3conf['page']);
    }
}

// Show template
function kona3template($name, $params)
{
    global $kona3conf, $FW_TEMPLATE_PARAMS;
    kona3template_prepare($name, $params);
    $FW_TEMPLATE_PARAMS = $kona3conf;
    template_render($name, $params);
}

function kona3getPage()
{
    global $kona3conf;
    $page = $kona3conf["page"];
    return $page;
}

// ページ名全体の文字数上限を返す (設定 page_name_max_length、0で無制限)
// kona3getConf() は 0 を「未設定」とみなしてしまうため、設定値を直接見る
function kona3getPageNameMaxLength()
{
    global $kona3conf;
    if (!isset($kona3conf['page_name_max_length'])) {
        return KONA3_PAGE_NAME_MAX_LENGTH;
    }
    $max = $kona3conf['page_name_max_length'];
    if (!is_numeric($max)) {
        return KONA3_PAGE_NAME_MAX_LENGTH;
    }
    $max = intval($max);
    return $max < 0 ? 0 : $max;
}

// ページ名が上限以内かどうかを確認する
// 問題なければ ''、問題があれば理由 (表示用メッセージ) を返す。
// ページの表示 (読み込み) には使わないこと (長すぎる名前の既存ページも表示はできる)。
// 新規作成・保存の可否判定と、編集画面を開いたときの警告表示に使う。
function kona3validatePageName($page)
{
    if (!is_string($page) || $page === '') {
        return lang('Page name is empty.');
    }
    // (1) 全体の文字数 (バイト数ではなく mb_strlen で数える)
    $max = kona3getPageNameMaxLength();
    if ($max > 0 && mb_strlen($page, 'UTF-8') > $max) {
        return sprintf(
            lang('Invalid Wiki Name: page name is too long (max %s characters)'),
            $max
        );
    }
    // (2) 階層ごとのバイト数 (ファイル名として保存できる長さ)
    // enc_pagename が有効なときは、実際に保存されるエンコード後の名前で数える
    $encode = !empty($GLOBALS['kona3conf']['enc_pagename']);
    foreach (explode('/', $page) as $segment) {
        if ($segment === '') {
            continue;
        }
        $stored = $encode ? urlencode($segment) : $segment;
        if (strlen($stored) > KONA3_PAGE_NAME_MAX_SEGMENT_BYTES) {
            return sprintf(
                lang('Invalid Wiki Name: each part of page name must be %s bytes or less'),
                KONA3_PAGE_NAME_MAX_SEGMENT_BYTES
            );
        }
    }
    return '';
}

function kona3isValidPageName($page)
{
    return kona3validatePageName($page) === '';
}

// ページ名が長すぎる場合に編集画面などへ表示する警告文を返す
// 問題なければ ''、長すぎれば「ページ名が長すぎて保存できません。」+ 理由を返す
function kona3getPageNameTooLongMessage($page)
{
    $reason = kona3validatePageName($page);
    if ($reason === '') {
        return '';
    }
    return lang('Page name is too long and cannot be saved.') . " ({$reason})";
}

// -----------------------------------------------
// ページの凍結 (#freeze, issue #16)
// -----------------------------------------------
// ページ本文の先頭行に「#freeze」と書くと、そのページは凍結され、
// 書き換え (保存・削除) には管理者権限が必要になる。
// 凍結の指定は KonaWiki 記法の「#freeze」のほか、Markdown 記法の
// プラグイン呼び出し「!!freeze」でもよい (どちらも先頭行だけが有効で、
// 本文の途中に書いても凍結にはならない)。
// 判定は表示用パーサーを介さず本文テキストに対して直接行うので、
// 記法モード (.txt/.md) によらず同じように働く。

// 本文テキストが凍結指定で始まっているかどうかを返す
function kona3isFrozenPageText($txt)
{
    if (!is_string($txt) || $txt === '') {
        return FALSE;
    }
    // BOMを取り除き、改行コードを LF にそろえる
    if (substr($txt, 0, 3) === "\xEF\xBB\xBF") {
        $txt = substr($txt, 3);
    }
    $txt = str_replace(["\r\n", "\r"], "\n", $txt);
    // 先頭行だけを見る
    $eol = strpos($txt, "\n");
    $first_line = ($eol === FALSE) ? trim($txt) : trim(substr($txt, 0, $eol));
    if ($first_line === '') {
        return FALSE;
    }
    // #freeze / #freeze(...) / !!freeze / !!freeze(...) / ♪freeze ...
    // 「freeze」の直後は、行末・空白・「(」・「;」のいずれかでなければならない
    // (#freezeXXX のような別プラグイン名や見出しと取り違えないため)
    return preg_match('/^(?:#|!!|♪)freeze(?:\s*\(.*\))?\s*;?$/u', $first_line) === 1;
}

// ページ (保存済みファイル) が凍結されているかどうかを返す
function kona3pageIsFrozen($page)
{
    $fname = koan3getWikiFileText($page);
    if (!is_file($fname)) {
        return FALSE;
    }
    $txt = @file_get_contents($fname);
    if ($txt === FALSE) {
        // ファイルがあるのに読めない場合は、安全側に倒して凍結として扱う
        // (読み込み失敗を「凍結ではない」とすると保護がすり抜けるため)
        return TRUE;
    }
    return kona3isFrozenPageText($txt);
}

function kona3getURLParams($params)
{
    $a = [];
    foreach ($params as $k => $v) {
        $a[] = urlencode($k) . "=" . urlencode($v);
    }
    return implode("&", $a);
}

function kona3getPageURL($page = "", $action = "", $stat = "", $paramStr = "")
{
    global $kona3conf;
    if ($page == "") $page = $kona3conf["page"];
    // 静的出力モード: showアクションは静的URLにする (docs/static_wiki.md 8章)
    if (!empty($kona3conf['static_mode']) && ($action == "" || $action == "show") && $stat == "" && $paramStr == "") {
        return kona3getStaticURL($page);
    }
    $page_ = urlencode($page);
    if ($action == "") $action = "show";
    $action_ = urlencode($action);
    $stat_ = urlencode($stat);

    // 基本URLを構築
    if (empty($kona3conf["url.index"])) {
        $kona3conf["url.index"] = 'index.php';
    }
    $url_index = $kona3conf["url.index"];
    $url = "{$url_index}?{$page_}";

    // FrontPageならオプションを削る
    if ($page == $kona3conf['FrontPage'] && $action == "show" && $stat == "" && $paramStr == '') {
        return $url_index;
    }

    // パラメータを追加
    if ($action != "") {
        $url .= "&" . $action_;
    }
    if ($stat != "") {
        $url .= "&" . $stat_;
    }
    if ($paramStr != "") {
        $url .= "&" . $paramStr;
    }
    return $url;
}

function kona3getResourceURL($file, $use_mtime = FALSE)
{
    global $kona3conf;
    // remove dir travasal
    $file = str_replace('..', '', $file);
    if (!empty($kona3conf['static_mode'])) {
        return kona3static_assetUrl('resource', $file);
    }
    $path_resource = $kona3conf['path_resource'];
    $path = "{$path_resource}/$file";
    if ($use_mtime && file_exists($path)) {
        $mtime = filemtime($path);
        return kona3getPageURL($file, "resource", "", "m=$mtime");
    }
    return kona3getPageURL($file, "resource");
}

// $skin を指定すると、設定中のスキンではなく、そのスキンのファイルのURLを返す
function kona3getSkinURL($file, $use_mtime = FALSE, $skin = NULL)
{
    global $kona3conf;
    $current = $kona3conf['skin'];
    if ($skin === NULL) {
        $skin = $current;
    }
    // check invalid skin pattern
    if (preg_match('#[^a-zA-Z0-9_\-]#', $skin)) {
        $skin = 'def';
    }
    // 設定中以外のスキンは、skinアクションに s=スキン名 で伝える
    $skinParam = ($skin !== $current) ? "s=" . urlencode($skin) : "";
    $path_skin = KONA3_DIR_SKIN;
    $path = "{$path_skin}/{$skin}/{$file}";
    // skinディレクトリにファイルがなければresourceを探す
    if (!file_exists($path)) {
        return kona3getResourceURL($file, $use_mtime);
    }
    // 静的出力モード
    if (!empty($kona3conf['static_mode'])) {
        return kona3static_assetUrl('skin', "{$skin}/{$file}");
    }
    // mtimeをつけて出力?
    $params = [];
    if ($use_mtime && file_exists($path)) {
        $params[] = "sm=" . filemtime($path);
    }
    if ($skinParam !== "") {
        $params[] = $skinParam;
    }
    return kona3getPageURL($file, "skin", "", implode("&", $params));
}

// スキンのCSSのURL一覧
// def 以外のスキンは、def のCSSを土台として先に読み込み、その上に各スキンの差分を重ねる
function kona3getSkinCSSURLs($use_mtime = FALSE)
{
    global $kona3conf;
    $urls = [];
    if ($kona3conf['skin'] !== 'def' && file_exists(KONA3_DIR_SKIN . '/def/kona3.css')) {
        $urls[] = kona3getSkinURL('kona3.css', $use_mtime, 'def');
    }
    $urls[] = kona3getSkinURL('kona3.css', $use_mtime);
    return $urls;
}

function kona3text2html($text)
{
    return htmlentities($text, ENT_QUOTES, 'UTF-8');
}

function kona3htmlspecialchars($text)
{
    if (is_array($text)) {
        $json = json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $text = ($json === false) ? '[Array]' : $json;
    } else if (is_object($text)) {
        if (method_exists($text, '__toString')) {
            $text = (string)$text;
        } else {
            $text = '[Object:' . get_class($text) . ']';
        }
    } else if (is_resource($text)) {
        $text = '[Resource]';
    }
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

// filename to wikiname
function kona3getWikiName($filename)
{
    global $kona3conf;
    $path_data = KONA3_DIR_DATA . '/';
    $f = str_replace($path_data, "", $filename);
    if (preg_match('#(.+)\.(txt|md)$#', $f, $m)) {
        $f = $m[1];
    }
    // decode「%xx%xx」format
    $f = urldecode($f);
    return $f;
}

// ---------------------------------------------------------------------------
// ページ一覧 (#314)
// ---------------------------------------------------------------------------

/**
 * data/ 以下にある全ページ名の一覧を返す (ページ一覧ビュー用)
 *
 * - .txt / .md ファイルを再帰的に走査する。同名で両方ある場合は1件にまとめる
 * - ドットで始まるパス要素 (`.meta` など) とシンボリックリンクは対象外
 * - 既定ではシステムページ (MenuBar / GlobalBar / SideBar) を除く
 *   (#ls プラグインの `show_system` なしの挙動に合わせる)
 * - 結果は同一リクエスト内のみキャッシュする ($includeSystem の値ごと)。
 *   2回目以降の呼び出しでは再走査しない (リクエストをまたぐキャッシュはしない)
 * @param bool $includeSystem TRUE ならシステムページも含める
 * @param bool $forceReload TRUE ならキャッシュを破棄して再走査する
 * @return string[] ソート済みのページ名一覧
 */
function kona3getAllPages($includeSystem = FALSE, $forceReload = FALSE)
{
    static $cache = [];
    if ($forceReload) {
        $cache = [];
    }
    $cacheKey = $includeSystem ? 'all' : 'normal';
    if (!$forceReload && isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }
    $dataDir = KONA3_DIR_DATA;
    if (!is_dir($dataDir)) {
        return [];
    }
    $systemPages = ['MenuBar' => TRUE, 'GlobalBar' => TRUE, 'SideBar' => TRUE];
    $pages = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dataDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $f) {
        if ($f->isLink() || !$f->isFile()) {
            continue;
        }
        $path = str_replace('\\', '/', $f->getPathname());
        $rel = substr($path, strlen(rtrim(str_replace('\\', '/', $dataDir), '/')) + 1);
        // ドットで始まるパス要素を含むものは対象外
        $hidden = FALSE;
        foreach (explode('/', $rel) as $seg) {
            if ($seg !== '' && $seg[0] === '.') {
                $hidden = TRUE;
                break;
            }
        }
        if ($hidden) {
            continue;
        }
        if (!preg_match('/\.(txt|md)$/', $rel)) {
            continue;
        }
        $name = kona3getWikiName($path);
        if ($name === '') {
            continue;
        }
        if (!$includeSystem && isset($systemPages[basename($name)])) {
            continue;
        }
        $pages[$name] = TRUE; // .txt と .md の重複をまとめる
    }
    $list = array_keys($pages);
    sort($list, SORT_STRING);
    $cache[$cacheKey] = $list;
    return $list;
}

/**
 * ページ名一覧をフォルダ階層のツリー構造に変換する
 *
 * 各ノードは ['name' => 区切り要素名, 'path' => その要素までのページ名,
 * 'is_page' => ページとして存在するか, 'children' => [要素名 => ノード]]
 * @param string[] $pages kona3getAllPages() の戻り値など
 * @return array ルート直下のノード一覧 (フォルダ優先・名前順)
 */
function kona3buildPageTree($pages)
{
    $root = [];
    foreach ($pages as $page) {
        if ($page === '') {
            continue;
        }
        $parts = explode('/', $page);
        $nodes = &$root;
        $path = '';
        foreach ($parts as $i => $part) {
            $path = ($path === '') ? $part : $path . '/' . $part;
            if (!isset($nodes[$part])) {
                $nodes[$part] = [
                    'name' => $part,
                    'path' => $path,
                    'is_page' => FALSE,
                    'children' => [],
                ];
            }
            if ($i === count($parts) - 1) {
                $nodes[$part]['is_page'] = TRUE;
            }
            $nodes = &$nodes[$part]['children'];
        }
        unset($nodes);
    }
    // フォルダ (子を持つノード) を先に、同じ種類の中では名前順にする
    $sortNodes = function (&$nodes) use (&$sortNodes) {
        uksort($nodes, function ($a, $b) use ($nodes) {
            $aDir = !empty($nodes[$a]['children']) ? 0 : 1;
            $bDir = !empty($nodes[$b]['children']) ? 0 : 1;
            if ($aDir !== $bDir) {
                return $aDir - $bDir;
            }
            return strcmp((string)$a, (string)$b);
        });
        foreach ($nodes as &$node) {
            if (!empty($node['children'])) {
                $sortNodes($node['children']);
            }
        }
        unset($node);
    };
    $sortNodes($root);
    return $root;
}

/**
 * ページツリーを Explorer 風の折りたたみ可能な HTML (<details> 方式) に変換する
 * ページ名はエスケープし、ページへのリンクは kona3getPageURL() で作る
 * @param array $tree kona3buildPageTree() の戻り値
 * @return string HTML
 */
function kona3renderPageTree($tree)
{
    $renderNodes = function ($nodes) use (&$renderNodes) {
        $html = '<ul>';
        foreach ($nodes as $node) {
            $nameH = kona3text2html($node['name']);
            $pathH = htmlspecialchars($node['path'], ENT_QUOTES, 'UTF-8');
            $label = $nameH;
            $pageLink = '';
            if (!empty($node['is_page'])) {
                $url = htmlspecialchars(kona3getPageURL($node['path']), ENT_QUOTES, 'UTF-8');
                $label = "<a href=\"{$url}\">{$nameH}</a>";
                $openLabel = htmlspecialchars(lang('Open Page'), ENT_QUOTES, 'UTF-8');
                $pageLink = " <a class=\"pt-open\" href=\"{$url}\" title=\"{$openLabel}: {$pathH}\" aria-label=\"{$openLabel}: {$pathH}\">🔗</a>";
            }
            if (!empty($node['children'])) {
                // フォルダ名は <summary> の開閉専用にし、フォルダ自体がページの
                // 場合はページへのリンクを分離する (開閉と遷移の競合を避ける)
                $dirLabel = $nameH . $pageLink;
                $html .= "<li class=\"pt-node pt-dir\" data-path=\"{$pathH}\">"
                    . '<details><summary><span class="pt-icon" aria-hidden="true">📁</span> '
                    . $dirLabel . '</summary>'
                    . $renderNodes($node['children'])
                    . '</details></li>';
            } else {
                $html .= "<li class=\"pt-node pt-page\" data-path=\"{$pathH}\">"
                    . '<span class="pt-icon" aria-hidden="true">📄</span> '
                    . $label . '</li>';
            }
        }
        $html .= '</ul>';
        return $html;
    };
    return '<div class="kona3-pagetree">' . $renderNodes($tree) . '</div>';
}

function kona3getSysInfo()
{
    global $kona3conf;
    $href = "https://kujirahand.com/konawiki3/";
    $ver  = KONAWIKI_VERSION;
    $opt = "";
    if ($kona3conf["wiki_private"]) $opt .= "(private)";
    return
        "<span class='konawiki3copyright'>" .
        "<a href=\"$href\">Konawiki3 v.{$ver} {$opt}</a>" .
        "</span>";
}

function kona3getCtrlMenuArray($type)
{
    global $kona3conf;
    $page = $kona3conf['page'];
    //
    $new_uri = kona3getPageURL($page, 'new');
    $edit_uri = kona3getPageURL($page, 'edit', '');
    $login_uri = kona3getPageURL($page, 'login');
    $logout_uri = kona3getPageURL($page, 'logout');
    $search_uri = kona3getPageURL($page, 'search');
    $pagelist_uri = kona3getPageURL($page, 'pagelist');
    $pdf_uri = kona3getPageURL($page, 'pdf');
    $attach_uri = kona3getPageURL($page, 'attach');
    $print_uri = kona3getPageURL($page, 'print');
    $FrontPage_uri = kona3getPageURL($kona3conf['FrontPage']);
    // $email_logs_uri = kona3getPageURL($page, 'emailLogs');
    // $users_uri = kona3getPageURL($page, 'users');
    //
    $FrontPage_label = '🏠 ' . $kona3conf['FrontPage'];
    //
    $list = array();
    // 静的出力モード: 動的な機能(検索・ログイン等)へのリンクは出さない
    if (!empty($kona3conf['static_mode'])) {
        if ($type != "bar") {
            $list[] = array($FrontPage_label, $FrontPage_uri);
        }
        if (!empty($kona3conf['static_php_url'])) {
            $list[] = array(lang('Edit'), $kona3conf['static_php_url']);
        }
        return $list;
    }
    // ページ一覧 (#314): 設定で許可されているときだけ表示する
    $show_page_list = kona3getConf('show_page_list');
    // ログインボタンを隠す (#332)
    $hide_login_button = kona3getConf('hide_login_button');
    if (!kona3isLogin()) {
        if ($type == "bar") {
            $list[] = array(lang('Search'), $search_uri);
            if ($show_page_list) {
                $list[] = array(lang('Page List'), $pagelist_uri);
            }
            if (!$hide_login_button) {
                $list[] = array(lang('Login'), $login_uri);
            }
        } else {
            $list[] = array($FrontPage_label, $FrontPage_uri);
            $list[] = array(lang('Search'), $search_uri);
            if ($show_page_list) {
                $list[] = array(lang('Page List'), $pagelist_uri);
            }
            if (!$hide_login_button) {
                $list[] = array(lang('Login'), $login_uri);
            }
        }
    } else {
        $loginInfo = kona3getLoginInfo();
        $user = $loginInfo['user'];
        $userpage_uri = kona3getPageURL($user, 'user');
        //
        // ユーザー名(メールアドレス)は表示せず「マイページ」ボタンにする (issue #274)
        $mypage_label = lang('My Page');
        if (kona3isAdmin()) {
            $list[] = array("👑 $mypage_label", $userpage_uri);
        } else {
            $list[] = array("🙋 $mypage_label", $userpage_uri);
        }
        $list[] = array(lang('Edit'), $edit_uri);
        $list[] = array(lang('New'), $new_uri);
        $list[] = array(lang('Search'), $search_uri);
        if ($show_page_list) {
            $list[] = array(lang('Page List'), $pagelist_uri);
        }
        $list[] = array(lang('Print'), $print_uri);
        if (kona3getConf('allow_upload')) {
            $list[] = array(lang('Attach'), $attach_uri);
        }
        // ページの非公開/公開の切替 (確認画面で POST する)
        $private_label = kona3db_isPagePrivate($page) ? lang('Make Public') : lang('Make Private');
        $private_uri = kona3getPageURL($page, 'private');
        $list[] = array($private_label, $private_uri);
        if (kona3getConf('use_pdf_out')) {
            $list[] = array(lang('PDF'), $pdf_uri);
        }
        $list[] = array(lang('Logout'), $logout_uri);
    }
    return $list;
}

function kona3getCtrlMenu($type = 'bar')
{
    $list = kona3getCtrlMenuArray($type);
    // render
    if ($type == 'bar') {
        $ha = array();
        foreach ($list as $it) {
            $label = $it[0];
            $href  = $it[1];
            if ($href != "-") {
                $ha[] = "<a class='pure-button' href=\"$href\">$label</a>";
            } else {
                $ha[] = " - ";
            }
        }
        return implode(" ", $ha);
    }
    if ($type == 'list') {
        $ha = array();
        foreach ($list as $it) {
            $label = $it[0];
            $href  = $it[1];
            if ($href != "-") {
                $ha[] = "<li><a href=\"$href\">$label</a></li>";
            } else {
                $ha[] = "<li></li>";
            }
        }
        return '<ul>' . implode("", $ha) . '</ul>';
    }
    return '[ctrl_menu-error-no-type--]';
}

// localize
$lang_data = null;
function lang($msg, $def = null)
{
    global $lang_data;
    // Load message data
    if (!$lang_data) {
        $lang_data = [];
        $lang = kona3getLangCode();
        $langfile = KONA3_DIR_ENGINE . "/lang/$lang.inc.php";
        if (!file_exists($langfile)) {
            $langfile = KONA3_DIR_ENGINE . "/lang/en.inc.php"; // default lang
        }
        @include_once($langfile); // $lang_data
    }
    // get message data
    if (isset($lang_data[$msg])) {
        return $lang_data[$msg];
    }
    // default value
    return isset($def) ? $def : $msg;
}

function kona3getLangCode()
{
    // check code
    $lang = kona3getConf('lang', 'en');
    // language should be [a-z]+
    if (!preg_match('#^[a-z]+$#', $lang)) {
        $lang = 'en';
    }
    return $lang;
}

// get page body hash
function kona3getPageHash($body)
{
    return hash("sha256", $body);
}


// for template
function t_url($v)
{
    echo kona3getPageURL($v);
}
function t_edit_url($v)
{
    echo kona3getPageURL($v, 'edit');
}


function kona3date($value, $mode = 'easy')
{
    // for time=0
    if ($value === 0) return "@";
    // to_int
    if (is_int($value)) {
        $target = date(lang('date_format', 'Y-m-d'), $value);
    } else {
        $target = $value;
    }
    $now = time();
    // ちょっとだけの目安表示
    if ($mode == 'easy') {
        $sa = $now - $value;
        if ($sa < 3600) { // 1h
            return "<span class='date new'>1h</span>";
        } else if ($sa < 3600 * 6) {
            return "<span class='date new'>6h</span>";
        } else if ($sa < 3600 * 12) {
            $today = lang('Today');
            return "<span class='date new'>$today</span>";
        }
        $s = "";
        $y_now = date("Y", $now);
        $y     = date("Y", $value);
        if ($y_now == $y) {
            $dfe = lang('date_format_e', 'm-d');
            $s = date($dfe, $value);
        } else {
            $df = lang('date_format', 'Y-m-d');
            $s = date($df, $value);
        }
        return "<span class='date'>$s</span>";
    }
    //
    // しっかりと日付を表示
    //
    $opt = "";
    $new_limit = time() - (3600 * 24) /* hour */;
    if ($value > $new_limit) {
        $opt = " <span class='new'>New!</span>";
    }
    $fmt = kona3getConf("data_format", 'Y-m-d');
    $s = date($fmt, $value);
    //
    return "<span class='date'>{$s}</span>{$opt}";
}

function kona3datetime($value)
{
    $fmt1 = kona3getConf('date_format', 'Y-m-d');
    $fmt2 = kona3getConf('time_format', 'H:i:s');
    return date("{$fmt1} {$fmt2}", $value);
}

// plugin info
function kona3_getPluginInfo($plugin_name, $key, $def = FALSE)
{
    global $kona3conf;
    if (isset($kona3conf["plugins"][$plugin_name][$key])) {
        return $kona3conf["plugins"][$plugin_name][$key];
    }
    return $def;
}

function kona3_setPluginInfo($plugin_name, $key, $value)
{
    global $kona3conf;
    if (!isset($kona3conf['plugins'])) {
        $kona3conf['plugins'] = [];
    }
    if (!isset($kona3conf['plugins'][$plugin_name])) {
        $kona3conf['plugins'][$plugin_name] = [];
    }
    $kona3conf["plugins"][$plugin_name][$key] = $value;
}

// get plugin name
function kona3getPluginName($pname)
{
    // check alias
    $alias = kona3getConf("plugin_alias", []);
    if (!empty($alias[$pname])) {
        $pname = $alias[$pname];
    }
    // Sanitize path
    $pname = str_replace('/', '', $pname);
    $pname = str_replace('.', '', $pname);

    // 日本語ファイル名のプラグインはurlencodeした名前にする
    $pname = urlencode($pname);
    return $pname;
}

// plugin path info
function kona3getPluginPathInfo($pname)
{
    $uname = kona3getPluginName($pname);

    // path
    // 1段目: エンジン標準プラグイン, 2段目: ローカルプラグイン (data/.plugins/)
    $path  = KONA3_DIR_ENGINE . "/plugins/$uname.inc.php";
    if (!file_exists($path)) {
        $localPath = KONA3_DIR_DATA . "/.plugins/$uname.inc.php";
        if (file_exists($localPath)) {
            $path = $localPath;
        }
    }
    $func  = str_replace(["%", "-"], "_", $uname);

    // check disabled
    $disallow = FALSE;
    $pd = kona3getConf('plugin.disallow', []);
    if (isset($pd[$pname]) && $pd[$pname]) {
        $path = '';
        $disallow = TRUE;
    }
    return [
        "file" => $path,
        "init" => "kona3plugins_{$func}_init",
        "func" => "kona3plugins_{$func}_execute",
        "disallow" => $disallow,
    ];
}

// -----------------------------------------------
// CSRF token functions
// -----------------------------------------------
function kona3_getEditTokenKeyName($key)
{
    return "konawiki3_edit_token::{$key}";
}

function kona3_getEditTokenForceUpdate($key = 'default')
{
    $snameKey = kona3_getEditTokenKeyName($key);
    $snameTime = kona3_getEditTokenKeyName("{$key}.time");
    // generate new token
    $token = bin2hex(random_bytes(128));
    $_SESSION[$snameKey] = $token;
    $_SESSION[$snameTime] = time();
    return $_SESSION[$snameKey];
}

function kona3_getEditToken($key = 'default', $update = FALSE)
{
    $snameKey = kona3_getEditTokenKeyName($key);
    $snameTime = kona3_getEditTokenKeyName("{$key}.time");
    $limit = 60 * 60 * 24; // 1day

    // force update?
    if ($update) {
        return kona3_getEditTokenForceUpdate($key);
    }

    // check empty
    if (empty($_SESSION[$snameKey])) {
        return kona3_getEditTokenForceUpdate($key);
    }

    // check expire
    $time = isset($_SESSION[$snameTime]) ? $_SESSION[$snameTime] : time();
    if (time() - $time >  $limit) {
        return kona3_getEditTokenForceUpdate($key);
    }

    return $_SESSION[$snameKey];
}

// トークン検証の結果を理由付きで返す (#132)
// 戻り値: 'ok' | 'no_session_token' | 'no_post_token' | 'mismatch'
// - no_session_token: セッション側にトークンがない (セッション切れ等で、
//   フォームを開いたときのセッションが失われている)
// - no_post_token: 送信データ (POST、なければ GET) にトークンが
//   含まれていない (古いフォームやトークンなしの送信)
// - mismatch: トークンが一致しない (別のタブでフォームを開き直して
//   トークンが更新された、期限切れで再発行された等)
function kona3_checkEditTokenReason($key = 'default')
{
    $sname = kona3_getEditTokenKeyName($key);
    $sessionValue = isset($_SESSION[$sname]) && is_string($_SESSION[$sname])
        ? trim($_SESSION[$sname]) : '';
    if ($sessionValue === '') {
        return 'no_session_token';
    }
    $postRaw = kona3post($key, '');
    $postValue = is_string($postRaw) ? trim($postRaw) : '';
    if ($postValue === '') {
        // GETリンクでトークンを渡す画面もあるため、POSTになければGETも見る (#46)。
        // 履歴の表示/削除リンク (kona3db_getPageHistory が生成) や
        // ユーザー一覧のリンクは GET で edit_token を渡す設計で、
        // #126 では GET も照合していたが、#132 の理由付き化で
        // POST のみに後退し、履歴削除リンクが常に Invalid Token に
        // なっていた。POST を優先し、値が送られた場合だけ GET を使う。
        $getRaw = isset($_GET[$key]) ? $_GET[$key] : '';
        $postValue = is_string($getRaw) ? trim($getRaw) : '';
    }
    if ($postValue === '') {
        return 'no_post_token';
    }
    return hash_equals($sessionValue, $postValue) ? 'ok' : 'mismatch';
}

function kona3_checkEditToken($key = 'default')
{
    return kona3_checkEditTokenReason($key) === 'ok';
}

function kona3_getEditTokenForm($page = 'default', $action = 'edit', $label = 'Edit', $style = '')
{
    // style
    if ($style !== '') {
        $style = "style='$style'";
    }
    // get token
    $edit_token = kona3_getEditToken("edit_token");
    $url = kona3getPageURL($page, $action);
    // html
    $html = implode("\n", [
        "<form method='POST' action='$url'>",
        "<input type='hidden' name='edit_token' value='$edit_token'>",
        "<input type='submit' class='pure-button pure-button-primary' value='$label' $style>",
        "</form>",
    ]);
    return $html;
}

// -----------------------------------------------

function kona3getShortcutLink()
{
    $file_not_found = kona3getConf("page_not_found", FALSE);
    if ($file_not_found) {
        return '<!-- no shortcut -->';
    } else {
        $page = $_GET['page'];
    }
    $real_url = kona3getPageURL($page);
    $page_h = kona3htmlspecialchars($page);
    $res = "<a href=\"$real_url\">$page_h</a>";

    // エイリアスをチェックして表示する
    if (function_exists('kona3db_loadPageMeta')) {
        $meta = kona3db_loadPageMeta($page);
        if ($meta && isset($meta['aliases']) && is_array($meta['aliases']) && !empty($meta['aliases'])) {
            $aliases_h = [];
            foreach ($meta['aliases'] as $alias) {
                $alias_h = kona3htmlspecialchars($alias);
                $url = kona3htmlspecialchars(kona3getPageURL($alias));
                $aliases_h[] = "<a href=\"$url\">$alias_h</a>";
            }
            $alias_label = lang('alias');
            $res .= " &nbsp; ({$alias_label}: " . implode(', ', $aliases_h) . ")";
        }
    }
    return $res;
}



// 戻り値: TRUE=送信を試みた, FALSE=送信設定が未完了のため送信しなかった
// (admin_email が未設定または初期値のままでは送信しない。その場合に
// 呼び出し側が無言で「送信しました」と案内しないよう、結果を返す)
function kona3lib_send_email($to, $subject, $email_body)
{
    $admin_email = kona3getConf('admin_email', '');
    if ($admin_email == '' || $admin_email == 'admin@example.com') {
        return FALSE;
    }
    $headers = "From: $admin_email";
    @mb_send_mail($to, $subject, $email_body, $headers);
    //
    // 送信したことを記録する
    $db = database_get();
    $stmt = $db->prepare(
        'INSERT INTO email_logs (mailto, body, title, ctime) ' .
            'VALUES(?, ?,?,?)'
    );
    $stmt->execute([$to, $email_body, $subject, time()]);
    return TRUE;
}

function kona3lib_send_email_to_admin($subject, $email_body)
{
    $admin_email = kona3getConf('admin_email', '');
    kona3lib_send_email($admin_email, $subject, $email_body);
}

function kona3jump($url, $msg = '')
{
    header("Location: $url");
    $msg = ($msg == '') ? "Jump to <a href='$url'>$url</a>" : $msg;
    kona3showMessage('Jump', $msg);
}

function kona3path_join($path, $file)
{
    if (substr($path, -1) == '/') {
        return $path . $file;
    } else {
        return $path . '/' . $file;
    }
}

function kona3postDiscordWebhook($page, $msg = '')
{
    $discord_webhook_url = kona3getConf('discord_webhook_url', '');
    if ($discord_webhook_url == '') {
        return;
    }
    // Webhook
    $wikiTitle = kona3getConf('wiki_title', 'konawiki3');
    // MenuやFrontPageは除外
    if (preg_match('#^(Menu|FrontPage|GlobalBar|SideBar)$#', $page)) {
        return;
    }
    // check interval
    $last_times = json_decode(kona3db_getMetaStr('discord_webhook_last_times', '{}'), TRUE);
    // 3時間以内のエントリのみ残す
    $remain = [];
    $limit = time() - 60 * 60 * 3;
    // ~~~~~~~~~ $limit -----$val------ $now
    foreach ($last_times as $key => $val) {
        if ($limit < $val) {
            $remain[$key] = $val;
        }
    }
    $last_times = $remain;
    // check interval
    $last_t = isset($last_times[$page]) ? $last_times[$page] : 0;
    if ($last_t == 0) { // new post
        $last_times[$page] = time();
        kona3db_setMetaStr('discord_webhook_last_times', json_encode($last_times));
    } else {
        return;
    }

    // page link
    $app_url = kona3getPageURL($page);
    //メッセージの内容を定義
    $contents = sprintf(lang('The page "%s" has been updated.'), $page) . "\n$app_url";
    $message = array(
        'username' => $wikiTitle,
        'content'  => $contents
    );
    $message_json = json_encode($message);
    // curlを利用してポスト(非同期)
    $curl_command = sprintf(
        'curl -X POST %s -H "Content-Type: application/json; charset=utf-8" -d %s --insecure > /dev/null 2>&1 &',
        escapeshellarg($discord_webhook_url),
        escapeshellarg($message_json)
    );
    @exec($curl_command);
    /*
    // PHP code
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $discord_webhook_url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json; charset=utf-8'));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($message));
    $_resp = curl_exec($ch);
    curl_close($ch);
    */
}

function kona3lib_checkSecurity()
{
    // check security version
    $security_check_file = KONA3_DIR_PRIVATE . '/.security_check.v3_3_12.php';
    if (file_exists($security_check_file)) {
        return;
    }
    // check private/.htaccess
    $htaccessBody = <<< EOS
# Deny all access
<IfModule mod_authz_core.c>
  Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
  Order Allow,Deny
  Deny from all
</IfModule>
EOS;
    // cache dir
    $cache_htaccess = KONA3_DIR_PRIVATE . '/.htaccess';
    file_put_contents($cache_htaccess, $htaccessBody);
    // private dir
    $private_htaccess = KONA3_DIR_PRIVATE . '/.htaccess';
    file_put_contents($private_htaccess, $htaccessBody);
    // body dir
    $body_htaccess = KONA3_DIR_DATA . '/.htaccess';
    file_put_contents($body_htaccess, $htaccessBody);
    file_put_contents($security_check_file, "ok");
}

// file lock save
// 改行コード正規化 (issue #251)
// 設定 'newline_code' に応じてテキストの改行コードを統一する
//   'LF': LF(\n)に統一
//   'CRLF': CRLF(\r\n)に統一
//   'original'(既定): 保存対象ファイル($fname)の改行コードを維持する
//     (既存ファイルの CRLF と LF の数を数えて多い方を採用。
//      同数のときは LF。新規ファイルはLF)
function kona3_normalizeNewlineCode($contents, $fname)
{
    global $kona3conf;
    $mode = isset($kona3conf['newline_code'])
        ? $kona3conf['newline_code'] : 'original';
    // まずすべて LF に正規化
    $lf = str_replace(["\r\n", "\r"], "\n", $contents);
    $use_crlf = FALSE;
    if ($mode === 'CRLF') {
        $use_crlf = TRUE;
    } else if ($mode === 'original' && is_string($fname) && $fname !== ''
        && file_exists($fname)) {
        // 元のファイルの改行コードを検出する
        // (混在ファイルの場合は CRLF と LF の多い方を採用し、
        //  同数のときは LF を選択して既存行の変化を防ぐ)
        $orig = @file_get_contents($fname);
        if (is_string($orig)) {
            $cnt_crlf = substr_count($orig, "\r\n");
            $cnt_lf = substr_count($orig, "\n") - $cnt_crlf;
            $use_crlf = ($cnt_crlf > $cnt_lf);
        }
    }
    if ($use_crlf) {
        return str_replace("\n", "\r\n", $lf);
    }
    return $lf;
}

function kona3lock_save($path, $contents, $retry = 3, $usleep = 100000)
{
    for ($try = 0; $try < $retry; $try++) {
        $fp = fopen($path, 'c+');
        if (!$fp) {
            return FALSE;
        }
        if (flock($fp, LOCK_EX)) {
            ftruncate($fp, 0);
            fwrite($fp, $contents);
            flock($fp, LOCK_UN);
            fclose($fp);
            return TRUE;
        }
        fclose($fp);
        usleep($usleep);
    }
    return FALSE;
}

// kona3lock_save の排他版: ロック保持中に現行内容のハッシュが
// $expected_hash と一致する場合だけ書き換える (issue #239 レビュー対応)。
// 戻り値: TRUE=書き込み成功 / FALSE=I/O失敗 / 'conflict'=内容が変わっていた
function kona3lock_save_checked($path, $contents, $expected_hash, $retry = 3, $usleep = 100000)
{
    for ($try = 0; $try < $retry; $try++) {
        $fp = fopen($path, 'c+');
        if (!$fp) {
            usleep($usleep);
            continue;
        }
        if (flock($fp, LOCK_EX)) {
            rewind($fp);
            $cur = stream_get_contents($fp);
            if ($cur === FALSE || kona3getPageHash($cur) !== $expected_hash) {
                flock($fp, LOCK_UN);
                fclose($fp);
                return 'conflict';
            }
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, $contents);
            flock($fp, LOCK_UN);
            fclose($fp);
            return TRUE;
        }
        fclose($fp);
        usleep($usleep);
    }
    return FALSE;
}

// file lock load
function kona3lock_load($path, $retry = 3, $usleep = 100000)
{
    // ファイルかどうかチェック
    if (is_file($path) === FALSE) {
        return FALSE;
    }
    for ($try = 0; $try < $retry; $try++) {
        $fp = fopen($path, 'r');
        if (!$fp) {
            return FALSE;
        }
        if (flock($fp, LOCK_SH)) {
            $size = filesize($path);
            if ($size > 0) {
                $contents = fread($fp, $size);
            } else {
                $contents = '';
            }
            flock($fp, LOCK_UN);
            fclose($fp);
            return $contents;
        }
        fclose($fp);
        usleep($usleep);
    }
    return FALSE;
}

// versionup notice
function kona3_getVersionupNotice()
{
    // 移行の実行は管理者のみのため、案内も管理者にだけ出す (#324)
    if (!kona3isAdmin()) {
        return '';
    }
    $json_path = KONA3_PAGE_ID_JSON;
    if (!file_exists($json_path)) {
        return '';
    }

    $token = kona3_getEditToken('versionup');
    $exec_url = kona3getPageURL('', 'versionup', '', 'ver=3.3to3.4&write_token=' . urlencode($token));
    $cancel_url = kona3getPageURL('', 'versionup', '', 'ver=3.3to3.4&cmd=delete_msg&write_token=' . urlencode($token));

    $exec_url_h = kona3htmlspecialchars($exec_url);
    $cancel_url_h = kona3htmlspecialchars($cancel_url);

    $html = '
    <div style="background: linear-gradient(135deg, #fff3cd 0%, #ffeeba 100%); border: 1px solid #ffeeba; border-radius: 8px; padding: 15px 20px; margin: 15px auto; max-width: 900px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); font-family: sans-serif; color: #856404; display: flex; align-items: center; justify-content: space-between; gap: 15px;">
        <div style="flex: 1;">
            <strong style="font-size: 1.1em; display: block; margin-bottom: 5px;">⚠️ ページID廃止に伴うデータ移行のお知らせ</strong>
            <span style="font-size: 0.9em; line-height: 1.4;">
                ページIDを利用したショートカットリンク（go.php?pageId）を継続して使用するためには、エイリアスファイルの作成が必要です。<br>
                ショートカットリンクを使っていた方は、以下のボタンをクリックして実行してください。
            </span>
        </div>
        <div style="display: flex; flex-direction: column; gap: 8px; min-width: 200px;">
            <a href="' . $exec_url_h . '" style="background: #ffc107; color: #212529; text-decoration: none; padding: 8px 16px; border-radius: 4px; text-align: center; font-weight: bold; font-size: 0.9em; box-shadow: 0 2px 4px rgba(0,0,0,0.1); transition: background 0.2s;">エイリアスファイル作成を実行</a>
            <a href="' . $cancel_url_h . '" style="background: transparent; color: #6c757d; text-decoration: underline; padding: 4px; border-radius: 4px; text-align: center; font-size: 0.85em; transition: color 0.2s;">このメッセージを消す</a>
        </div>
    </div>
    ';
    return $html;
}

// --- Hook System ---
global $kona3hooks;
$kona3hooks = [];

/**
 * Register a callback for a hook.
 * 
 * @param string $hookName
 * @param callable $callback
 * @return void
 */
function kona3addHook($hookName, $callback) {
    global $kona3hooks;
    if (!isset($kona3hooks[$hookName])) {
        $kona3hooks[$hookName] = [];
    }
    $kona3hooks[$hookName][] = $callback;
}

/**
 * Trigger all callbacks registered to a hook.
 * 
 * @param string $hookName
 * @param mixed ...$args
 * @return void
 */
function kona3triggerHook($hookName, ...$args) {
    global $kona3hooks;
    if (!isset($kona3hooks[$hookName])) {
        return;
    }
    foreach ($kona3hooks[$hookName] as $callback) {
        call_user_func_array($callback, $args);
    }
}

/**
 * Git commit and push helper for hooks.
 * 
 * @param string $page
 * @param string $edit_ext
 * @return void
 * @throws Exception
 */
function kona3git_commit_and_push($page, $edit_ext, $old_ext = '') {
    global $kona3conf;
    $autoload_file = __DIR__ . '/vendor/autoload.php';
    if (file_exists($autoload_file)) {
        require_once $autoload_file;
    } else {
        throw new Exception('vendor/autoload.php not found. Please run composer install.');
    }

    // edit_ext / old_ext の検証 (#53 agy レビュー指摘):
    // 直接編集できる拡張子以外が渡された場合は、実際のファイルから解決する。
    // (改ざんされた edit_ext='php' 等で data/xxxx.php を対象にしてしまわないため)
    if (!kona3isEditableExt($edit_ext)) {
        $resolved_ext = kona3getFileExt(koan3getWikiFileText($page));
        $edit_ext = kona3isEditableExt($resolved_ext)
            ? $resolved_ext : kona3getConf('def_text_ext', 'md');
        if (!kona3isEditableExt($edit_ext)) {
            $edit_ext = 'md';
        }
    }
    if (!kona3isEditableExt($old_ext)) {
        $old_ext = '';
    }

    // Get absolute path of wiki file
    // 直接編集できる拡張子 (.txt / .md) の場合だけ、それがファイルの拡張子である。
    // それ以外の拡張子 (php など) はページ名の一部なので、edit_ext を付与する (#53)
    $test_ext = kona3getFileExt($page);
    if ($test_ext != '' && kona3isEditableExt($test_ext)) {
        $fname = kona3getWikiFile($page, FALSE, '');
        $page_no_ext = kona3stripEditableExt($page);
    } else {
        $fname = kona3getWikiFile($page . '.' . $edit_ext, FALSE, '');
        $page_no_ext = $page;
    }

    if (!file_exists($fname)) {
        return;
    }

    // Resolve old file path for removal if provided
    $old_fname = '';
    if ($old_ext !== '' && $old_ext !== $edit_ext) {
        $old_fname = kona3getWikiFile($page_no_ext . '.' . $old_ext, FALSE, '');
    }

    try {
        $branch = $kona3conf["git_branch"];
        $remote_repository = $kona3conf["git_remote_repository"];
        $repo = new Cz\Git\GitRepository(dirname($fname));

        if ($repo->getCurrentBranchName() != $branch) {
            $repo->checkout($branch);
        }

        // Remove old file from Git if it exists and is different
        if ($old_fname !== '' && $old_fname !== $fname) {
            try {
                $repo->removeFile($old_fname);
            } catch (Exception $e) {
                // Ignore errors if the file is not tracked or doesn't exist in git index
            }
        }

        $repo->addFile($fname);
        if ($repo->hasChanges()) {
            $userId = kona3getUserId();
            $repo->commit("Update $page by $userId");
            $repo->push($remote_repository, array($branch));
        }
    } catch (Exception $e) {
        throw new Exception('Git Error:' . $e->getMessage());
    }
}
