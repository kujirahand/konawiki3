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
 * 画像拡大表示用のCSS/JSを返す(1ページにつき最初の1回だけ出力)
 *
 * @return string
 */
function kona3plugins_ref_zoom_head() {
    global $kona3conf;
    $key = 'plugins.image.zoom.init';
    if (!empty($kona3conf[$key])) { return ''; }
    $kona3conf[$key] = 1;
    // ボタンのラベルをローカライズしてJSへ渡す
    $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    $label_download = json_encode(lang('Image Download'), $flags);
    $label_close = json_encode(lang('Image Close'), $flags);
    $html = <<<'EOS'
<style>
.kona3-image-zoom { cursor: zoom-in; }
#kona3-image-zoom-overlay {
    position: fixed; inset: 0; z-index: 10000;
    background: rgba(40, 40, 48, 0.78);
    display: flex; align-items: center; justify-content: center;
    animation: kona3-zoom-fade 0.2s ease-out;
}
#kona3-image-zoom-overlay .kona3-zoom-card {
    display: flex; flex-direction: column; gap: 10px;
    box-sizing: border-box; padding: 14px 16px;
    max-width: 92vw; max-height: 92vh;
    background: #fff; color: #222; border-radius: 18px;
    box-shadow: 0 12px 40px rgba(0, 0, 0, 0.35);
    animation: kona3-zoom-pop 0.2s ease-out;
}
@keyframes kona3-zoom-fade { from { opacity: 0; } to { opacity: 1; } }
@keyframes kona3-zoom-pop {
    from { opacity: 0; transform: scale(0.96); }
    to { opacity: 1; transform: scale(1); }
}
@media (prefers-reduced-motion: reduce) {
    #kona3-image-zoom-overlay, #kona3-image-zoom-overlay .kona3-zoom-card { animation: none; }
}
#kona3-image-zoom-overlay .kona3-zoom-header,
#kona3-image-zoom-overlay .kona3-zoom-footer {
    display: flex; align-items: center; gap: 10px; flex: 0 0 auto;
}
#kona3-image-zoom-overlay .kona3-zoom-title {
    flex: 1 1 auto; min-width: 0; font-size: 0.95em; font-weight: bold; color: #222;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
#kona3-image-zoom-overlay .kona3-zoom-body {
    flex: 1 1 auto; min-height: 0; display: flex; align-items: center; justify-content: center;
}
#kona3-image-zoom-overlay .kona3-zoom-body img {
    max-width: 100%; max-height: 70vh; min-height: 0;
    /* カードが max-height で縮んだ場合は、画像領域の高さにも連動させる */
    max-height: min(70vh, 100%);
    object-fit: contain; border-radius: 10px;
}
#kona3-image-zoom-overlay .kona3-zoom-caption {
    flex: 1 1 auto; min-width: 0; font-size: 0.9em; color: #444;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
