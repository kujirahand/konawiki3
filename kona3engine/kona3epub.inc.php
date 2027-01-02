<?php

/**
 * KonaWiki3 EPUB出力 (#459, docs/epub.md)
 *
 * 1. Wikiページを通常のパーサーでHTMLに描画する (閲覧者＝未ログインとして)
 * 2. 許可した要素・属性だけを写して、整形式のXHTMLにする
 * 3. 画像を取り込み、目次を作って、EPUB 3 のZIPにまとめる
 */

require_once __DIR__ . '/kona3lib.inc.php';
require_once __DIR__ . '/kona3db.inc.php';
require_once __DIR__ . '/kona3parser.inc.php';
require_once __DIR__ . '/kona3parser_md.inc.php';
// プラグイン (#column など) は show アクションの関数が読み込み済みであることを前提にしている
require_once __DIR__ . '/action/show.inc.php';

/** 1冊に収録できる最大ページ数 */
if (!defined('KONA3_EPUB_MAX_PAGES')) {
    define('KONA3_EPUB_MAX_PAGES', 2000);
}
define('KONA3_EPUB_XHTML_NS', 'http://www.w3.org/1999/xhtml');

/** EPUB出力で使う例外 */
class Kona3EpubException extends RuntimeException
{
}

// ---------------------------------------------------------------------------
// 設定
// ---------------------------------------------------------------------------

/** EPUBの生成に足りないPHP拡張の一覧 */
function kona3epub_missingExtensions()
{
    $res = [];
    foreach (['zip' => 'ZipArchive', 'dom' => 'DOMDocument'] as $ext => $class) {
        if (!class_exists($class)) {
            $res[] = $ext;
        }
    }
    return $res;
}

/** 設定画面の初期値 */
function kona3epub_defaultOptions()
{
    return [
        'title' => (string)kona3getConf('wiki_title', 'KonaWiki3'),
        'author' => '',
        'publisher' => '',
        'language' => kona3getLangCode(),
        'patterns' => '*',              // 収録ページの指定 (kona3epub_expandPages)
        'pages' => [],                  // 指定を展開したページ名の一覧
        'writing_mode' => 'horizontal', // horizontal | vertical
        'toc_depth' => 2,               // 目次に載せる見出しの深さ (1〜3)
        'toc_page' => true,             // 本文の先頭に目次ページを置く
        'break_h1' => false,            // 大見出しごとに改ページする
        'keep_links' => false,          // 収録外のページへのリンクを、WikiのURLとして残す
        'cover' => null,                // ['data' => バイナリ, 'type' => MIMEタイプ]
    ];
}

/**
 * フォームの入力を検証して設定にする
 * @param array $input $_POST 相当の配列
 * @return array [設定, エラーメッセージの配列]
 */
function kona3epub_parseOptions($input)
{
    $errors = [];
    $opts = kona3epub_defaultOptions();
    $str = function ($key) use ($input) {
        $v = isset($input[$key]) && is_string($input[$key]) ? $input[$key] : '';
        return preg_match('//u', $v) ? trim($v) : '';
    };
    foreach (['title', 'author', 'publisher'] as $key) {
        $v = preg_replace('/\s+/u', ' ', kona3epub_cleanText($str($key)));
        $opts[$key] = mb_substr($v, 0, 200, 'UTF-8');
    }
    if ($opts['title'] === '') {
        $errors[] = lang('EPUB title required');
    }
    $opts['language'] = $str('language');
    if (!preg_match('/^[a-zA-Z]{2,3}(-[a-zA-Z0-9]{2,8})*$/', $opts['language'])) {
        $errors[] = lang('EPUB invalid language');
    }
    $opts['writing_mode'] = ($str('writing_mode') === 'vertical') ? 'vertical' : 'horizontal';
    $opts['toc_depth'] = max(1, min(3, intval($str('toc_depth'))));
    foreach (['toc_page', 'break_h1', 'keep_links'] as $key) {
        $opts[$key] = ($str($key) !== '');
    }
    // 収録ページ
    $opts['patterns'] = $str('pages');
    list($opts['pages'], $pageErrors) = kona3epub_expandPages($opts['patterns']);
    $errors = array_merge($errors, $pageErrors);
    return [$opts, $errors];
}

/** 表紙画像として使えるか調べ、MIMEタイプを返す。使えなければ FALSE */
function kona3epub_coverType($data)
{
    $info = @getimagesizefromstring($data);
    $type = is_array($info) ? $info['mime'] : '';
    return in_array($type, ['image/jpeg', 'image/png', 'image/gif'], true) ? $type : false;
}

/**
 * ページ名を本の並び順で比べる
 * 階層ごとに、数字を数値として比べる (ch1/1-a, ch1/2-b, ch1/10-c, ch2/1-a, ch10/1-a の順)。
 * フォルダと同名のページ (ch1) は、その下位ページより前になる。
 */
function kona3epub_comparePages($a, $b)
{
    $as = explode('/', (string)$a);
    $bs = explode('/', (string)$b);
    $strip = function ($s) {
        return preg_replace('/(?<!\d)0+(?=\d)/', '', $s); // 01 と 1 を同じ数として扱う
    };
    foreach ($as as $i => $seg) {
        if (!isset($bs[$i])) {
            return 1;
        }
        $r = strnatcmp($strip($seg), $strip($bs[$i]));
        if ($r === 0) {
            $r = strcmp($seg, $bs[$i]);
        }
        if ($r !== 0) {
            return $r;
        }
    }
    return count($as) - count($bs);
}

/** ワイルドカードや正規表現で選べるページの一覧 (並び順。FrontPage が先頭) */
function kona3epub_candidatePages()
{
    global $kona3conf;
    $front = !empty($kona3conf['FrontPage']) ? $kona3conf['FrontPage'] : 'FrontPage';
    $res = [];
    foreach (kona3getAllPages() as $name) {
        $name = (string)$name; // 数字だけのページ名は int で返る
        // 非公開ページと、AI支援のひな形は本に入れない
        if ($name === 'ai_prompt' || kona3db_isPagePrivate($name)) {
            continue;
        }
        $file = kona3epub_findPageFile($name);
        // 別のページへ転送するだけのページ (!!alias) は章にならない
        if ($file === false || kona3show_find_alias_target((string)kona3lock_load($file)) !== false) {
            continue;
        }
        $res[] = $name;
    }
    usort($res, function ($a, $b) use ($front) {
        if ($a === $front || $b === $front) {
            return ($a === $front ? 0 : 1) - ($b === $front ? 0 : 1);
        }
        return kona3epub_comparePages($a, $b);
    });
    return $res;
}

