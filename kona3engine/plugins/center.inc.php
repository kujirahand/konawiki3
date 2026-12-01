<?php
/**
 * 中央寄せ
 * - [書式] {{{#center ... }}}
 * - [引数]
 * -- (本文) ... 中央寄せする内容 (Wiki記法で書く)
 * - KonaWiki2 の #center の移植。mildhome の会社案内ページなどで、
 *   画像などを中央に配置するために使う。
 * - [公開設定] 公開
 */

function kona3plugins_center_execute($args)
{
    if (!$args) {
        return '';
    }
    // ブロックプラグインでは本文が最後の引数に入る (#column と同じ流儀)
    $body = trim((string)array_pop($args));
    if ($body === '') {
        return '';
    }
    // ページの形式に合わせて本文を HTML に変換する (#column と同じ)
    $ext = kona3getConf('page_ext', '.' . kona3getConf('def_text_ext', 'md'));
    if ($ext === '.md') {
        $html = kona3show_markdown_convert($body);
    } else {
        $html = konawiki_parser_convert($body, FALSE);
    }
    return "<div style='text-align:center'>{$html}</div>";
}
