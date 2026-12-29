<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(__DIR__) . '/kona3section.inc.php';

// Test for the section split used by the section editing (issue #239)

$join = function ($secs) {
    return implode('', array_map(function ($s) { return $s['text']; }, $secs));
};

// --- Kona notation ---
$kona = "intro line\n* A\nbody a\n** A-1\nbody a1\n* B\nbody b\n";
$s = kona3edit_split_sections($kona, 'txt');
test_eq(__LINE__, count($s), 4, 'kona: preamble + 3 sections');
test_eq(__LINE__, $s[0]['level'], 0, 'kona: preamble level');
test_eq(__LINE__, $s[0]['title'], '', 'kona: preamble title');
test_eq(__LINE__, $s[0]['text'], "intro line\n", 'kona: preamble text');
test_eq(__LINE__, $s[1]['level'], 1, 'kona: level 1');
test_eq(__LINE__, $s[1]['title'], 'A', 'kona: title A');
test_eq(__LINE__, $s[2]['level'], 2, 'kona: level 2');
test_eq(__LINE__, $s[2]['title'], 'A-1', 'kona: title A-1');
test_eq(__LINE__, $s[3]['title'], 'B', 'kona: title B');
test_eq(__LINE__, $s[2]['text'], "** A-1\nbody a1\n", 'kona: section text');
test_eq(__LINE__, $join($s), $kona, 'kona: concat equals source');
foreach ($s as $i => $sec) {
    test_eq(__LINE__, $sec['id'], $i, "kona: id $i");
}

// no preamble
$s = kona3edit_split_sections("* A\nx\n* B\ny\n", 'txt');
test_eq(__LINE__, count($s), 2, 'kona: no preamble');
test_eq(__LINE__, $s[0]['level'], 1, 'kona: first is heading');

// mark headings, indented line
$mk = "■ Big\n●Mid\n▲ Small\n▼ Four\n * not heading\n";
$s = kona3edit_split_sections($mk, 'txt');
test_eq(__LINE__, count($s), 4, 'kona marks: 4 sections');
test_eq(__LINE__, $s[0]['level'], 1, 'kona marks: ■');
test_eq(__LINE__, $s[1]['level'], 2, 'kona marks: ●');
test_eq(__LINE__, $s[2]['level'], 3, 'kona marks: ▲');
test_eq(__LINE__, $s[3]['level'], 4, 'kona marks: ▼');
test_eq(__LINE__, $s[1]['title'], 'Mid', 'kona marks: title');
test_eq(__LINE__, $join($s), $mk, 'kona marks: concat');

// {{{ block
$blk = "* A\n{{{\n* not heading\n}}}\n* B\n{{{ one }}}\n* C\n";
$s = kona3edit_split_sections($blk, 'txt');
test_eq(__LINE__, count($s), 3, 'kona block: * in {{{ is not a heading');
test_eq(__LINE__, $s[0]['text'], "* A\n{{{\n* not heading\n}}}\n", 'kona block: text');
test_eq(__LINE__, $join($s), $blk, 'kona block: concat');

// CRLF
$crlf = "* A\r\nx\r\n* B\r\ny";
$s = kona3edit_split_sections($crlf, 'txt');
test_eq(__LINE__, count($s), 2, 'crlf: sections');
test_eq(__LINE__, $s[0]['title'], 'A', 'crlf: title trimmed');
test_eq(__LINE__, $join($s), $crlf, 'crlf: concat');

// empty
test_eq(__LINE__, kona3edit_split_sections('', 'txt'), [], 'empty text');

// --- Markdown ---
$md = "pre\n# H1\ntext\n## H2\ntext2\n```\n# in fence\n```\n# H1b\n#nospace\n";
$s = kona3edit_split_sections($md, 'md');
test_eq(__LINE__, count($s), 5, 'md: preamble + 4 sections (#nospace is a heading)');
test_eq(__LINE__, $s[0]['level'], 0, 'md: preamble');
test_eq(__LINE__, $s[1]['title'], 'H1', 'md: H1');
test_eq(__LINE__, $s[2]['level'], 2, 'md: H2');
test_eq(__LINE__, $s[2]['text'], "## H2\ntext2\n```\n# in fence\n```\n", 'md: fence kept in section');
test_eq(__LINE__, $s[3]['title'], 'H1b', 'md: H1b');
test_eq(__LINE__, $s[4]['title'], 'nospace', 'md: #nospace is a heading');
test_eq(__LINE__, $s[4]['level'], 1, 'md: #nospace level');
test_eq(__LINE__, $join($s), $md, 'md: concat');

