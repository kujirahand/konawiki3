<?php

/**
 * Section splitting for the section-by-section editing (issue #239).
 */

/**
 * Split format: the metadata mode wins over the file extension (same as show).
 *
 * @param string $file_ext 'txt' or 'md'
 * @param string $mode 'Markdown' / 'KonaNotation' / other
 * @return string 'txt' or 'md'
 */
function kona3edit_effective_ext($file_ext, $mode)
{
    if ($mode === 'Markdown') { return 'md'; }
    if ($mode === 'KonaNotation') { return 'txt'; }
    return $file_ext;
}

/**
 * Heading anchor id (without the leading 'h') of a heading.
 * Same calculation as the parser's heading anchor
 * (konawiki_parser_render_hx / kona3markdown_parser_render_hx).
 *
 * @param int $level heading level (1 or more)
 * @param string $title heading title
 * @return string hex crc32
 */
function kona3edit_section_anchor($level, $title)
{
    $s = '/';
    for ($j = 1; $j <= $level; $j++) {
        $s .= $title . '/';
    }
    return sprintf('%x', crc32($s));
}

/**
 * Split a page source into sections.
 * The 'text' of all sections concatenated equals the original $txt.
 *
 * @param string $txt page source
 * @param string $ext 'txt' (KonaNotation) or 'md' (Markdown)
 * @return array list of ['id', 'level', 'title', 'anchor', 'hash', 'text']
 */
function kona3edit_split_sections($txt, $ext)
{
    $is_md = (strtolower(ltrim($ext, '.')) === 'md');
    $marks = [
        '■' => 1, '□' => 1,
        '●' => 2, '○' => 2,
        '▲' => 3, '△' => 3,
        '▼' => 4, '▽' => 4,
    ];
    // lines with their line endings kept
    preg_match_all('/[^\n]*\n|[^\n]+$/', $txt, $m);
    $lines = $m[0];

    $sections = [];
    $cur = ['level' => 0, 'title' => '', 'text' => ''];
    $block_braces = 0; // number of braces opening a {{{ block (Kona), 0 when outside
    $fence_ch = '';    // fence character of an open fenced block (Markdown)
    $fence_len = 0;
    $in_comment = FALSE;
    foreach ($lines as $li => $line) {
        $level = 0;
        $title = '';
        if ($is_md) {
            if ($in_comment) {
                if (strpos($line, '-->') !== FALSE) {
                    $in_comment = FALSE;
                }
            } else if ($fence_ch !== '') {
                // closes only with the same char repeated at least as many times (review of #415)
                $t = trim($line);
                if (preg_match('/^' . preg_quote($fence_ch, '/') . '{' . $fence_len . ',}$/', $t)) {
                    $fence_ch = '';
                    $fence_len = 0;
                }
            } else if (preg_match('/^(`{3,}|~{3,}|:{3,})/', $line, $mm)) {
                $fence_ch = $mm[1][0];
                $fence_len = strlen($mm[1]);
            } else if (preg_match('/^[ \t]*<!--/', $line)) {
                if (strpos($line, '-->', strpos($line, '<!--') + 4) === FALSE) {
                    $in_comment = TRUE;
                }
            } else if ($li === 0 && preg_match('/^#freeze(?=[\s\(\);]|$)/', $line)) {
                // plugin, not a heading
            } else if (preg_match('/^(#+)(.*)$/s', $line, $mm)) {
                $level = strlen($mm[1]);
                $title = trim($mm[2]);
            } else if (preg_match('/^([■●▲])(.*)$/us', $line, $mm)) {
                $level = $marks[$mm[1]];
                $title = trim($mm[2]);
            }
        } else {
            if ($block_braces > 0) {
                // closes only with the same number of braces at the end of a line (review of #415)
                $trimmed = rtrim($line, "\r\n");
                if (preg_match('/\}{' . $block_braces . ',}$/', $trimmed)) {
                    $block_braces = 0;
                }
            } else if (preg_match('/^(\{{3,})/', $line, $mm)) {
                $n = strlen($mm[1]);
                if (strpos($line, str_repeat('}', $n), $n) === FALSE) {
                    $block_braces = $n;
                }
            } else if (preg_match('/^(\*+)(.*)$/s', $line, $mm)) {
                $level = strlen($mm[1]);
                $title = trim($mm[2]);
            } else if (preg_match('/^([■□●○▲△▼▽])(.*)$/us', $line, $mm)) {
                $level = $marks[$mm[1]];
                $title = trim($mm[2]);
            }
        }
        if ($level > 0) {
            if ($cur['text'] !== '') {
                $sections[] = $cur;
            }
            $cur = ['level' => $level, 'title' => $title, 'text' => ''];
        }
        $cur['text'] .= $line;
    }
    if ($cur['text'] !== '') {
        $sections[] = $cur;
    }
    $result = [];
    foreach ($sections as $i => $s) {
        $result[] = [
            'id' => $i,
            'level' => $s['level'],
            'title' => $s['title'],
            'anchor' => ($s['level'] > 0) ? kona3edit_section_anchor($s['level'], $s['title']) : '',
            'hash' => kona3getPageHash($s['text']),
            'text' => $s['text'],
        ];
    }
    return $result;
}

/**
 * Find the section to replace: the sections whose hash matches are candidates;
 * when several match, they are narrowed by the hashes of the neighbouring
 * sections ('' at the start / end of the page).
 *
 * @return int|FALSE index in $sections, or FALSE when it cannot be identified
 */
function kona3edit_find_section($sections, $id, $hash, $prev_hash, $next_hash)
{
    $found = [];
    foreach ($sections as $i => $s) {
        if (hash_equals($s['hash'], (string)$hash)) {
            $found[] = $i;
        }
    }
    if (count($found) === 0) {
        return FALSE;
    }
    if (count($found) === 1) {
        return $found[0];
    }
    $matched = [];
    foreach ($found as $i) {
        $p = isset($sections[$i - 1]) ? $sections[$i - 1]['hash'] : '';
        $n = isset($sections[$i + 1]) ? $sections[$i + 1]['hash'] : '';
        if (hash_equals($p, (string)$prev_hash) && hash_equals($n, (string)$next_hash)) {
            $matched[] = $i;
        }
    }
    return (count($matched) === 1) ? $matched[0] : FALSE;
}

/**
 * Build the whole text with the section $idx replaced by $new_text.
 */
function kona3edit_replace_section($sections, $idx, $new_text)
{
    $last = count($sections) - 1;
    if ($idx !== $last && $new_text !== '' && substr($new_text, -1) !== "\n") {
        $new_text .= "\n";
    }
    $out = '';
    foreach ($sections as $i => $s) {
        $out .= ($i === $idx) ? $new_text : $s['text'];
    }
    return $out;
}
