<?php
require_once __DIR__ . '/test_common.inc.php';

// エスケープ関数の統一 (#428 R7 第1段階)
// kona3text2html は htmlentities、kona3htmlspecialchars は htmlspecialchars を使うため、
// 'é' のような非 ASCII 文字の出力が異なる (前者は '&eacute;'、後者は 'é' のまま)。
// 出力が違うので、この2つのラッパは統合しない。その違いをここで固定する。

// kona3htmlspecialchars の基本特性
test_eq(__LINE__, kona3htmlspecialchars('a"b<c>&'), 'a&quot;b&lt;c&gt;&amp;', '" < > & がエスケープされる');
test_eq(__LINE__, kona3htmlspecialchars("it's"), 'it&#039;s', "' もエスケープされる (ENT_QUOTES)");
test_eq(__LINE__, kona3htmlspecialchars(['a' => 1]), '{&quot;a&quot;:1}', '配列は JSON 文字列にしてからエスケープされる');
test_eq(__LINE__, kona3htmlspecialchars(42), '42', '数値は文字列になる');
test_eq(__LINE__, kona3htmlspecialchars(null), '', 'null は空文字列');

// 不正な UTF-8 列は空文字列にならず U+FFFD へ置換される (ENT_SUBSTITUTE)
test_eq(__LINE__, kona3htmlspecialchars("a\xC3\x28b"), "a\xEF\xBF\xBD(b", '不正な UTF-8 列は空文字列ではなく置換文字になる');
// フラグなし htmlspecialchars() との一致 (PHP 8.1 以降はフラグなしでも ENT_SUBSTITUTE 相当の挙動になる前提)
test_eq(__LINE__, kona3htmlspecialchars("a\xC3\x28b"), htmlspecialchars("a\xC3\x28b"), '不正な UTF-8 列でフラグなし htmlspecialchars() と一致する (PHP 8.1 以降)');

// kona3text2html との違い
test_eq(__LINE__, kona3htmlspecialchars('é'), 'é', 'kona3htmlspecialchars は UTF-8 の非 ASCII 文字をそのまま残す');
test_eq(__LINE__, kona3text2html('é'), '&eacute;', 'kona3text2html (htmlentities) は非 ASCII 文字を実体参照にする');
test_eq(__LINE__, kona3text2html('a"b<c>&'), kona3htmlspecialchars('a"b<c>&'), 'ASCII の特殊文字は両者とも同じ結果');

// kona3getSiteNavHTML のラベル/href のエスケープは site_shell.test.php (項目21) で検証済み。
// ここでは、ナビが GlobalBar に依存するため重複して検証しない。