// #freeze on the first line only
$s = kona3edit_split_sections("#freeze\n# A\n#freeze\n", 'md');
test_eq(__LINE__, count($s), 3, 'md freeze: first-line #freeze is a plugin');
test_eq(__LINE__, $s[0]['level'], 0, 'md freeze: preamble');
test_eq(__LINE__, $s[1]['title'], 'A', 'md freeze: A');
test_eq(__LINE__, $s[2]['title'], 'freeze', 'md freeze: later #freeze is a heading');
$s = kona3edit_split_sections("#freeze(x)\n# A\n", 'md');
test_eq(__LINE__, count($s), 2, 'md freeze: with args');
$s = kona3edit_split_sections("#freezer\n", 'md');
test_eq(__LINE__, $s[0]['level'], 1, 'md freeze: #freezer is a heading');

// ~~~ fence
$mdt = "# A\n~~~\n# no\n```\n# no2\n~~~\n# B\n";
$s = kona3edit_split_sections($mdt, 'md');
test_eq(__LINE__, count($s), 2, 'md tilde fence: 2 sections');
test_eq(__LINE__, $s[1]['title'], 'B', 'md tilde fence: B');
test_eq(__LINE__, $join($s), $mdt, 'md tilde fence: concat');

// ■●▲ in Markdown
$s = kona3edit_split_sections("■ a\n●b\n▲ c\n", 'md');
test_eq(__LINE__, count($s), 3, 'md marks: 3 sections');
test_eq(__LINE__, $s[0]['level'], 1, 'md marks: ■');
test_eq(__LINE__, $s[1]['level'], 2, 'md marks: ●');
test_eq(__LINE__, $s[2]['level'], 3, 'md marks: ▲');

// comment block
$mdc = "# A\n  <!--\n# no\n-->\n# B\n<!-- # one line -->\n# C\n";
$s = kona3edit_split_sections($mdc, 'md');
test_eq(__LINE__, count($s), 3, 'md comment: 3 sections');
test_eq(__LINE__, $s[1]['title'], 'B', 'md comment: B');
test_eq(__LINE__, $s[2]['title'], 'C', 'md comment: C');
test_eq(__LINE__, $join($s), $mdc, 'md comment: concat');

// --- hash ---
$s = kona3edit_split_sections("* A\nsame\n* B\nsame\n", 'txt');
foreach ($s as $sec) {
    test_eq(__LINE__, $sec['hash'], kona3getPageHash($sec['text']), 'hash matches text');
}
test_eq(__LINE__, $s[0]['hash'] !== $s[1]['hash'], true, 'different content, different hash');

// --- find / replace ---
$src = "* A\nx\n* B\ny\n* C\nz\n";
$s = kona3edit_split_sections($src, 'txt');
test_eq(__LINE__, kona3edit_find_section($s, 1, $s[1]['hash'], $s[0]['hash'], $s[2]['hash']), 1, 'find: by id');
test_eq(__LINE__, kona3edit_find_section($s, 0, $s[2]['hash'], $s[1]['hash'], ''), 2, 'find: by unique hash after shift');
test_eq(__LINE__, kona3edit_find_section($s, 1, kona3getPageHash('zzz'), '', ''), false, 'find: no match');

// duplicate sections [A, T, B, T, C]
$d = kona3edit_split_sections("* A\na\n* T\nt\n* B\nb\n* T\nt\n* C\nc\n", 'txt');
test_eq(__LINE__, kona3edit_find_section($d, 1, $d[1]['hash'], $d[0]['hash'], $d[2]['hash']), 1, 'find: first of duplicates');
test_eq(__LINE__, kona3edit_find_section($d, 3, $d[3]['hash'], $d[2]['hash'], $d[4]['hash']), 3, 'find: second of duplicates');
test_eq(__LINE__, kona3edit_find_section($d, 1, $d[1]['hash'], $d[4]['hash'], $d[0]['hash']), false, 'find: duplicates, wrong fingerprint');

// identical section inserted before the target: [P, T', T] cannot be told apart
$ins = kona3edit_split_sections("* P\np\n* T\nt\n* T\nt\n", 'txt');
test_eq(__LINE__, kona3edit_find_section($ins, 1, $ins[1]['hash'], $ins[0]['hash'], ''), false, 'find: inserted identical section is a conflict');

test_eq(__LINE__, kona3edit_replace_section($s, 1, "* B\nNEW"), "* A\nx\n* B\nNEW\n* C\nz\n", 'replace: newline added');
test_eq(__LINE__, kona3edit_replace_section($s, 2, "* C\nNEW"), "* A\nx\n* B\ny\n* C\nNEW", 'replace: last section as is');