/**
 * 1行の指定を正規表現にする
 * @return string|null|false 正規表現 / NULL: 普通のページ名 / FALSE: 正規表現の誤り
 */
function kona3epub_patternToRegex($line)
{
    if (preg_match('#^/(.+)/(i?)$#us', $line, $m)) {
        // ページ名の区切りの / をそのまま書けるように、別の区切り文字を使う
        $re = '~' . str_replace('~', '\~', $m[1]) . '~u' . $m[2];
        return (@preg_match($re, '') === false) ? false : $re;
    }
    if (strpbrk($line, '*?') === false) {
        return null;
    }
    $re = preg_quote(kona3stripEditableExt($line), '~');
    return '~^' . str_replace(['\*', '\?'], ['.*', '.'], $re) . '$~us';
}

/**
 * 収録ページの指定を、ページ名の一覧にする
 *
 * 1行に1つ、ページ名・ワイルドカード (* と ?)・正規表現 (/.../) を書く。
 * 行の順に並べ、1行で複数のページが選ばれるときは名前の順にする。
 * ! で始まる行は、ワイルドカードと正規表現で選ばれたページから除く。
 * @return array [ページ名の配列, エラーメッセージの配列]
 */
function kona3epub_expandPages($text)
{
    $pages = [];
    $errors = [];
    $includes = [];
    $excludes = [];
    foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $name = kona3stripEditableExt($line);
        if (kona3epub_findPageFile($name) !== false) {
            $includes[] = [$line, $name, null];
            continue;
        }
        $exclude = ($line[0] === '!');
        $pattern = $exclude ? trim(substr($line, 1)) : $line;
        $re = kona3epub_patternToRegex($pattern);
        if ($re === false) {
            $errors[] = lang('EPUB invalid regex') . ': ' . $line;
        } else if ($exclude) {
            $excludes[] = ($re !== null) ? $re : '~^' . preg_quote(kona3stripEditableExt($pattern), '~') . '$~u';
        } else if ($re !== null) {
            $includes[] = [$line, '', $re];
        } else {
            $errors[] = lang('EPUB page not found') . ': ' . $line;
        }
    }
    $candidates = null;
    foreach ($includes as list($line, $name, $re)) {
        if ($re === null) {
            $pages[$name] = true;
            continue;
        }
        if ($candidates === null) {
            $candidates = array_filter(kona3epub_candidatePages(), function ($c) use ($excludes) {
                foreach ($excludes as $ex) {
                    if (preg_match($ex, $c) === 1) {
                        return false;
                    }
                }
                return true;
            });
        }
        $found = false;
        foreach ($candidates as $c) {
            if (@preg_match($re, $c) === 1) {
                $pages[$c] = true;
                $found = true;
            }
        }
        if (!$found) {
            $errors[] = lang('EPUB page not found') . ': ' . $line;
        }
    }
    $pages = array_map('strval', array_keys($pages));
    if (!$pages && !$errors) {
        $errors[] = lang('EPUB pages required');
    } else if (count($pages) > KONA3_EPUB_MAX_PAGES) {
        $errors[] = lang('EPUB too many pages') . ' (' . count($pages) . ' / max: ' . KONA3_EPUB_MAX_PAGES . ')';
    }
    return [$pages, $errors];
}

/** ダウンロード時のファイル名 (拡張子なし) */
function kona3epub_fileName($title)
{
    $name = preg_replace('#[\\\\/:*?"<>|\x00-\x1F\x7F]+#u', '_', $title);
    $name = trim(mb_substr($name, 0, 80, 'UTF-8'), " .\t");
    return ($name === '') ? 'book' : $name;
}

// ---------------------------------------------------------------------------
// ページの読み込みと描画
// ---------------------------------------------------------------------------

/** ファイルが data/ の中の通常ファイルなら実パスを返す (シンボリックリンク経由の外部参照を防ぐ) */
function kona3epub_realDataFile($path)
{
    $real = realpath($path);
    $data = realpath(KONA3_DIR_DATA);
    if ($real === false || $data === false || !is_file($real) ||
        strpos($real, rtrim($data, '/\\') . DIRECTORY_SEPARATOR) !== 0) {
        return false;
    }
    return $real;
}

/** ページ本文のファイル (.txt / .md) を返す。無ければ FALSE */
function kona3epub_findPageFile($page)
{
    if ($page === '' || strpos($page, '..') !== false || strpos($page, "\0") !== false) {
        return false;
    }
    foreach (explode('/', $page) as $seg) {
        if ($seg === '' || $seg[0] === '.') {
            return false;
        }
    }
    $file = koan3getWikiFileText($page);
    return kona3epub_realDataFile($file) === false ? false : $file;
}

/**
 * ページをHTMLに描画する
 * EPUBは他の人に配る物なので、閲覧者 (未ログイン) として描画する。
 * #iflogin の内容や、取り込み先の非公開ページは含まれない。
 */
function kona3epub_renderPage($page)
{
    global $kona3conf, $konawiki_data, $kona3markdown_data;
    $file = kona3epub_findPageFile($page);
    $txt = ($file === false) ? false : kona3lock_load($file);
    if ($txt === false) {
        throw new Kona3EpubException(lang('EPUB page not found') . ': ' . $page);
    }
    $ext = '.' . kona3getFileExt($file);
    $meta = kona3db_loadPageMeta($page);
    $mode = (is_array($meta) && isset($meta['mode'])) ? $meta['mode'] : '';
    if ($mode === 'Markdown') {
        $ext = '.md';
    } else if ($mode === 'KonaNotation') {
        $ext = '.txt';
    }

    $saved = [$kona3conf, $konawiki_data, $kona3markdown_data, $_GET];
    $login = isset($_SESSION[KONA3_SESSKEY_LOGIN]) ? $_SESSION[KONA3_SESSKEY_LOGIN] : null;
    $level = ob_get_level();
    ob_start();
    try {
        unset($_SESSION[KONA3_SESSKEY_LOGIN]);
        $kona3conf['page'] = $_GET['page'] = $page;
        $kona3conf['action'] = $_GET['action'] = 'show';
        $kona3conf['data_filename'] = $file;
        $kona3conf['page_ext'] = $ext;
        $kona3conf['preview_mode'] = true; // カウンターなどの副作用を止める
        return ($ext === '.md') ? kona3markdown_parser_convert($txt) : konawiki_parser_convert($txt);
    } catch (Throwable $e) {
        // どのページで失敗したかが分かるようにする
        error_log('KonaWiki3 EPUB: ' . $page . ': ' . $e);
        throw new Kona3EpubException(lang('EPUB render error') . ': ' . $page . ' (' . $e->getMessage() . ')');
    } finally {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
        list($kona3conf, $konawiki_data, $kona3markdown_data, $_GET) = $saved;
        if ($login !== null) {
            $_SESSION[KONA3_SESSKEY_LOGIN] = $login;
        }
    }
}