#kona3-image-zoom-overlay .kona3-zoom-actions {
    margin-left: auto; display: flex; gap: 0.5em; flex: 0 0 auto;
}
#kona3-image-zoom-overlay .kona3-zoom-actions a,
#kona3-image-zoom-overlay .kona3-zoom-actions button.kona3-zoom-text {
    font-size: 0.9em; padding: 0.4em 0.9em; cursor: pointer; color: #222;
    background: #f1f1f4; border: 1px solid #ccc; border-radius: 8px;
    text-decoration: none; font-family: inherit;
}
#kona3-image-zoom-overlay .kona3-zoom-actions a:hover,
#kona3-image-zoom-overlay .kona3-zoom-actions button.kona3-zoom-text:hover {
    background: #e2e2e8;
}
#kona3-image-zoom-overlay .kona3-zoom-close {
    flex: 0 0 auto; display: flex; align-items: center; justify-content: center;
    width: 2em; height: 2em; padding: 0; box-sizing: border-box;
    cursor: pointer; color: #222; background: #f1f1f4;
    border: 1px solid #ccc; border-radius: 50%;
}
#kona3-image-zoom-overlay .kona3-zoom-close:hover { background: #e2e2e8; }
#kona3-image-zoom-overlay .kona3-zoom-close svg {
    width: 1em; height: 1em; stroke: currentColor;
}
</style>
<script>
(() => {
    let overlay = null;
    let lastTrigger = null; // 開くきっかけになったリンク。閉じたらフォーカスを戻す
    let prevOverflow = '';
    let zoomHistoryActive = false; // 自分が積んだ履歴が未消費
    let closingViaHistory = false; // history.back() 実行済みで popstate 待ち
    let fallbackTimer = null;
    const closeOverlay = () => {
        if (fallbackTimer) { clearTimeout(fallbackTimer); fallbackTimer = null; }
        if (overlay) {
            overlay.remove(); overlay = null;
            document.body.style.overflow = prevOverflow;
            if (lastTrigger && document.contains(lastTrigger)) {
                try { lastTrigger.focus({ preventScroll: true }); } catch (e) { /* 戻せなくてもよい */ }
            }
            lastTrigger = null;
        }
        document.removeEventListener('keydown', onKey);
        zoomHistoryActive = false;
        closingViaHistory = false;
    };
    // UI操作で閉じる入口。履歴を積んでいれば history.back() で消費し、popstate 側で閉じる
    const closeFromUI = () => {
        if (!overlay) { return; }
        if (!zoomHistoryActive) { closeOverlay(); return; }
        if (closingViaHistory) { return; }
        closingViaHistory = true;
        try { history.back(); } catch (e) { closeOverlay(); return; }
        // popstate が来ない環境への保険
        fallbackTimer = setTimeout(closeOverlay, 500);
    };
    const onKey = (e) => { if (e.key === 'Escape') { closeFromUI(); } };
    window.addEventListener('popstate', () => {
        if (overlay) { closeOverlay(); }
    });
    const fileName = (src) => {
        let name = '';
        let decoded = false; // searchParams 経由の値はデコード済みなので二重デコードしない
        try {
            const u = new URL(src, location.href);
            const f = u.searchParams.get('f');
            if (f) {
                name = f;
                decoded = true;
            } else {
                // index.php?dir/photo.jpg&data のようにクエリのキー自体が
                // ファイルパスの形式になっている場合も拾う
                for (const k of u.searchParams.keys()) {
                    if (k.indexOf('/') >= 0 || /\.(jpe?g|png|gif|ico|svg|webp)$/i.test(k)) { name = k; decoded = true; break; }
                }
                if (!name) { name = u.pathname; }
            }
        } catch (e) {
            name = src.split('#')[0].split('?')[0];
        }
        name = name.split('/').pop() || name;
        if (!decoded) {
            try { name = decodeURIComponent(name); } catch (e) { /* そのまま */ }
        }
        return name || src;
    };
    const findCaption = (a) => {
        // プラグイン出力の構造 (外側divの直下に .memo がある) に限定して拾い、
        // 祖先の内側にある無関係な .memo を誤って拾わないようにする
        let n = a.parentElement;
        for (let i = 0; i < 4 && n; i++, n = n.parentElement) {
            if (n.querySelectorAll('a.kona3-image-zoom').length > 1) { return ''; }
            for (const c of n.children) {
                if (c.classList && c.classList.contains('memo')) {
                    return (c.textContent || '').trim();
                }
            }
        }
        return '';
    };
    const mkClose = () => {
        const cl = document.createElement('button');
        cl.type = 'button';
        cl.className = 'kona3-zoom-close';
        cl.setAttribute('aria-label', __LABEL_CLOSE__);
        cl.title = __LABEL_CLOSE__;
        cl.innerHTML = '<svg viewBox="0 0 20 20" fill="none" stroke-width="2" stroke-linecap="round"><line x1="4" y1="4" x2="16" y2="16"/><line x1="16" y1="4" x2="4" y2="16"/></svg>';
        cl.addEventListener('click', closeFromUI);
        return cl;
    };
    const open = (src, caption, trigger) => {
        if (overlay) { return; }
        lastTrigger = trigger || null;
        overlay = document.createElement('div');
        overlay.id = 'kona3-image-zoom-overlay';
        const card = document.createElement('div');
        card.className = 'kona3-zoom-card';
        const header = document.createElement('div');
        header.className = 'kona3-zoom-header';
        const title = document.createElement('div');
        title.className = 'kona3-zoom-title';
        title.textContent = fileName(src);
        const closeBtn = mkClose();
        header.append(title, closeBtn);
        const body = document.createElement('div');
        body.className = 'kona3-zoom-body';
        const img = document.createElement('img');
        img.src = src;
        body.appendChild(img);
        const footer = document.createElement('div');
        footer.className = 'kona3-zoom-footer';
        if (caption) {
            const cap = document.createElement('div');
            cap.className = 'kona3-zoom-caption';
            cap.textContent = caption;
            footer.appendChild(cap);
        }
        const actions = document.createElement('div');
        actions.className = 'kona3-zoom-actions';
        const dl = document.createElement('a');
        dl.href = src;
        dl.download = '';
        dl.target = '_blank';
        dl.rel = 'noopener';
        dl.textContent = __LABEL_DOWNLOAD__;
        const cl2 = document.createElement('button');
        cl2.type = 'button';
        cl2.className = 'kona3-zoom-text';
        cl2.textContent = __LABEL_CLOSE__;
        cl2.addEventListener('click', closeFromUI);
        actions.append(dl, cl2);
        footer.appendChild(actions);
        card.append(header, body, footer);
        overlay.appendChild(card);
        // 背景クリックで閉じる(カード内は閉じない)
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) { closeFromUI(); }
        });
        // 下スワイプで閉じる
        let sx = 0, sy = 0;
        card.addEventListener('touchstart', (e) => {
            sx = e.touches[0].clientX; sy = e.touches[0].clientY;
        }, { passive: true });
        card.addEventListener('touchend', (e) => {
            const t = e.changedTouches[0];
            const dx = t.clientX - sx, dy = t.clientY - sy;
            if (dy >= 80 && Math.abs(dy) > Math.abs(dx)) { closeFromUI(); }
        }, { passive: true });
        prevOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        document.body.appendChild(overlay);
        document.addEventListener('keydown', onKey);
        // キーボード操作でも閉じられるよう、開いたら閉じるボタンへフォーカスする
        try { closeBtn.focus({ preventScroll: true }); } catch (e) { closeBtn.focus(); }
        // 戻るボタンで閉じられるよう履歴を1つ積む
        try {
            history.pushState({ kona3ImageZoom: true }, '', location.href);
            zoomHistoryActive = true;
        } catch (e) {
            zoomHistoryActive = false;
        }
    };
    document.addEventListener('click', (e) => {
        const a = e.target.closest && e.target.closest('a.kona3-image-zoom');
        if (!a) { return; }
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) { return; }
        e.preventDefault();
        open(a.href, findCaption(a), a);
    });
})();
</script>

EOS;
    return str_replace(
        ['__LABEL_DOWNLOAD__', '__LABEL_CLOSE__'],
        [$label_download, $label_close],
        $html
    );
}