// --- effective ext (metadata mode wins over the file extension) ---
test_eq(__LINE__, kona3edit_effective_ext('txt', 'Markdown'), 'md', 'effective_ext: txt + Markdown');
test_eq(__LINE__, kona3edit_effective_ext('md', 'KonaNotation'), 'txt', 'effective_ext: md + KonaNotation');
test_eq(__LINE__, kona3edit_effective_ext('txt', ''), 'txt', 'effective_ext: no mode (txt)');
test_eq(__LINE__, kona3edit_effective_ext('md', 'Other'), 'md', 'effective_ext: other mode (md)');

// --- kona3lock_save_checked ---
$lock_f = tempnam(sys_get_temp_dir(), 'kona3sec');
file_put_contents($lock_f, 'old');
test_eq(__LINE__, kona3lock_save_checked($lock_f, 'new', kona3getPageHash('old')), true, 'save_checked: matching hash saves');
test_eq(__LINE__, file_get_contents($lock_f), 'new', 'save_checked: content replaced');
test_eq(__LINE__, kona3lock_save_checked($lock_f, 'newer', kona3getPageHash('old')), 'conflict', 'save_checked: stale hash conflicts');
test_eq(__LINE__, file_get_contents($lock_f), 'new', 'save_checked: content unchanged on conflict');
unlink($lock_f);
$lock_f = sys_get_temp_dir() . '/kona3sec_new_' . getmypid() . '.txt';
@unlink($lock_f);
test_eq(__LINE__, kona3lock_save_checked($lock_f, 'created', kona3getPageHash('')), true, 'save_checked: new file with empty hash');
test_eq(__LINE__, file_get_contents($lock_f), 'created', 'save_checked: new file content');
unlink($lock_f);

// --- Kona: a {{{ block closes only with the same number of braces ---
$kb = "* A\n{{{{\n* no\n}}}\n* no2\n}}}}\n* B\n";
$s = kona3edit_split_sections($kb, 'txt');
test_eq(__LINE__, count($s), 2, 'kona braces: 2 sections');
test_eq(__LINE__, $s[0]['title'], 'A', 'kona braces: A');
test_eq(__LINE__, $s[1]['title'], 'B', 'kona braces: B');
test_eq(__LINE__, $s[0]['text'], "* A\n{{{{\n* no\n}}}\n* no2\n}}}}\n", 'kona braces: A holds the whole block');
test_eq(__LINE__, $join($s), $kb, 'kona braces: concat');

// --- Markdown fences follow the real parser ---
$s = kona3edit_split_sections("# A\n:::\n# no\n:::\n# B\n", 'md');
test_eq(__LINE__, count($s), 2, 'md ::: fence: 2 sections');
$s = kona3edit_split_sections("# A\n```\n# no\n  ```\n# B\n", 'md');
test_eq(__LINE__, count($s), 2, 'md indented closing fence: 2 sections');
$s = kona3edit_split_sections("# A\n````\n# no\n```\n# no2\n````\n# B\n", 'md');
test_eq(__LINE__, count($s), 2, 'md 4-char fence is not closed by 3: 2 sections');
test_eq(__LINE__, $s[1]['title'], 'B', 'md 4-char fence: B found');

// --- heading anchor (same calculation as the parser) ---
test_eq(__LINE__, kona3edit_section_anchor(1, 'A'), sprintf('%x', crc32('/A/')), 'anchor: level 1');
test_eq(__LINE__, kona3edit_section_anchor(2, 'A'), sprintf('%x', crc32('/A/A/')), 'anchor: level 2');
$s = kona3edit_split_sections("pre\n* A\nx\n", 'txt');
test_eq(__LINE__, $s[0]['anchor'], '', 'anchor: preamble is empty');
test_eq(__LINE__, $s[1]['anchor'], sprintf('%x', crc32('/A/')), 'anchor: section A');