// ---------------------------------------------------------------------------
// URLの解決
// ---------------------------------------------------------------------------

/**
 * 描画結果に含まれるURLが何を指すかを調べる
 * @return array ['type' => 'fragment'|'page'|'file'|'wiki'|'external'|'none', ...]
 *   fragment: 同じページ内 / page: Wikiページ / file: data内などの実ファイル
 *   wiki: Wikiのその他の画面 / external: 外部URL / none: 使えないURL
 */
function kona3epub_resolveUrl($url)
{
    global $kona3conf;
    $url = trim($url);
    if ($url === '') {
        return ['type' => 'none'];
    }
    if ($url[0] === '#') {
        return ['type' => 'fragment', 'fragment' => rawurldecode(substr($url, 1))];
    }
    $index = !empty($kona3conf['url.index']) ? $kona3conf['url.index'] : 'index.php';
    $script = !empty($kona3conf['scriptname']) ? $kona3conf['scriptname'] : 'index.php';
    list($body, $fragment) = array_pad(explode('#', $url, 2), 2, '');
    list($path, $query) = array_pad(explode('?', $body, 2), 2, '');

    // /wiki/index.php のようなサイトルート相対のURLも、同じWikiとして扱う
    $indexPath = (string)parse_url($index, PHP_URL_PATH);
    if (in_array($path, [$index, $script, './' . $script], true) ||
        ($path !== '' && $path[0] === '/' && $path === $indexPath)) {
        $args = [];
        foreach (explode('&', $query) as $p) {
            if (strpos($p, '=') === false) {
                $args[] = urldecode($p);
            }
        }
        $name = ltrim(isset($args[0]) ? $args[0] : '', '/');
        $action = (isset($args[1]) && $args[1] !== '') ? $args[1] : 'show';
        if ($name === '') {
            $name = !empty($kona3conf['FrontPage']) ? $kona3conf['FrontPage'] : 'FrontPage';
        }
        $abs = $index . ($query !== '' ? '?' . $query : '') . ($fragment !== '' ? '#' . $fragment : '');
        if ($action === 'data') {
            return ['type' => 'file', 'path' => KONA3_DIR_DATA . '/' . $name, 'url' => $abs];
        }
        if ($action === 'show') {
            return ['type' => 'page', 'page' => $name, 'fragment' => rawurldecode($fragment), 'url' => $abs];
        }
        return ['type' => 'wiki', 'url' => $abs];
    }
    // 添付フォルダなど、ファイルを直接指すURL
    $dirs = [[isset($kona3conf['url.data']) ? $kona3conf['url.data'] : '', KONA3_DIR_DATA]];
    if (!empty($kona3conf['url.attach']) && !empty($kona3conf['path.attach'])) {
        $dirs[] = [$kona3conf['url.attach'], $kona3conf['path.attach']];
    }
    foreach ($dirs as list($base, $dir)) {
        $base = rtrim((string)$base, '/');
        if ($base !== '' && strpos($path, $base . '/') === 0) {
            return [
                'type' => 'file',
                'path' => $dir . '/' . rawurldecode(substr($path, strlen($base) + 1)),
                'url' => '',
            ];
        }
    }
    if (preg_match('#^(https?://[^/\s]|mailto:)#i', $url)) {
        return ['type' => 'external', 'url' => $url];
    }
    return ['type' => 'none'];
}

/** data/ または添付フォルダの中にある、取り込んでよい画像の実パスを返す */
function kona3epub_imageFile($path, $allowHidden)
{
    global $kona3conf;
    if (strpos($path, '..') !== false || strpos($path, "\0") !== false) {
        return false;
    }
    $real = kona3epub_realDataFile($path);
    if ($real !== false) {
        $rel = substr($real, strlen(rtrim(realpath(KONA3_DIR_DATA), '/\\')));
        if (preg_match('#[/\\\\]\.#', $rel)) {
            return false; // .meta などの隠しファイル
        }
        if (!$allowHidden && kona3epub_asVisitor('kona3db_isFileHidden', $path)) {
            return false;
        }
        return $real;
    }
    $dir = !empty($kona3conf['path.attach']) ? realpath($kona3conf['path.attach']) : false;
    $real = realpath($path);
    if ($dir !== false && $real !== false && is_file($real) &&
        strpos($real, rtrim($dir, '/\\') . DIRECTORY_SEPARATOR) === 0) {
        return $real;
    }
    return false;
}

/** 未ログインの閲覧者として関数を呼ぶ */
function kona3epub_asVisitor($func, $arg)
{
    $login = isset($_SESSION[KONA3_SESSKEY_LOGIN]) ? $_SESSION[KONA3_SESSKEY_LOGIN] : null;
    unset($_SESSION[KONA3_SESSKEY_LOGIN]);
    try {
        return call_user_func($func, $arg);
    } finally {
        if ($login !== null) {
            $_SESSION[KONA3_SESSKEY_LOGIN] = $login;
        }
    }
}

/** 画像データのMIMEタイプ。EPUBに入れられない物は FALSE */
function kona3epub_imageType($data)
{
    $info = @getimagesizefromstring($data);
    if (is_array($info) && in_array($info['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
        return $info['mime'];
    }
    // SVG: 整形式で、スクリプトや実体宣言を含まない物だけ
    if (stripos($data, '<svg') === false || stripos($data, '<!DOCTYPE') !== false ||
        stripos($data, '<script') !== false || preg_match('/\son[a-z]+\s*=/i', $data)) {
        return false;
    }
    $dom = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $ok = $dom->loadXML($data, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$ok || $dom->documentElement->localName !== 'svg' ||
        $dom->documentElement->namespaceURI !== 'http://www.w3.org/2000/svg') {
        return false;
    }
    return 'image/svg+xml';
}

/** 画像をEPUBに追加してファイル名を返す (同じ内容は1つにまとめる) */
function kona3epub_addImage(&$book, $data)
{
    $key = sha1($data);
    if (isset($book['images'][$key])) {
        return $book['images'][$key]['name'];
    }
    $type = kona3epub_imageType($data);
    if ($type === false) {
        return false;
    }
    $exts = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif',
        'image/webp' => 'webp', 'image/svg+xml' => 'svg'];
    $name = sprintf('images/img%03d.%s', count($book['images']) + 1, $exts[$type]);
    $book['images'][$key] = ['name' => $name, 'type' => $type, 'data' => $data];
    return $name;
}

// ---------------------------------------------------------------------------
// HTML → XHTML
// ---------------------------------------------------------------------------

/** XMLに書けない制御文字を取り除く */
function kona3epub_cleanText($s)
{
    $r = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s);
    return is_string($r) ? $r : '';
}

