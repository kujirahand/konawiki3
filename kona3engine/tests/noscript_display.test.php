<?php
require_once __DIR__ . '/test_common.inc.php';

// issue #456: スクリプトを実行しないブラウザで文字サイズと行間の設定が上部に出てしまう問題の回帰テスト

$root = dirname(__DIR__);
$header_html = file_get_contents($root . '/template/parts_header.html');
$drawer_css = file_get_contents($root . '/resource/drawer.css');
$drawer_js = file_get_contents($root . '/resource/drawer.js');

// 1. parts_header.html の各 <dialog> に初期状態で hidden 属性が付いていること
//    (<dialog> 未対応ブラウザやテキストブラウザ、CSS無効環境でも露出しない)
foreach (['text_style_dialog', 'pagelist_dialog', 'cache_settings_dialog'] as $dlg_id) {
    $matched = preg_match('/<dialog\b[^>]*\bid="' . preg_quote($dlg_id, '/') . '"[^>]*\bhidden\b[^>]*>/', $header_html);
    test_eq(__LINE__, $matched, 1, "parts_header.html: <dialog id=\"{$dlg_id}\"> has hidden attribute (#456)");
}

// 2. parts_header.html に <noscript> があり、JS無効時に機能しないUI (#drawer_wrapper 等) を隠すこと
test_assert(__LINE__, strpos($header_html, '<noscript>') !== false, 'parts_header.html has <noscript> fallback (#456)');
$ns_ok = preg_match('/<noscript>\s*<style>([^<]*)<\/style>\s*<\/noscript>/', $header_html, $ns_m) === 1;
test_assert(__LINE__, $ns_ok, 'parts_header.html <noscript> contains <style> (#456)');
$ns_css = $ns_m[1] ?? '';
test_assert(__LINE__, strpos($ns_css, '#drawer_wrapper') !== false && strpos($ns_css, 'display:none') !== false,
    '<noscript> hides #drawer_wrapper (#456)');
test_assert(__LINE__, strpos($ns_css, '.kona3-section-toggle') !== false,
    '<noscript> hides .kona3-section-toggle (#456)');
test_assert(__LINE__, strpos($ns_css, '.kona3-pagelist-tools') !== false,
    '<noscript> hides .kona3-pagelist-tools (#456)');
test_assert(__LINE__, strpos($ns_css, '.kona3-masthead-inner') !== false,
    '<noscript> resets masthead right padding when hamburger is hidden (#456)');

// 3. drawer.css に閉じているダイアログを明示的に display: none にするルールと @media (scripting: none) があること
$drawer_nc = preg_replace('#/\*.*?\*/#s', '', $drawer_css);
test_eq(__LINE__, preg_match('/\.kona3-settings-dialog:not\(\[open\]\)\s*\{\s*display:\s*none\s*;\s*\}/', $drawer_nc), 1,
    'drawer.css explicitly hides closed .kona3-settings-dialog (#456)');
test_assert(__LINE__, preg_match('/@media\s*\(\s*scripting\s*:\s*none\s*\)/', $drawer_nc) === 1,
    'drawer.css has @media (scripting: none) rule (#456)');

// 4. drawer.js がダイアログ開閉時に hidden 属性を着脱し、close イベントでも hidden を戻すこと
test_assert(__LINE__, strpos($drawer_js, "removeAttribute('hidden')") !== false,
    'drawer.js removes hidden attribute when opening dialog (#456)');
test_assert(__LINE__, strpos($drawer_js, "setAttribute('hidden', '')") !== false,
    'drawer.js restores hidden attribute when closing dialog (#456)');
test_assert(__LINE__, strpos($drawer_js, "addEventListener('close'") !== false,
    'drawer.js restores hidden attribute on native dialog close event (#456)');

// 5. parts_header.html を実際に描画した HTML でも <dialog ... hidden> と <noscript> が出力されること
global $kona3conf;
$backup = $kona3conf;
$kona3conf['page'] = 'FrontPage';
$kona3conf['static_mode'] = false;
$kona3conf['edit_screen'] = false;
try {
    ob_start();
    kona3template('parts_header.html', ['page_title' => 'FrontPage']);
    $rendered = ob_get_clean();
} finally {
    $kona3conf = $backup;
}
test_eq(__LINE__, preg_match('/<dialog\b[^>]*\bid="text_style_dialog"[^>]*\bhidden\b/', $rendered), 1,
    'rendered parts_header has hidden text_style_dialog (#456)');
test_assert(__LINE__, strpos($rendered, '<noscript><style>') !== false,
    'rendered parts_header includes <noscript><style> (#456)');