// the anchors match the ids the real parsers render, in order
$anchor_ids = function ($html) {
    preg_match_all("/<a id='(h[0-9a-f]+)'[^>]*class='anchor_super'/", $html, $mm);
    return $mm[1];
};
$anchor_secs = function ($src, $ext) {
    $ids = [];
    foreach (kona3edit_split_sections($src, $ext) as $sec) {
        if ($sec['level'] > 0) { $ids[] = 'h' . $sec['anchor']; }
    }
    return $ids;
};
if (!function_exists('konawiki_parser_convert')) {
    require_once dirname(__DIR__) . '/kona3parser.inc.php';
}
if (!function_exists('kona3markdown_parser_convert')) {
    require_once dirname(__DIR__) . '/kona3parser_md.inc.php';
}
$kona_src = "intro\n* Alpha\nbody\n** Beta\nbody\n* Alpha\n■ Mark\n●Sub\n";
$kona_ids = $anchor_ids(konawiki_parser_convert($kona_src));
test_eq(__LINE__, count($kona_ids), 5, 'anchor kona: 5 headings rendered');
test_eq(__LINE__, $kona_ids, $anchor_secs($kona_src, 'txt'), 'anchor kona: matches the parser');
$md_src = "intro\n# Alpha\nbody\n## Beta\nbody\n# Alpha\n### Gamma\n";
$md_ids = $anchor_ids(kona3markdown_parser_convert($md_src));
test_eq(__LINE__, count($md_ids), 4, 'anchor md: 4 headings rendered');
test_eq(__LINE__, $md_ids, $anchor_secs($md_src, 'md'), 'anchor md: matches the parser');

// --- show_section.js is loaded in <head>: it must wait for DOMContentLoaded ---
$sec_js_path = dirname(__DIR__) . '/resource/show_section.js';
$sec_js_test_path = __DIR__ . '/js/show_section.test.js';
test_assert(__LINE__, strpos((string) file_get_contents($sec_js_path), 'DOMContentLoaded') !== false, 'show_section.js: waits for DOMContentLoaded');
$sec_js_src = (string) file_get_contents($sec_js_path);
test_assert(__LINE__, strpos($sec_js_src, 'kona3-secedit-backdrop') !== false, 'show_section.js: uses the overlay backdrop');

// --- overlay CSS ---
$sec_css = (string) file_get_contents(dirname(__DIR__) . '/resource/kona3def.css');
test_assert(__LINE__, strpos($sec_css, '.kona3-secedit-backdrop') !== false, 'css: backdrop is defined');
test_assert(__LINE__, strpos($sec_css, 'position: fixed') !== false, 'css: position: fixed');
$sec_media = strpos($sec_css, '@media (max-width: 640px)');
test_assert(__LINE__, $sec_media !== false && strpos($sec_css, '.kona3-secedit-box', $sec_media) !== false, 'css: mobile rule for the box');
$sec_css_start = strpos($sec_css, '/* section edit');
$sec_css_part = $sec_css_start === false ? '' : substr($sec_css, $sec_css_start);
test_assert(__LINE__, $sec_css_part !== '' && strpos($sec_css_part, 'width: 100vw') === false, 'css: no width: 100vw in the section edit part');
test_assert(__LINE__, strpos($sec_js_src, 'kona3-secedit-cancel') !== false, 'show_section.js: has the cancel button');
test_assert(__LINE__, strpos($sec_js_src, 'sessionStorage') !== false, 'show_section.js: keeps the mode in sessionStorage');
test_assert(__LINE__, strpos($sec_js_src, 'kona3-secedit-modebar') !== false, 'show_section.js: has the mode bar');
test_assert(__LINE__, strpos($sec_js_src, 'kona3-secedit-off') !== false, 'show_section.js: has the off button');
test_assert(__LINE__, strpos($sec_css, '.kona3-secedit-modebar') !== false, 'css: mode bar is defined');
$show_template = (string) file_get_contents(dirname(__DIR__) . '/template/show.html');
test_assert(__LINE__, strpos($show_template, 'data-off-label') !== false, 'show.html: has data-off-label');
test_assert(__LINE__, preg_match('/\$edit_button_html \| raw \}\}\s*\{\{ if \$section_edit \}\}\s*<button [^>]*kona3-section-toggle/', $show_template) === 1, 'show.html: direct section edit button follows the edit form');
$show_action = (string) file_get_contents(dirname(__DIR__) . '/action/show.inc.php');
foreach (['edit_linenum.js', 'edit_search_core.js'] as $dependency) {
    test_assert(__LINE__, strpos($show_action, $dependency) < strpos($show_action, 'show_section.js') && strpos($show_action, $dependency) !== false, "show: loads {$dependency} before show_section.js");
}
$node = trim((string) shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
    $cout = [];
    $ccode = 0;
    exec(escapeshellarg($node) . ' --check ' . escapeshellarg($sec_js_path) . ' 2>&1', $cout, $ccode);
    test_assert(__LINE__, $ccode === 0, 'show_section.js: syntactically valid JS');
    $out = [];
    $code = 0;
    exec(escapeshellarg($node) . ' ' . escapeshellarg($sec_js_test_path) . ' 2>&1', $out, $code);
    test_assert(__LINE__, $code === 0, 'show_section.js: node tests pass: ' . implode(' ', array_slice($out, -2)));
} else {
    echo "# section_edit: node not found, show_section.js tests skipped\n";
}