/** XMLのエスケープ */
function kona3epub_h($s)
{
    return htmlspecialchars(kona3epub_cleanText((string)$s), ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/** id属性に使える文字列にする (同じ入力には同じ結果を返す) */
function kona3epub_id($s)
{
    if (preg_match('/^[A-Za-z_][A-Za-z0-9_.\-]*$/', $s)) {
        return $s;
    }
    return 'id-' . substr(sha1($s), 0, 12);
}

/** style属性から、安全で電子書籍でも意味のある指定だけを残す */
function kona3epub_style($style)
{
    $allow = '/^(color|background-color|font-(size|weight|style)|text-(align|decoration)|line-height|' .
        'width|height|max-width|(margin|padding|border)(-[a-z]+)*|float|clear|vertical-align|white-space|list-style-type)$/';
    $res = [];
    foreach (explode(';', $style) as $decl) {
        list($name, $value) = array_pad(explode(':', $decl, 2), 2, '');
        $name = strtolower(trim($name));
        $value = trim($value);
        if ($value === '' || !preg_match($allow, $name) ||
            !preg_match('/^[a-zA-Z0-9\s#%.,()\-!]+$/', $value) ||
            preg_match('/(url|expression)\s*\(/i', $value)) {
            continue;
        }
        $res[] = "$name: $value";
    }
    return implode('; ', $res);
}

/** HTMLの width / height の値をCSSの長さにする */
function kona3epub_cssLength($v)
{
    if (!preg_match('/^\s*(\d+(?:\.\d+)?)\s*(px|%)?\s*$/', $v, $m) || floatval($m[1]) <= 0) {
        return '';
    }
    return $m[1] . (isset($m[2]) ? $m[2] : 'px');
}

/** 1つの要素を出力側のDOMに作る */
function kona3epub_element($dst, $name, $attrs = [])
{
    $el = $dst->ownerDocument->createElementNS(KONA3_EPUB_XHTML_NS, $name);
    foreach ($attrs as $k => $v) {
        if ($v !== '') {
            $el->setAttribute($k, $v);
        }
    }
    $dst->appendChild($el);
    return $el;
}

function kona3epub_copyChildren(&$book, &$chap, $src, $dst)
{
    foreach ($src->childNodes as $child) {
        kona3epub_copyNode($book, $chap, $child, $dst);
    }
}

/**
 * HTMLのノードを、許可した要素・属性だけ XHTML のDOMへ写す
 * @param array $book 本全体の状態
 * @param array $chap 章の状態
 */
function kona3epub_copyNode(&$book, &$chap, $src, $dst)
{
    // 中身ごと捨てる要素
    static $drop = ['script', 'style', 'template', 'head', 'link', 'meta', 'base', 'iframe', 'frame',
        'object', 'embed', 'applet', 'canvas', 'svg', 'math', 'video', 'audio', 'form', 'input',
        'button', 'select', 'dialog', 'map'];
    // そのまま写す要素。ここに無い要素はタグだけを外す
    static $allow = ['p', 'div', 'span', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li',
        'dl', 'dt', 'dd', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'pre', 'code',
        'kbd', 'samp', 'var', 'blockquote', 'q', 'cite', 'em', 'strong', 'b', 'i', 'u', 's', 'small', 'sub',
        'sup', 'mark', 'del', 'ins', 'abbr', 'dfn', 'ruby', 'rt', 'rp', 'figure', 'figcaption', 'section',
        'article', 'aside', 'header', 'footer', 'details', 'summary', 'wbr'];
    // 廃止された要素の置き換え
    static $rename = ['center' => ['div', 'text-align: center'], 'font' => ['span', ''], 'big' => ['span', 'font-size: 1.2em'],
        'strike' => ['s', ''], 'tt' => ['code', ''], 'textarea' => ['pre', '']];

    if ($src->nodeType === XML_TEXT_NODE || $src->nodeType === XML_CDATA_SECTION_NODE) {
        $dst->appendChild($dst->ownerDocument->createTextNode(kona3epub_cleanText($src->nodeValue)));
        return;
    }
    if ($src->nodeType !== XML_ELEMENT_NODE) {
        return;
    }
    $name = strtolower($src->nodeName);
    $rawStyle = $src->getAttribute('style');
    if (in_array($name, $drop, true) || preg_match('/display\s*:\s*none/i', $rawStyle)) {
        return;
    }
    $class = trim($src->getAttribute('class'));
    if ($name === 'img') {
        kona3epub_copyImage($book, $chap, $src, $dst);
        return;
    }
    if ($name === 'a') {
        kona3epub_copyAnchor($book, $chap, $src, $dst);
        return;
    }
    if ($name === 'div' && strpos($class, 'kona3-mermaid-async') !== false &&
        kona3epub_copyMermaid($book, $chap, $src, $dst)) {
        return;
    }
    $addStyle = '';
    if (isset($rename[$name])) {
        list($name, $addStyle) = $rename[$name];
    }
    if (!in_array($name, $allow, true)) {
        kona3epub_copyChildren($book, $chap, $src, $dst);
        return;
    }
    // 属性
    $attrs = ['class' => $class];
    foreach (['title', 'lang', 'dir'] as $k) {
        $attrs[$k] = kona3epub_cleanText($src->getAttribute($k));
    }
    if (!in_array($attrs['dir'], ['ltr', 'rtl', 'auto'], true)) {
        unset($attrs['dir']);
    }
    if (!preg_match('/^[a-zA-Z]{2,3}(-[a-zA-Z0-9]+)*$/', $attrs['lang'])) {
        unset($attrs['lang']);
    }
    $numeric = ['td' => ['colspan', 'rowspan'], 'th' => ['colspan', 'rowspan'], 'ol' => ['start'], 'li' => ['value']];
    foreach (isset($numeric[$name]) ? $numeric[$name] : [] as $k) {
        if (preg_match('/^[1-9]\d{0,3}$/', $src->getAttribute($k))) {
            $attrs[$k] = $src->getAttribute($k);
        }
    }
    $styles = [$addStyle];
    if (preg_match('/^(left|right|center)$/i', $src->getAttribute('align'), $m)) {
        $styles[] = 'text-align: ' . strtolower($m[1]);
    }
    $styles[] = kona3epub_style($rawStyle);
    $attrs['style'] = implode('; ', array_filter($styles, 'strlen'));
    if ($name === 'details') {
        $attrs['open'] = 'open'; // 開閉できない端末でも読めるように
    }
    $el = kona3epub_element($dst, $name, $attrs);
    kona3epub_setId($chap, $el, $src->getAttribute('id'));
    kona3epub_copyChildren($book, $chap, $src, $el);
}

/** 章の中で重複しないidだけを付ける */
function kona3epub_setId(&$chap, $el, $id)
{
    $id = trim($id);
    if ($id === '') {
        return;
    }
    $id = kona3epub_id($id);
    if (!isset($chap['ids'][$id]) && !$el->hasAttribute('id')) {
        $chap['ids'][$id] = true;
        $el->setAttribute('id', $id);
    }
}

/** <img>: Wiki内の画像は取り込む。取り込めなければ代替テキストやリンクにする */
function kona3epub_copyImage(&$book, &$chap, $src, $dst)
{
    $url = trim($src->getAttribute('src'));
    $alt = kona3epub_cleanText($src->getAttribute('alt'));
    $name = false;
    $r = ['type' => 'none'];
    if (preg_match('#^data:image/[a-z+.\-]+;base64,(.+)$#is', $url, $m)) {
        $data = base64_decode(rawurldecode($m[1]), true);
        $name = ($data === false) ? false : kona3epub_addImage($book, $data);
    } else {
        $r = kona3epub_resolveUrl($url);
        if ($r['type'] === 'file') {
            $file = kona3epub_imageFile($r['path'], $chap['private']);
            $name = ($file === false) ? false : kona3epub_addImage($book, (string)file_get_contents($file));
            if ($alt === '') {
                $alt = basename($r['path']);
            }
        }
    }
    if ($name === false) {
        // EPUBは外部の画像を参照できないので、リンクに置き換える
        if ($r['type'] === 'external') {
            $text = ($alt !== '') ? $alt : $r['url'];
            for ($p = $src->parentNode; $p; $p = $p->parentNode) {
                if (strtolower($p->nodeName) === 'a') {
                    $dst->appendChild($dst->ownerDocument->createTextNode($text)); // 既にリンクの中
                    return;
                }
            }
            $a = kona3epub_element($dst, 'a', ['href' => kona3epub_externalHref($r['url'])]);
            $a->appendChild($dst->ownerDocument->createTextNode($text));
        } else if ($alt !== '') {
            $dst->appendChild($dst->ownerDocument->createTextNode("[$alt]"));
        }
        return;
    }
    $styles = [];
    $w = kona3epub_cssLength($src->getAttribute('width'));
    $h = kona3epub_cssLength($src->getAttribute('height'));
    if ($w !== '') {
        $styles[] = "width: $w"; // 縦横比を保つため、幅があれば高さは指定しない
    } else if ($h !== '') {
        $styles[] = "height: $h";
    }
    $styles[] = kona3epub_style($src->getAttribute('style'));
    $img = kona3epub_element($dst, 'img', [
        'src' => $name,
        'class' => trim($src->getAttribute('class')),
        'style' => implode('; ', array_filter($styles, 'strlen')),
    ]);
    $img->setAttribute('alt', $alt); // 空でも必須
}

/** 外部URLを、URLに使えない文字をエンコードして返す */
function kona3epub_externalHref($url)
{
    return preg_replace_callback('/[^\x21-\x7E]|["<>\\\\^`{|}]|%(?![0-9A-Fa-f]{2})/', function ($m) {
        return rawurlencode($m[0]);
    }, $url);
}

/** <a>: 収録したページへは本の中のリンクに、それ以外は設定に従う */
function kona3epub_copyAnchor(&$book, &$chap, $src, $dst)
{
    $id = $src->getAttribute('id') !== '' ? $src->getAttribute('id') : $src->getAttribute('name');
    if (strpos($src->getAttribute('class'), 'anchor_super') !== false) {
        // 見出しの「*」リンク: idだけを見出しに移す
        kona3epub_setId($chap, $dst, $id);
        return;
    }
    $href = '';
    if ($src->hasAttribute('href')) {
        $r = kona3epub_resolveUrl($src->getAttribute('href'));
        switch ($r['type']) {
            case 'fragment':
                $href = ($r['fragment'] === '') ? '' : $chap['file'] . '#' . kona3epub_id($r['fragment']);
                break;
            case 'page':
                $name = kona3stripEditableExt($r['page']);
                if (isset($book['files'][$name])) {
                    $href = $book['files'][$name];
                    if ($r['fragment'] !== '') {
                        $href .= '#' . kona3epub_id($r['fragment']);
                    }
                } else if ($book['opts']['keep_links']) {
                    $href = kona3epub_externalHref($r['url']);
                }
                break;
            case 'external':
                $href = kona3epub_externalHref($r['url']);
                break;
            case 'file':
                // 画像を拡大するためのリンクは、画像だけを残す
                if ($src->getElementsByTagName('img')->length > 0) {
                    break;
                }
                // no break
            case 'wiki':
                if ($book['opts']['keep_links'] && $r['url'] !== '') {
                    $href = kona3epub_externalHref($r['url']);
                }
                break;
        }
    }
    if ($href === '' && $id === '') {
        kona3epub_copyChildren($book, $chap, $src, $dst);
        return;
    }
    $a = kona3epub_element($dst, 'a', ['href' => $href, 'class' => trim($src->getAttribute('class'))]);
    kona3epub_setId($chap, $a, $id);
    kona3epub_copyChildren($book, $chap, $src, $a);
}

/** mermaidの図: 保存済みのSVGがあれば画像として取り込む */
function kona3epub_copyMermaid(&$book, &$chap, $src, $dst)
{
    foreach ($src->getElementsByTagName('a') as $a) {
        $r = kona3epub_resolveUrl($a->getAttribute('href'));
        if ($r['type'] !== 'file') {
            continue;
        }
        $file = kona3epub_imageFile($r['path'], $chap['private']);
        $name = ($file === false) ? false : kona3epub_addImage($book, (string)file_get_contents($file));
        if ($name === false) {
            return false;
        }
        $memo = $a->parentNode->parentNode; // div.memo > span > a
        $caption = '';
        foreach ($memo->childNodes as $n) {
            $caption .= ($n->nodeType === XML_TEXT_NODE) ? $n->nodeValue : '';
        }
        $caption = trim(kona3epub_cleanText($caption));
        $div = kona3epub_element($dst, 'div');
        kona3epub_element($div, 'img', ['src' => $name])->setAttribute('alt', $caption);
        if ($caption !== '') {
            $cap = kona3epub_element($div, 'div', ['class' => 'memo']);
            $cap->appendChild($dst->ownerDocument->createTextNode($caption));
        }
        return true;
    }
    return false;
}

/** 子孫の属性と子を引き継いで、要素名だけを変える */
function kona3epub_renameElement($el, $name)
{
    $new = $el->ownerDocument->createElementNS(KONA3_EPUB_XHTML_NS, $name);
    foreach (iterator_to_array($el->attributes) as $attr) {
        $new->setAttribute($attr->nodeName, $attr->nodeValue);
    }
    while ($el->firstChild) {
        $new->appendChild($el->firstChild);
    }
    $el->parentNode->replaceChild($new, $el);
    return $new;
}

/** 入れ子の規則に合わない所を直す (リーダーによっては表示できなくなるため) */
function kona3epub_fixNesting($body)
{
    $xp = new DOMXPath($body->ownerDocument);
    $xp->registerNamespace('x', KONA3_EPUB_XHTML_NS);
    // ul / ol の直下は li だけにする
    foreach (iterator_to_array($xp->query('.//x:ul|.//x:ol', $body)) as $list) {
        $li = null;
        foreach (iterator_to_array($list->childNodes) as $n) {
            if ($n->nodeName === 'li') {
                $li = $n;
            } else if ($n->nodeType === XML_TEXT_NODE && trim($n->nodeValue) === '') {
                continue;
            } else {
                if ($li === null) {
                    $li = $list->ownerDocument->createElementNS(KONA3_EPUB_XHTML_NS, 'li');
                    $list->insertBefore($li, $n);
                }
                $li->appendChild($n);
            }
        }
    }
    $names = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'dl', 'table', 'pre', 'blockquote',
        'hr', 'figure', 'section', 'article', 'aside', 'header', 'footer', 'details'];
    $block = implode(' or ', array_map(function ($n) { return "self::x:$n"; }, $names));
    // 見出しや強調の中のブロックは span にする
    $inline = 'ancestor::x:h1 or ancestor::x:h2 or ancestor::x:h3 or ancestor::x:h4 or ancestor::x:h5 or ' .
        'ancestor::x:h6 or ancestor::x:pre or ancestor::x:strong or ancestor::x:em or ancestor::x:b or ' .
        'ancestor::x:i or ancestor::x:u or ancestor::x:s or ancestor::x:code or ancestor::x:small';
    foreach (iterator_to_array($xp->query(".//*[(self::x:div or self::x:p) and ($inline)]", $body)) as $el) {
        kona3epub_renameElement($el, 'span');
    }
    // ブロックを含む p / span は div にする
    foreach (iterator_to_array($xp->query(".//*[(self::x:p or self::x:span) and .//*[$block]]", $body)) as $el) {
        kona3epub_renameElement($el, 'div');
    }
}

/** 空のXHTML文書を作り、bodyを返す */
function kona3epub_newDocument($language, $title)
{
    $impl = new DOMImplementation();
    $doc = $impl->createDocument(KONA3_EPUB_XHTML_NS, 'html', $impl->createDocumentType('html'));
    $doc->encoding = 'UTF-8';
    $html = $doc->documentElement;
    $html->setAttribute('lang', $language);
    $html->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:lang', $language);
    $head = kona3epub_element($html, 'head');
    kona3epub_element($head, 'title')->appendChild($doc->createTextNode($title));
    kona3epub_element($head, 'link', ['rel' => 'stylesheet', 'type' => 'text/css', 'href' => 'style.css']);
    return kona3epub_element($html, 'body');
}

/** 表示用に空白をまとめたテキスト */
function kona3epub_plainText($node)
{
    return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $node->textContent));
}

