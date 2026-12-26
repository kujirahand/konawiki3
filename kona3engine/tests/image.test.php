<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(__DIR__) . '/plugins/image.inc.php';

// --- #image plugin tests ---

$html = kona3plugins_image_execute([
    'https://example.com/image.php?id=123',
    '*caption',
]);
test_assert(__LINE__, strpos($html, "src='https://example.com/image.php?id=123'") !== false, '#image: URL without an image extension is rendered as an image');
test_assert(__LINE__, strpos($html, "<div class='memo'>caption</div>") !== false, '#image: caption is rendered');

$html = kona3plugins_image_execute([
    'javascript:alert(1)',
]);
test_assert(__LINE__, strpos($html, 'javascript:') === false, '#image: unsafe URL scheme is not output');
test_assert(__LINE__, strpos($html, '#image(javascript_alert') !== false, '#image: error uses the image plugin name');

// --- zoom (issue #245) ---
global $kona3conf;
unset($kona3conf['plugins.image.zoom.init']);
// 登録回数を数えやすくするため、このファイルの前段で登録された zoom 用
// リソースがあれば除いておく (#428 R9 で $kona3conf 登録方式に変更)
foreach (['css', 'js'] as $rk) {
    if (!empty($kona3conf[$rk])) {
        $kona3conf[$rk] = array_values(array_filter($kona3conf[$rk], function ($u) {
            return strpos($u, 'image_zoom.') === false;
        }));
    }
}

$html = kona3plugins_image_execute(['https://example.com/a.png']);
test_assert(__LINE__, strpos($html, "class='kona3-image-zoom'") !== false, '#image: image link has zoom class');
$zoom_css = file_get_contents(KONA3_DIR_ENGINE . '/resource/image_zoom.css');
$zoom_js = file_get_contents(KONA3_DIR_ENGINE . '/resource/image_zoom.js');
test_assert(__LINE__, strpos($zoom_css, 'kona3-image-zoom-overlay') !== false, '#image: zoom CSS has overlay style');
test_assert(__LINE__, strpos($zoom_js, 'kona3-image-zoom-overlay') !== false, '#image: zoom JS creates overlay');
test_assert(__LINE__, strpos($html, '__LABEL_') === false && strpos($zoom_js, '__LABEL_') === false, '#image: zoom labels are all replaced');
test_assert(__LINE__, strpos($zoom_css, 'kona3-zoom-card') !== false && strpos($zoom_js, 'kona3-zoom-card') !== false, '#image: zoom has card structure');
test_assert(__LINE__, strpos($zoom_js, 'history.pushState') !== false, '#image: zoom pushes history state');
test_assert(__LINE__, strpos($zoom_js, 'popstate') !== false, '#image: zoom handles popstate (back button)');
test_assert(__LINE__, strpos($zoom_js, 'kona3ImageZoom') !== false, '#image: zoom history state key');
test_assert(__LINE__, strpos($zoom_js, 'history.back();') !== false, '#image: zoom UI close consumes history via history.back');
test_assert(__LINE__, strpos($zoom_js, "document.body.style.overflow = 'hidden'") !== false, '#image: zoom locks body scroll while open');
test_assert(__LINE__, strpos($zoom_js, 'cap.textContent = caption') !== false, '#image: zoom caption is set via textContent');
test_assert(__LINE__, strpos($zoom_js, 'cap.innerHTML') === false, '#image: zoom caption is not set via innerHTML');
test_assert(__LINE__, strpos($zoom_js, 'title.textContent = fileName(src)') !== false, '#image: zoom title is set via textContent');
test_assert(__LINE__, strpos($zoom_js, "searchParams.get('f')") !== false, '#image: zoom file name resolves f= query parameter');
test_assert(__LINE__, strpos($zoom_js, 'touchend') !== false && strpos($zoom_js, 'dy >= 80 &&') !== false, '#image: zoom closes on downward swipe');
// 横長・縦長の画像が欠けないよう、画像は縦方向の flex アイテムとして残りの高さまで縮む
test_assert(__LINE__, preg_match('/\.kona3-zoom-body \{[^}]*min-height: 0;[^}]*flex-direction: column;/', $zoom_css) === 1, '#image: zoom body is a shrinkable column flexbox');
test_assert(__LINE__, preg_match('/\.kona3-zoom-body img \{[^}]*flex: 0 1 auto; min-height: 0;[^}]*object-fit: contain;/', $zoom_css) === 1, '#image: zoom image shrinks to fit the card body');
$css_url = kona3getResourceURL('image_zoom.css', TRUE);
$js_url = kona3getResourceURL('image_zoom.js', TRUE);
test_assert(__LINE__, in_array($css_url, $kona3conf['css'], true), '#image: zoom CSS is registered as a resource');
test_assert(__LINE__, in_array($js_url, $kona3conf['js'], true), '#image: zoom JS is registered as a resource');
test_assert(__LINE__, strpos($html, 'KONA3_ZOOM_LABELS') !== false, '#image: zoom labels are passed via KONA3_ZOOM_LABELS');
// JSは<head>で先に読み込まれるため、ラベルは読み込み時ではなく表示時に参照する(英語の既定値で固定されない)
test_assert(__LINE__, strpos($zoom_js, 'const getLabel = (key) =>') !== false && preg_match('/^ {4}const \w+ = window\.KONA3_ZOOM_LABELS/m', $zoom_js) === 0, '#image: zoom labels are read lazily');
$dl = lang('Image Download');
$cl = lang('Image Close');
test_assert(__LINE__, strpos($html, json_encode($dl, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) !== false, '#image: zoom has localized download button');
test_assert(__LINE__, strpos($html, json_encode($cl, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) !== false, '#image: zoom has localized close button');

// --- lang files have the image keys with emoji ---
foreach (['ja', 'en'] as $l) {
    $lang_data = [];
    include KONA3_DIR_ENGINE . "/lang/$l.inc.php";
    test_assert(__LINE__, !empty($lang_data['Image Download']) && !empty($lang_data['Image Close']), "lang/$l: image button labels exist");
    test_assert(__LINE__, strpos($lang_data['Image Download'], '⬇') !== false && strpos($lang_data['Image Close'], '❌') !== false, "lang/$l: image button labels have emoji");
}

$html = kona3plugins_image_execute(['https://example.com/b.png']);
test_assert(__LINE__, strpos($html, "class='kona3-image-zoom'") !== false, '#image: second image also zoomable');
test_assert(__LINE__, strpos($html, 'KONA3_ZOOM_LABELS') === false, '#image: zoom init is output only once');
test_assert(__LINE__, count(array_keys($kona3conf['js'], $js_url, true)) === 1, '#image: zoom JS is registered only once');

$html = kona3plugins_image_execute(['https://example.com/c.png', '@https://example.com/page']);
test_assert(__LINE__, strpos($html, "class='kona3-image-zoom'") === false, '#image: explicit @link disables zoom');
test_assert(__LINE__, strpos($html, "href='https://example.com/page'") !== false, '#image: explicit @link is kept');

$html = kona3plugins_ref_execute(['https://example.com/d.png']);
test_assert(__LINE__, strpos($html, 'kona3-image-zoom') === false, '#ref: no zoom');
