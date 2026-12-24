<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(__DIR__) . '/kona3parser_md.inc.php';

// #428 R5: 表組みセパレータ判定の一本化 (parse/render 共通関数) のフィクスチャ
// 期待挙動は変更前の実装で実測したもの

// align 指定 (左/中央/右)
$text = "| 名前 | 値 | 備考 |\n| :--- | :---: | ---: |\n| a | 1 | x |";
$html = kona3markdown_parser_convert($text, false);
test_assert(__LINE__, strpos($html, '<thead>') !== false, 'align: thead あり');
test_assert(__LINE__, strpos($html, "<th style='text-align:left;'>名前</th>") !== false, 'align: th left');
test_assert(__LINE__, strpos($html, "<th style='text-align:center;'>値</th>") !== false, 'align: th center');
test_assert(__LINE__, strpos($html, "<th style='text-align:right;'>備考</th>") !== false, 'align: th right');
test_assert(__LINE__, strpos($html, "<td style='text-align:center;'>1</td>") !== false, 'align: td center');
test_assert(__LINE__, strpos($html, "<td style='text-align:right;'>x</td>") !== false, 'align: td right');

// パイプなし表 (セパレータ必須、align は left)
$text = "名前 | 値\n--- | ---\na | 1";
$html = kona3markdown_parser_convert($text, false);
test_assert(__LINE__, strpos($html, '<thead>') !== false, 'nopipe: thead あり');
test_assert(__LINE__, strpos($html, "<th style='text-align:left;'>名前</th>") !== false, 'nopipe: th left');

// セパレータが2ダッシュ (セパレータにならずフォールバック)
$text = "| A | B |\n| -- | -- |\n| 1 | 2 |";
$html = kona3markdown_parser_convert($text, false);
test_assert(__LINE__, strpos($html, '<thead>') === false, 'badsep: thead なし');
test_assert(__LINE__, strpos($html, '<td>--</td>') !== false, 'badsep: -- の行もセルとして表示');

// セル数不一致 (フォールバック)
$text = "| A | B | C |\n| --- | --- |\n| 1 | 2 | 3 |";
$html = kona3markdown_parser_convert($text, false);
test_assert(__LINE__, strpos($html, '<thead>') === false, 'mismatch: thead なし');

// 区切りなし (フォールバック)
$text = "| A | B |\n| 1 | 2 |";
$html = kona3markdown_parser_convert($text, false);
test_assert(__LINE__, strpos($html, '<thead>') === false, 'simple: thead なし');
test_assert(__LINE__, strpos($html, '<tbody>') !== false, 'simple: tbody あり');

// 共通関数の単体テスト
test_eq(__LINE__, kona3markdown_parser_tableSeparatorAligns(['---', ':---:', '---:']), ['left', 'center', 'right'], 'aligns: left/center/right');
test_eq(__LINE__, kona3markdown_parser_tableSeparatorAligns([':---']), ['left'], 'aligns: :--- は left');
test_eq(__LINE__, kona3markdown_parser_tableSeparatorAligns(['---', 'xx']), null, 'aligns: 不正なセルがあれば null');
test_eq(__LINE__, kona3markdown_parser_tableSeparatorAligns([]), null, 'aligns: 空配列は null');
test_assert(__LINE__, kona3markdown_parser_isTableSeparatorRow('| --- | ---: |'), 'isSep: 有効なセパレータ行');
test_assert(__LINE__, !kona3markdown_parser_isTableSeparatorRow('| -- |'), 'isSep: 2ダッシュはセパレータではない');
