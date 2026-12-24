<?php
// サイトナビ関連の関数群。kona3lib.inc.php から切り出した (#428 R4)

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