/**
 * 1ページを章にする
 * @return array ['file','title','doc','ids','toc' => [[深さ, 見出し, id], ...]]
 */
function kona3epub_makeChapter(&$book, $page, $html)
{
    $chap = [
        'file' => $book['files'][$page],
        'private' => kona3db_isPagePrivate($page),
        'ids' => [],
        'toc' => [],
    ];
    // libxmlの文字コード判定に頼らないよう、ASCII以外は文字参照にして渡す
    $html = str_replace(["\r\n", "\r"], "\n", $html);
    $html = mb_encode_numericentity(mb_scrub($html, 'UTF-8'), [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
    $in = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $in->loadHTML('<!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    $body = kona3epub_newDocument($book['opts']['language'], basename($page));
    $doc = $body->ownerDocument;
    foreach (iterator_to_array($in->getElementsByTagName('body')) as $b) {
        kona3epub_copyChildren($book, $chap, $b, $body);
    }
    kona3epub_fixNesting($body);

    // 見出し → 目次
    $xp = new DOMXPath($doc);
    $xp->registerNamespace('x', KONA3_EPUB_XHTML_NS);
    $find = function () use ($xp, $body) {
        $res = [];
        foreach ($xp->query('.//x:h1|.//x:h2|.//x:h3|.//x:h4|.//x:h5|.//x:h6', $body) as $h) {
            if (kona3epub_plainText($h) !== '') {
                $res[] = $h;
            }
        }
        return $res;
    };
    $heads = $find();
    if (!$heads || $heads[0]->nodeName !== 'h1') {
        // 大見出しで始まらないページには、ページ名の見出しを付ける
        $h1 = $doc->createElementNS(KONA3_EPUB_XHTML_NS, 'h1');
        $h1->appendChild($doc->createTextNode(kona3epub_cleanText(basename($page))));
        $body->insertBefore($h1, $body->firstChild);
        $heads = $find();
    }
    $depth = 0;
    foreach ($heads as $i => $h) {
        $level = intval(substr($h->nodeName, 1));
        if ($level > $book['opts']['toc_depth']) {
            continue;
        }
        if (!$h->hasAttribute('id')) {
            // 本文にあるidと重ならない値を付ける (重なるとidが付かず、目次から移動できない)
            $no = $i + 1;
            while (isset($chap['ids']["k3-heading-$no"])) {
                $no++;
            }
            kona3epub_setId($chap, $h, "k3-heading-$no");
        }
        $depth = min($level, $depth + 1); // 見出しレベルの飛びを詰める
        $chap['toc'][] = [$depth, kona3epub_plainText($h), $h->getAttribute('id')];
    }
    $chap['title'] = kona3epub_plainText($heads[0]);
    $title = $doc->getElementsByTagName('title')->item(0);
    $title->nodeValue = '';
    $title->appendChild($doc->createTextNode($chap['title']));
    if ($book['opts']['break_h1']) {
        $body->setAttribute('class', 'break-h1');
    }
    $chap['doc'] = $doc;
    return $chap;
}

/** リンク先の見出しが本の中に無ければ、#以降を外す */
function kona3epub_fixFragments($chapters)
{
    $ids = [];
    foreach ($chapters as $chap) {
        $ids[$chap['file']] = $chap['ids'];
    }
    foreach ($chapters as $chap) {
        foreach ($chap['doc']->getElementsByTagName('a') as $a) {
            if (!preg_match('/^(c\d+\.xhtml)#(.*)$/', $a->getAttribute('href'), $m)) {
                continue;
            }
            if (!isset($ids[$m[1]][$m[2]])) {
                $a->setAttribute('href', $m[1]);
            }
        }
    }
}

// ---------------------------------------------------------------------------
// EPUBの各ファイル
// ---------------------------------------------------------------------------

/** 目次の項目の一覧 [[深さ, 見出し, リンク先], ...] を入れ子にする */
function kona3epub_tocTree($chapters)
{
    $root = ['children' => []];
    $stack = [&$root];
    foreach ($chapters as $chap) {
        foreach ($chap['toc'] as list($depth, $title, $id)) {
            array_splice($stack, $depth); // 親は $stack[$depth - 1]
            $parent = &$stack[$depth - 1];
            $parent['children'][] = ['title' => $title, 'href' => $chap['file'] . '#' . $id, 'children' => []];
            $stack[$depth] = &$parent['children'][count($parent['children']) - 1];
            unset($parent);
        }
    }
    return $root['children'];
}

function kona3epub_navList($nodes)
{
    $s = "<ol>\n";
    foreach ($nodes as $n) {
        $s .= '<li><a href="' . kona3epub_h($n['href']) . '">' . kona3epub_h($n['title']) . '</a>' .
            ($n['children'] ? "\n" . kona3epub_navList($n['children']) : '') . "</li>\n";
    }
    return $s . "</ol>\n";
}

function kona3epub_ncxPoints($nodes, &$no)
{
    $s = '';
    foreach ($nodes as $n) {
        $no++;
        $s .= "<navPoint id=\"np{$no}\" playOrder=\"{$no}\"><navLabel><text>" . kona3epub_h($n['title']) .
            '</text></navLabel><content src="' . kona3epub_h($n['href']) . '"/>' .
            kona3epub_ncxPoints($n['children'], $no) . "</navPoint>\n";
    }
    return $s;
}

function kona3epub_tocDepth($nodes)
{
    $d = 0;
    foreach ($nodes as $n) {
        $d = max($d, 1 + kona3epub_tocDepth($n['children']));
    }
    return $d;
}

function kona3epub_css($vertical)
{
    $css = $vertical
        ? "html { -epub-writing-mode: vertical-rl; -webkit-writing-mode: vertical-rl; writing-mode: vertical-rl; }\n"
        : '';
    return $css . <<<'CSS'
body { line-height: 1.7; }
h1, h2, h3, h4, h5, h6 { line-height: 1.4; page-break-after: avoid; break-after: avoid; }
h1 { font-size: 1.5em; }
h2 { font-size: 1.3em; }
h3 { font-size: 1.15em; }
.break-h1 h1 { page-break-before: always; break-before: page; }
img { max-width: 100%; max-height: 100%; }
pre { white-space: pre-wrap; word-wrap: break-word; padding: 0.5em; border: 1px solid #ccc; font-family: monospace; font-size: 0.85em; }
code { font-family: monospace; }
table { border-collapse: collapse; }
th, td { border: 1px solid #999; padding: 0.3em 0.5em; }
blockquote, .resmark { margin: 1em; padding: 0 1em; border: 0 solid #999; }
.memo { font-size: 0.85em; }
.cover { margin: 0; padding: 0; text-align: center; }
nav ol { list-style-type: none; }

CSS;
}

/** 同じWiki・同じ書名で作った本は同じIDになるUUID (更新版として扱えるように) */
function kona3epub_uuid($seed)
{
    $h = sha1('konawiki3-epub:' . $seed);
    return sprintf('%s-%s-5%s-%x%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 13, 3),
        (hexdec($h[16]) & 3) | 8, substr($h, 17, 3), substr($h, 20, 12));
}

/** nav.xhtml */
function kona3epub_navXhtml($opts, $tree)
{
    $lang = kona3epub_h($opts['language']);
    $title = (stripos($opts['language'], 'ja') === 0) ? '目次' : 'Contents';
    return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<!DOCTYPE html>\n" .
        "<html xmlns=\"" . KONA3_EPUB_XHTML_NS . "\" xmlns:epub=\"http://www.idpf.org/2007/ops\" lang=\"$lang\" xml:lang=\"$lang\">\n" .
        "<head><title>$title</title><link rel=\"stylesheet\" type=\"text/css\" href=\"style.css\"/></head>\n" .
        "<body><nav epub:type=\"toc\" id=\"toc\"><h1>$title</h1>\n" . kona3epub_navList($tree) . "</nav></body>\n</html>\n";
}

/** toc.ncx (EPUB 2 の端末用の目次) */
function kona3epub_ncx($opts, $uuid, $tree)
{
    $no = 0;
    return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n" .
        "<ncx xmlns=\"http://www.daisy.org/z3986/2005/ncx/\" version=\"2005-1\">\n<head>" .
        "<meta name=\"dtb:uid\" content=\"urn:uuid:$uuid\"/><meta name=\"dtb:depth\" content=\"" . kona3epub_tocDepth($tree) . '"/>' .
        "<meta name=\"dtb:totalPageCount\" content=\"0\"/><meta name=\"dtb:maxPageNumber\" content=\"0\"/></head>\n" .
        '<docTitle><text>' . kona3epub_h($opts['title']) . "</text></docTitle>\n<navMap>\n" .
        kona3epub_ncxPoints($tree, $no) . "</navMap>\n</ncx>\n";
}

/** content.opf */
function kona3epub_opf($opts, $uuid, $chapters, $images, $coverName)
{
    $meta = "<dc:identifier id=\"bookid\">urn:uuid:$uuid</dc:identifier>\n" .
        '<dc:title>' . kona3epub_h($opts['title']) . "</dc:title>\n" .
        '<dc:language>' . kona3epub_h($opts['language']) . "</dc:language>\n";
    if ($opts['author'] !== '') {
        $meta .= '<dc:creator>' . kona3epub_h($opts['author']) . "</dc:creator>\n";
    }
    if ($opts['publisher'] !== '') {
        $meta .= '<dc:publisher>' . kona3epub_h($opts['publisher']) . "</dc:publisher>\n";
    }
    $meta .= '<meta property="dcterms:modified">' . gmdate('Y-m-d\TH:i:s\Z') . "</meta>\n";

    $manifest = "<item id=\"nav\" href=\"nav.xhtml\" media-type=\"application/xhtml+xml\" properties=\"nav\"/>\n" .
        "<item id=\"ncx\" href=\"toc.ncx\" media-type=\"application/x-dtbncx+xml\"/>\n" .
        "<item id=\"css\" href=\"style.css\" media-type=\"text/css\"/>\n";
    $spine = '';
    if ($coverName !== '') {
        $meta .= "<meta name=\"cover\" content=\"cover-image\"/>\n";
        $manifest .= "<item id=\"cover-image\" href=\"$coverName\" media-type=\"{$opts['cover']['type']}\" properties=\"cover-image\"/>\n" .
            "<item id=\"cover\" href=\"cover.xhtml\" media-type=\"application/xhtml+xml\"/>\n";
        $spine .= "<itemref idref=\"cover\"/>\n";
    }
    if ($opts['toc_page']) {
        $spine .= "<itemref idref=\"nav\"/>\n";
    }
    foreach ($chapters as $i => $chap) {
        $manifest .= "<item id=\"chap$i\" href=\"{$chap['file']}\" media-type=\"application/xhtml+xml\"/>\n";
        $spine .= "<itemref idref=\"chap$i\"/>\n";
    }
    $n = 0;
    foreach ($images as $img) {
        $n++;
        $manifest .= "<item id=\"img$n\" href=\"{$img['name']}\" media-type=\"{$img['type']}\"/>\n";
    }
    $dir = ($opts['writing_mode'] === 'vertical') ? 'rtl' : 'ltr';
    return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n" .
        "<package xmlns=\"http://www.idpf.org/2007/opf\" version=\"3.0\" unique-identifier=\"bookid\">\n" .
        "<metadata xmlns:dc=\"http://purl.org/dc/elements/1.1/\">\n$meta</metadata>\n" .
        "<manifest>\n$manifest</manifest>\n" .
        "<spine toc=\"ncx\" page-progression-direction=\"$dir\">\n$spine</spine>\n</package>\n";
}

/** cover.xhtml */
function kona3epub_coverXhtml($opts, $coverName)
{
    $body = kona3epub_newDocument($opts['language'], $opts['title']);
    $body->setAttribute('class', 'cover');
    $div = kona3epub_element($body, 'div');
    kona3epub_element($div, 'img', ['src' => $coverName])->setAttribute('alt', $opts['title']);
    return $body->ownerDocument->saveXML();
}

/**
 * EPUBに入れるファイルの一覧を作る
 * @param array $opts kona3epub_parseOptions() の設定
 * @return array [ZIP内のパス => 内容]
 */
function kona3epub_makeFiles($opts)
{
    global $kona3conf;
    $book = ['opts' => $opts, 'files' => [], 'images' => []];
    foreach ($opts['pages'] as $i => $page) {
        $book['files'][$page] = sprintf('c%03d.xhtml', $i + 1);
    }
    $chapters = [];
    foreach ($opts['pages'] as $page) {
        $chapters[] = kona3epub_makeChapter($book, $page, kona3epub_renderPage($page));
    }
    kona3epub_fixFragments($chapters);

    $tree = kona3epub_tocTree($chapters);
    $index = isset($kona3conf['url.index']) ? $kona3conf['url.index'] : '';
    $uuid = kona3epub_uuid($index . '?' . $opts['title']);
    $coverName = '';
    if (!empty($opts['cover'])) {
        $exts = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif'];
        $coverName = 'images/cover.' . $exts[$opts['cover']['type']];
    }
    $files = [
        'META-INF/container.xml' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n" .
            "<container version=\"1.0\" xmlns=\"urn:oasis:names:tc:opendocument:xmlns:container\"><rootfiles>" .
            "<rootfile full-path=\"OEBPS/content.opf\" media-type=\"application/oebps-package+xml\"/>" .
            "</rootfiles></container>\n",
        'OEBPS/content.opf' => kona3epub_opf($opts, $uuid, $chapters, $book['images'], $coverName),
        'OEBPS/nav.xhtml' => kona3epub_navXhtml($opts, $tree),
        'OEBPS/toc.ncx' => kona3epub_ncx($opts, $uuid, $tree),
        'OEBPS/style.css' => kona3epub_css($opts['writing_mode'] === 'vertical'),
    ];
    if ($coverName !== '') {
        $files['OEBPS/cover.xhtml'] = kona3epub_coverXhtml($opts, $coverName);
        $files['OEBPS/' . $coverName] = $opts['cover']['data'];
    }
    foreach ($chapters as $chap) {
        $files['OEBPS/' . $chap['file']] = $chap['doc']->saveXML();
    }
    foreach ($book['images'] as $img) {
        $files['OEBPS/' . $img['name']] = $img['data'];
    }
    return $files;
}

/** EPUBファイルを $path に書き出す */
function kona3epub_write($opts, $path)
{
    $files = kona3epub_makeFiles($opts);
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new Kona3EpubException(lang('EPUB write error'));
    }
    // mimetype は先頭に無圧縮で置く決まり
    $ok = $zip->addFromString('mimetype', 'application/epub+zip') &&
        $zip->setCompressionName('mimetype', ZipArchive::CM_STORE);
    foreach ($files as $name => $data) {
        $ok = $ok && $zip->addFromString($name, $data);
    }
    if (!$zip->close() || !$ok) {
        throw new Kona3EpubException(lang('EPUB write error'));
    }
}
