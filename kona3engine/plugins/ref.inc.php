<?php
/** 画像を表示するプラグイン
 * - [書式] #ref(image.png, w=400, h=300, 400x300, @https, *caption)
 * - [引数]
 * -- image.png ... 画像ファイル名
 * -- w=xxx ... 画像の幅を指定
 * -- h=xxx ... 画像の高さを指定
 * -- (num)x(num) ... (num)x(num)のサイズで表示
 * -- @link ... 画像をリンクする
 * -- *caption ... キャプションを指定
 * -- left/right ... その後の文章を左寄せ/右寄せする(#clearで解除)
 */
function kona3plugins_ref_execute($args) {
    return kona3plugins_ref_render($args, FALSE, 'ref');
}

/**
 * ref/image プラグイン共通の描画処理
 *
 * @param array<int, string> $args
 * @param bool $force_image 拡張子にかかわらず画像として描画する
 * @param string $plugin_name エラー表示に使うプラグイン名
 * @param bool $zoom クリックで画像を拡大表示する(@link 指定が無い場合のみ)
 * @return string
 */
function kona3plugins_ref_render($args, $force_image = FALSE, $plugin_name = 'ref', $zoom = FALSE) {
    global $kona3conf;
    $page = kona3getPage();
    // get args
    $size = " width='400px' "; // set default image size
    $caption = "";
    $link = "";
    $url = $rawurl = trim(array_shift($args));
    $float = "";
    while ($args) {
        $arg = array_shift($args);
        $arg = trim($arg);
        $c = substr($arg, 0, 1);
        if ($c == "*") {
            $caption = substr($arg, 1);
            continue;
        }
        if ($c == "@") {
            $link = substr($arg, 1);
            continue;
        }
        if ($arg == "left" || $arg == "right") {
            $float = "style = \"float:$arg; padding:0.5em;\"";
            continue;
        }
        // width x height
        if (preg_match("#(\d+)x(\d+)#", $arg, $m)) {
            $size = " width='{$m[1]}' height='{$m[2]}'";
            continue;
        }
        // width=xx or w=xx
        if (preg_match("#(width|w)\=(\d+)(px|\%)?#", $arg, $m)) {
            $size = " width='{$m[2]}{$m[3]}'";
            continue;
        }
        // height=xx or h=xx
        if (preg_match("#(height|h)\=(\d+)(px|\%)?#", $arg, $m)) {
            $size = " height='{$m[2]}{$m[3]}'";
            continue;
        }
    }
    // make link
    $caption = kona3htmlspecialchars($caption);
    $url_path = parse_url($rawurl, PHP_URL_PATH);
    if ($url_path === null || $url_path === false) {
        $url_path = $rawurl;
    }
    $ext = strtolower(pathinfo($url_path, PATHINFO_EXTENSION));
    // Is image? (パス側の拡張子か、クエリの f= の拡張子のどちらかで判定する)
    $image_type = kona3getConf("image_pattern", "(jpg|jpeg|png|gif|ico|svg|webp)");
    $pattern = "#^($image_type)$#";
    // image.php?f=xxx.png のように、クエリの f= に画像ファイル名がある場合も拡張子として扱う
    // ただし f= の拡張子が画像の場合だけ差し替える。無条件に上書きすると、
    // photo.jpg?f=doc.pdf のようにパス側が画像のURLまでリンク化されてしまうため、
    // 「パスとクエリのいずれかが画像なら画像とする」判定にする。
    $query = parse_url($rawurl, PHP_URL_QUERY);
    if ($query) {
        parse_str($query, $qs);
        if (isset($qs['f']) && is_string($qs['f'])) {
            $qext = strtolower(pathinfo($qs['f'], PATHINFO_EXTENSION));
            if ($qext !== '' && preg_match($pattern, $qext)) {
                $ext = $qext;
            }
        }
    }
    $url = kona3plugins_ref_external_url($rawurl);
    if ($url === '') {
        // file link
        $url2 = kona3plugins_ref_file_url($page, $rawurl);
        if ($url2 === '') {
            $url = kona3plugins_ref_error_url($rawurl);
            return "<div class='error'>#{$plugin_name}({$url})</div>";
        }
        $url = kona3htmlspecialchars($url2);
    }
    // Is image?
    if ($force_image || preg_match($pattern, $ext)) {
        // image
        $use_zoom = $zoom && ($link == '');
        if ($link != '') {
            $link_safe = kona3plugins_ref_external_url($link);
            $link = ($link_safe === '') ? $url : $link_safe;
        } else {
            $link = $url;
        }
        $caph = "<div class='memo'>".$caption."</div>";
        $div = "<div>";
        if ($float) { $div = "<div {$float}>"; }
        $a_attr = $use_zoom ? " class='kona3-image-zoom'" : "";
        $head = $use_zoom ? kona3plugins_ref_zoom_head() : "";
        $code = $head . $div.
            "<div><a href='$link'{$a_attr}><img src='$url' {$size}></a></div>".
            (($caption != "") ? $caph : "").
            "</div>";
    } else {
        // not image
        if ($caption == "") {
            $caption = kona3htmlspecialchars($rawurl);
        }
        $code = "<div><a href='$url'>🔗{$caption}</a></div>";
    }
    return $code;
}

function kona3plugins_ref_file_url($page, $url) {
    global $kona3conf;
    // Disallow up dir!! (1/2)
    $url = trim(str_replace('..', '', $url));

    // in attach_dir?
    $attach_path = isset($kona3conf["path.attach"]) ? $kona3conf["path.attach"] : '';
    $attach_url = isset($kona3conf["url.attach"]) ? $kona3conf["url.attach"] : '';
    if ($attach_path !== '' && $attach_url !== '') {
        $f = kona3path_join($attach_path, $url);
        if (file_exists($f)) { return kona3path_join($attach_url, $url); }
    }

    // check absolute file - Is this file in same directory?
    if (strpos($page, "/") !== FALSE) {
        $url2 = dirname($page) . "/" . urldecode($url);
        // Disallow up dir!! (2/2)
        $url2 = str_replace('..', '', $url2);
        $fullpath = KONA3_DIR_DATA . "/" . $url2;
        if (file_exists($fullpath)) {
            if (!kona3static_isStaticMode()) {
                $script = !empty($kona3conf['scriptname']) ? $kona3conf['scriptname'] : 'index.php';
                $url = $script . "?" . urlencode($url2) . "&data";
                return $url;
            }
            if (kona3static_isCopyable($url2)) {
                return kona3static_attachUrl($url2);
            }
        }
    }

    // in data_dir? (full path)
    $f = kona3path_join(KONA3_DIR_DATA, $url);
    if (file_exists($f)) {
        if (!kona3static_isStaticMode()) {
            $script = !empty($kona3conf['scriptname']) ? $kona3conf['scriptname'] : 'index.php';
            $file_url = $script . "?" . urlencode($url) . "&data";
            return $file_url;
        }
        if (kona3static_isCopyable($url)) {
            return kona3static_attachUrl($url);
        }
    }

    /*
    // default data
    $f = kona3getWikiFile($url, false);
    if (file_exists($f)) {
        $url = kona3getWikiUrl($url);
    }
    */
    return '';
}

function kona3plugins_ref_external_url($url) {
    $url = trim($url);
    $scheme = parse_url($url, PHP_URL_SCHEME);
    if ($scheme === null || $scheme === false) {
        return '';
    }
    $scheme = strtolower($scheme);
    if ($scheme !== 'http' && $scheme !== 'https') {
        return '';
    }
    return kona3htmlspecialchars($url);
}

function kona3plugins_ref_error_url($url) {
    $url = trim($url);
    $url = preg_replace('#^([a-zA-Z][a-zA-Z0-9+\-.]*)\s*:#', '$1_', $url);
    return kona3htmlspecialchars($url);
}

/**
 * 画像拡大表示用のCSS/JSを読み込ませる(1ページにつき最初の1回だけ)
 *
 * CSS/JS 本体は resource/image_zoom.css, resource/image_zoom.js にあり、
 * $kona3conf['css'] / $kona3conf['js'] へ登録してヘッダーから読み込む。
 * ボタンのラベルだけはローカライズが必要なため、window.KONA3_ZOOM_LABELS を
 * 設定する1行のインラインスクリプトを戻り値として返す。
 * 2回目以降は何も登録せず '' を返す。
 *
 * @return string ラベル設定用の <script> (2回目以降は '')
 */
function kona3plugins_ref_zoom_head() {
    global $kona3conf;
    $key = 'plugins.image.zoom.init';
    if (!empty($kona3conf[$key])) { return ''; }
    $kona3conf[$key] = 1;
    $kona3conf['css'][] = kona3getResourceURL('image_zoom.css', TRUE);
    $kona3conf['js'][] = kona3getResourceURL('image_zoom.js', TRUE);
    // ボタンのラベルをローカライズしてJSへ渡す
    $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    $label_download = json_encode(lang('Image Download'), $flags);
    $label_close = json_encode(lang('Image Close'), $flags);
    return '<script>window.KONA3_ZOOM_LABELS={"download":' . $label_download . ',"close":' . $label_close . '};</script>';
}
