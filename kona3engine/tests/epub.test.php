<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(__DIR__) . '/kona3epub.inc.php';

// EPUB出力 (#459)

global $kona3conf;
$epub_saved_conf = $kona3conf;
$epub_saved_session = isset($_SESSION) ? $_SESSION : null;
$kona3conf['url.index'] = 'http://localhost/index.php';
$kona3conf['scriptname'] = 'index.php';
$kona3conf['enc_pagename'] = false;

$epub_dir = KONA3_DIR_DATA . '/kona3_epubtest';
@mkdir($epub_dir . '/book', 0777, true);
$epub_png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
file_put_contents($epub_dir . '/a.png', $epub_png);
file_put_contents($epub_dir . '/fake.png', 'not an image');
file_put_contents($epub_dir . '/book.txt',
    "■親の章\n本文 & <記号>\n#ref(a.png,w=200)\n#ref(a.png,w=100)\n#ref(fake.png)\n" .
    "[[次の章:kona3_epubtest/book/ch1]] [[未収録:kona3_epubtest/other]] [[外部:https://example.com/?a=1&b=2]]\n" .
    "●節A\n▲項A1\n●節B\n・1\n・・1-1\n・2\n#iflogin(ログイン限定の文)\n{{{\n<b>code</b> \x01\n}}}\n#include(kona3_epubtest/secret)\n");
file_put_contents($epub_dir . '/book/ch1.md',
    "## 二番目から始まる\n\n| A | B |\n|---|---:|\n| 1 | 2 |\n\n![外部画像](https://example.com/x.png)\n\n[戻る](kona3_epubtest/book)\n\n```\na < b\n```\n");
file_put_contents($epub_dir . '/book/ch10.md', "# 十\n\nok\n");
file_put_contents($epub_dir . '/book/ch2.md', "# 二\n\nok\n");
file_put_contents($epub_dir . '/book/hidden.md', "# 非公開\n\nhidden\n");
file_put_contents($epub_dir . '/secret.txt', "■秘密\n秘密の本文\n");
kona3db_setPagePrivate('kona3_epubtest/book/hidden', true);
kona3db_setPagePrivate('kona3_epubtest/secret', true);
kona3getAllPages(false, true);

// --- 設定の検証 ---
$input = ['title' => " 本の\n題名 ", 'author' => '著者', 'language' => 'ja', 'toc_depth' => '9',
    'writing_mode' => 'vertical', 'toc_page' => 'yes', 'pages' => "kona3_epubtest/book\r\n\r\nkona3_epubtest/book/ch1\r\nkona3_epubtest/book\r\n"];
list($opts, $errors) = kona3epub_parseOptions($input);
test_eq(__LINE__, $errors, [], 'epub: 正しい入力ではエラーなし');
test_eq(__LINE__, $opts['title'], '本の 題名', 'epub: 書名の空白をまとめる');
test_eq(__LINE__, $opts['pages'], ['kona3_epubtest/book', 'kona3_epubtest/book/ch1'], 'epub: 収録ページは順序を保ち、重複と空行を除く');
test_eq(__LINE__, $opts['toc_depth'], 3, 'epub: 目次の深さは1〜3');
test_eq(__LINE__, $opts['keep_links'], false, 'epub: 未チェックは無効');
list(, $errors) = kona3epub_parseOptions(['title' => '', 'language' => '"><x', 'pages' => "kona3_epubtest/none\n../private/x\n.meta/x"]);
test_eq(__LINE__, count($errors), 5, 'epub: 書名なし・不正な言語・存在しないページ・不正なページ名はエラー');
list(, $errors) = kona3epub_parseOptions(['title' => ['a'], 'language' => 'ja', 'pages' => ['b']]);
test_eq(__LINE__, count($errors), 2, 'epub: 配列で送られた値は空として扱う');


// --- 初期値 ---
$kona3conf['wiki_title'] = '技術書Wiki';
$def = kona3epub_defaultOptions();
test_eq(__LINE__, $def['title'], '技術書Wiki', 'epub: 書名の初期値はWikiのタイトル');
test_eq(__LINE__, $def['patterns'], '*', 'epub: 収録ページの初期値は全ページ');

// --- 収録ページの指定と並び順 ---
foreach (['ch1', 'ch2', 'ch3', 'ch10'] as $d) {
    mkdir("$epub_dir/$d");
}
$epub_ch = ['ch10/1-hoge', 'ch3/1-hoge', 'ch2/1-hoge', 'ch1/10-last', 'ch1/2-fuga', 'ch1/1-hoge', 'ch1'];
foreach ($epub_ch as $n) {
    file_put_contents("$epub_dir/$n.md", "# title $n\n\nbody\n");
}
file_put_contents("$epub_dir/ch1/3-alias.md", "!!alias(kona3_epubtest/ch1)\n");
// 実データのディレクトリで実行されても既存のページに触れないよう、テスト用のトップページに切り替える
$kona3conf['FrontPage'] = 'kona3_epubtest/z-front';
file_put_contents("$epub_dir/z-front.md", "# front\n");
kona3getAllPages(false, true);
$order = ['kona3_epubtest/ch1', 'kona3_epubtest/ch1/1-hoge', 'kona3_epubtest/ch1/2-fuga', 'kona3_epubtest/ch1/10-last',
    'kona3_epubtest/ch2/1-hoge', 'kona3_epubtest/ch3/1-hoge', 'kona3_epubtest/ch10/1-hoge'];
test_eq(__LINE__, kona3epub_expandPages('kona3_epubtest/ch*'), [$order, []], 'epub: ワイルドカードは章・節の番号順になり、転送ページを除く');
test_eq(__LINE__, kona3epub_expandPages('/^kona3_epubtest/ch\d+/'), [$order, []], 'epub: 正規表現では / をそのまま書ける');
test_eq(__LINE__, kona3epub_expandPages('/CH2//i')[0], ['kona3_epubtest/ch2/1-hoge'], 'epub: 正規表現のiフラグ');
test_eq(__LINE__, kona3epub_expandPages('kona3_epubtest/ch?/1-*.md')[0],
    ['kona3_epubtest/ch1/1-hoge', 'kona3_epubtest/ch2/1-hoge', 'kona3_epubtest/ch3/1-hoge'], 'epub: ? は1文字。拡張子を付けてもよい');
test_eq(__LINE__, kona3epub_expandPages("kona3_epubtest/ch3/1-hoge.md\nkona3_epubtest/ch*\n!kona3_epubtest/ch1*")[0],
    ['kona3_epubtest/ch3/1-hoge', 'kona3_epubtest/ch2/1-hoge'], 'epub: 行の順に並べ、重複を除き、!の行を除外する');
list($all, $errors) = kona3epub_expandPages('*');
test_eq(__LINE__, $errors, [], 'epub: * で全ページ');
test_eq(__LINE__, $all[0], 'kona3_epubtest/z-front', 'epub: FrontPage が先頭');
test_assert(__LINE__, !array_diff($order, $all), 'epub: * に全ての階層が含まれる');
test_assert(__LINE__, !in_array('kona3_epubtest/book/hidden', $all, true) && !in_array('kona3_epubtest/secret', $all, true), 'epub: * に非公開ページを含まない');
test_eq(__LINE__, kona3epub_expandPages('kona3_epubtest/secret')[0], ['kona3_epubtest/secret'], 'epub: 名前で指定した非公開ページは収録する');
test_eq(__LINE__, count(kona3epub_expandPages("/(/\nnone*\nnone")[1]), 3, 'epub: 誤った正規表現と、見つからない指定はエラー');
test_eq(__LINE__, kona3epub_expandPages('!x')[1], [lang('EPUB pages required')], 'epub: 除外だけの指定はエラー');
test_assert(__LINE__, kona3epub_comparePages('a/02', 'a/10') < 0 && kona3epub_comparePages('a/010', 'a/2') > 0, 'epub: 0埋めの番号も数値順');

// 章の境目をまたいでも、指定の順にページがつながる
list($opts, ) = kona3epub_parseOptions(['title' => 't', 'language' => 'ja', 'pages' => 'kona3_epubtest/ch*', 'toc_page' => 'yes', 'toc_depth' => '1']);
$files = kona3epub_makeFiles($opts);
preg_match_all('/<itemref idref="(\w+)"/', $files['OEBPS/content.opf'], $m);
test_eq(__LINE__, $m[1], ['nav', 'chap0', 'chap1', 'chap2', 'chap3', 'chap4', 'chap5', 'chap6'], 'epub: 読む順序 (spine)');
$titles = array_map(function ($p) { return 'title ' . substr($p, strlen('kona3_epubtest/')); }, $order);
foreach ($titles as $i => $t) {
    test_assert(__LINE__, strpos($files[sprintf('OEBPS/c%03d.xhtml', $i + 1)], ">$t</h1>") !== false, "epub: " . ($i + 1) . "番目は $t");
}
preg_match_all('/<a href="[^"]*">([^<]*)</', $files['OEBPS/nav.xhtml'], $m);
test_eq(__LINE__, $m[1], $titles, 'epub: 目次も同じ順になる');
foreach (array_merge($epub_ch, ['ch1/3-alias']) as $n) {
    unlink("$epub_dir/$n.md");
}
foreach (['ch1', 'ch2', 'ch3', 'ch10'] as $d) {
    rmdir("$epub_dir/$d");
}
unlink("$epub_dir/z-front.md");
$kona3conf['FrontPage'] = isset($epub_saved_conf['FrontPage']) ? $epub_saved_conf['FrontPage'] : 'FrontPage';
kona3getAllPages(false, true);
list($opts, ) = kona3epub_parseOptions($input);

test_eq(__LINE__, kona3epub_fileName('a/b:"c"'), 'a_b_c_', 'epub: ファイル名に使えない文字を置き換える');
test_eq(__LINE__, kona3epub_fileName('..'), 'book', 'epub: ファイル名が空なら book');
test_eq(__LINE__, kona3epub_coverType($epub_png), 'image/png', 'epub: PNGは表紙にできる');
test_eq(__LINE__, kona3epub_coverType('<svg/>'), false, 'epub: 画像以外は表紙にできない');

// --- 生成 (ログイン中に実行しても、閲覧者として描画する) ---
$_SESSION[KONA3_SESSKEY_LOGIN] = ['name' => 'u', 'user' => 'u', 'perm' => 'admin', 'time' => time()];
$opts['cover'] = ['data' => $epub_png, 'type' => 'image/png'];
$files = kona3epub_makeFiles($opts);
test_assert(__LINE__, kona3isLogin(), 'epub: 生成後にログイン状態が戻る');
foreach ($files as $name => $data) {
    if (preg_match('/\.(xhtml|opf|ncx|xml)$/', $name)) {
        $dom = new DOMDocument();
        test_assert(__LINE__, @$dom->loadXML($data), "epub: {$name} は整形式のXML");
    }
}
$c1 = $files['OEBPS/c001.xhtml'];
$c2 = $files['OEBPS/c002.xhtml'];
test_assert(__LINE__, strpos($c1, '本文 &amp; &lt;記号&gt;') !== false, 'epub: 本文が含まれる');
test_assert(__LINE__, strpos($c1, 'ログイン限定') === false, 'epub: #iflogin の内容は含まない');
test_assert(__LINE__, strpos($c1, '秘密の本文') === false, 'epub: 取り込み先の非公開ページは含まない');
test_eq(__LINE__, substr_count($c1, '<img src="images/img001.png"'), 2, 'epub: 同じ画像は1ファイルにまとめる');
test_assert(__LINE__, strpos($c1, 'width: 200px') !== false, 'epub: 画像の幅はCSSにする');
test_eq(__LINE__, $files['OEBPS/images/img001.png'], $epub_png, 'epub: 画像が取り込まれる');
test_assert(__LINE__, strpos($c1, '[fake.png]') !== false, 'epub: 画像でないファイルは取り込まない');
test_assert(__LINE__, strpos($c1, '<a href="c002.xhtml">') !== false, 'epub: 収録ページへのリンクは本の中を指す');
test_assert(__LINE__, strpos($c2, '<a href="c001.xhtml">') !== false, 'epub: Markdownのリンクも本の中を指す');
test_assert(__LINE__, strpos($c1, '未収録') !== false && strpos($c1, 'localhost') === false, 'epub: 未収録ページへのリンクは外れる');
test_assert(__LINE__, strpos($c1, 'href="https://example.com/?a=1&amp;b=2"') !== false, 'epub: 外部リンクは残る');
test_assert(__LINE__, strpos($c1, 'anchor_super') === false, 'epub: 見出しの*リンクは出さない');
test_assert(__LINE__, strpos($c1, "\x01") === false, 'epub: XMLに書けない制御文字を除く');
test_assert(__LINE__, strpos($c2, '<h1') !== false && strpos($c2, '>ch1</h1>') !== false, 'epub: 大見出しが無ければページ名を見出しにする');
test_assert(__LINE__, strpos($c2, '<img') === false && strpos($c2, '>外部画像</a>') !== false ||
    strpos($c2, '>https://example.com/x.png</a>') !== false, 'epub: 外部画像はリンクにする');

// 目次: 見出しの入れ子
$nav = preg_replace('/ href="[^"]*"|\n/', '', $files['OEBPS/nav.xhtml']);
test_assert(__LINE__, strpos($nav, '<li><a>親の章</a><ol><li><a>節A</a><ol><li><a>項A1</a></li></ol></li><li><a>節B</a></li></ol></li><li><a>ch1</a><ol>') !== false,
    'epub: 目次が見出しの階層どおりになる');
preg_match_all('/href="(c\d+\.xhtml)#([^"]+)"/', $files['OEBPS/nav.xhtml'], $m, PREG_SET_ORDER);
$ok = count($m) > 0;
foreach ($m as $mm) {
    $ok = $ok && strpos($files['OEBPS/' . $mm[1]], 'id="' . $mm[2] . '"') !== false;
}
test_assert(__LINE__, $ok, 'epub: 目次のリンク先が全て存在する');

$opf = $files['OEBPS/content.opf'];
test_assert(__LINE__, strpos($opf, 'page-progression-direction="rtl"') !== false, 'epub: 縦書きは右から左へめくる');
test_assert(__LINE__, strpos($files['OEBPS/style.css'], 'vertical-rl') !== false, 'epub: 縦書きのCSS');
test_assert(__LINE__, strpos($opf, 'properties="cover-image"') !== false, 'epub: 表紙を登録する');
test_assert(__LINE__, strpos($opf, '<dc:creator>著者</dc:creator>') !== false, 'epub: 著者名');

// リンクを残す設定
$opts['keep_links'] = true;
$opts['cover'] = null;
$files = kona3epub_makeFiles($opts);
test_assert(__LINE__, strpos($files['OEBPS/c001.xhtml'], 'href="http://localhost/index.php?kona3_epubtest%2Fother&amp;show"') !== false,
    'epub: 設定すれば未収録ページへのリンクをWikiのURLで残す');
test_assert(__LINE__, !isset($files['OEBPS/cover.xhtml']), 'epub: 表紙なし');

// --- XHTMLへの変換 ---
$epub_convert = function ($html) use ($opts) {
    $book = ['opts' => $opts, 'files' => ['p' => 'c001.xhtml'], 'images' => []];
    $chaps = [kona3epub_makeChapter($book, 'p', $html)];
    kona3epub_fixFragments($chaps);
    $xml = $chaps[0]['doc']->saveXML();
    return substr($xml, strpos($xml, '<body'));
};
$x = $epub_convert('<h1>t</h1><script>bad()</script><p onclick="bad()" style="color: red; background: url(http://x/)">a<br>b</p><center>c</center><form>f</form><a href="javascript:bad()">j</a><span style="display:none">x</span>');
test_assert(__LINE__, strpos($x, 'bad') === false && strpos($x, 'url(') === false, 'epub: スクリプトと危険な属性を除く');
test_assert(__LINE__, strpos($x, '<p style="color: red">a<br/>b</p><div style="text-align: center">c</div>j') !== false, 'epub: 許可した要素だけを写す');
$x = $epub_convert('<h1>t</h1><ul><li>1</li><ul><li>2</li></ul></ul><p><span><div>d</div></span></p>');
test_assert(__LINE__, strpos($x, '<ul><li>1<ul><li>2</li></ul></li></ul>') !== false, 'epub: リスト直下のリストは前の項目に入れる');
$x = $epub_convert('<h1 id="a b">t</h1><p id="z">1</p><p id="z">2</p><a href="#z">ok</a><a href="#none">ng</a><a href="#a b">id</a>');
test_eq(__LINE__, substr_count($x, 'id="z"'), 1, 'epub: 重複するidは1つだけにする');
test_assert(__LINE__, strpos($x, 'href="c001.xhtml#z"') !== false && strpos($x, '#none') === false, 'epub: 存在しない見出しへの#は外す');
test_assert(__LINE__, strpos($x, 'id="' . kona3epub_id('a b') . '"') !== false &&
    strpos($x, '#' . kona3epub_id('a b') . '"') !== false, 'epub: 使えないidは書き換え、リンクも合わせる');

// 自動で付けるidが本文のidと重なっても、目次から移動できる (#460 レビュー)
$epub_convert_toc = function ($html) use ($opts) {
    $book = ['opts' => array_merge($opts, ['toc_depth' => 2]), 'files' => ['p' => 'c001.xhtml'], 'images' => []];
    return kona3epub_makeChapter($book, 'p', $html);
};
$chap = $epub_convert_toc('<h1>t</h1><p id="k3-heading-2">a</p><h2>s1</h2><h2>s2</h2>');
$ids = array_column($chap['toc'], 2);
test_eq(__LINE__, $ids, ['k3-heading-1', 'k3-heading-3', 'k3-heading-4'], 'epub: 見出しに未使用のidを付ける');

// サイトルート相対のWikiリンク (#460 レビュー)
$epub_index = $kona3conf['url.index'];
$kona3conf['url.index'] = 'http://localhost/wiki/index.php';
$x = $epub_convert('<h1>t</h1><a href="/wiki/index.php?p&amp;show">in</a><a href="/wiki/index.php?q&amp;show">out</a><a href="/other/index.php?p&amp;show">other</a>');
test_assert(__LINE__, strpos($x, '<a href="c001.xhtml">in</a>') !== false, 'epub: ルート相対のリンクも本の中を指す');
test_assert(__LINE__, strpos($x, '<a href="http://localhost/wiki/index.php?q&amp;show">out</a>') !== false, 'epub: ルート相対の未収録リンクもWikiのURLで残せる');
test_assert(__LINE__, strpos($x, '/other/') === false && strpos($x, '</a>other') !== false, 'epub: 別の場所のindex.phpはWikiのリンクにしない');
$kona3conf['url.index'] = $epub_index;

// --- 画像の取り込み範囲 ---
test_eq(__LINE__, kona3epub_imageFile(KONA3_DIR_DATA . '/../private/x.png', false), false, 'epub: dataの外は読まない');
test_eq(__LINE__, kona3epub_imageFile(KONA3_DIR_DATA . '/.meta/x.json', true), false, 'epub: 隠しファイルは読まない');
test_eq(__LINE__, kona3epub_imageType('<svg xmlns="http://www.w3.org/2000/svg"/>'), 'image/svg+xml', 'epub: SVG');
test_eq(__LINE__, kona3epub_imageType('<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>'), false, 'epub: スクリプト入りのSVGは取り込まない');

// mermaidの図は、保存済みのSVGがあれば画像にする
file_put_contents($epub_dir . '/fig.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>');
$mermaid = '<h1>t</h1><div class="svg kona3-mermaid-async"><pre class="mermaid">graph TD</pre>' .
    '<div class="memo">図1 <span><a href="index.php?%2Fkona3_epubtest%2FFIG.svg&amp;data">(↓svg)</a></span></div></div>';
$x = $epub_convert(str_replace('FIG', 'fig', $mermaid));
test_assert(__LINE__, strpos($x, '<img src="images/img001.svg" alt="図1"/><div class="memo">図1</div>') !== false, 'epub: mermaidの保存済みSVGを使う');
$x = $epub_convert(str_replace('FIG', 'none', $mermaid));
test_assert(__LINE__, strpos($x, '<pre class="mermaid">graph TD</pre>') !== false, 'epub: SVGが無ければ図のソースを残す');
unlink($epub_dir . '/fig.svg');

// --- ZIP ---
$epub_file = KONA3_DIR_CACHE . '/test.epub';
kona3epub_write($opts, $epub_file);
$head = file_get_contents($epub_file, false, null, 0, 58);
test_eq(__LINE__, substr($head, 30), 'mimetypeapplication/epub+zip', 'epub: 先頭は無圧縮のmimetype');
$zip = new ZipArchive();
test_assert(__LINE__, $zip->open($epub_file) === true && $zip->locateName('META-INF/container.xml') !== false, 'epub: ZIPとして開ける');
$zip->close();
unlink($epub_file);

// --- 編集画面のメニューと言語ファイル ---
$epub_root = dirname(__DIR__);
test_assert(__LINE__, strpos(file_get_contents($epub_root . '/template/edit.html'), 'href="{{$epub_url}}"') !== false, 'epub: 編集画面にメニューがある');
test_assert(__LINE__, strpos(file_get_contents($epub_root . '/action/edit.inc.php'), 'kona3getPageURL($page, "epub")') !== false, 'epub: メニューのURLを渡す');
$epub_src = file_get_contents($epub_root . '/template/epub.html') . file_get_contents($epub_root . '/kona3epub.inc.php') . file_get_contents($epub_root . '/action/epub.inc.php');
preg_match_all("/(?:lang\('|\{\{')(EPUB [^']+)'/", $epub_src, $m);
foreach (['ja', 'en'] as $l) {
    $src = file_get_contents("$epub_root/lang/$l.inc.php");
    foreach (array_unique($m[1]) as $key) {
        test_assert(__LINE__, strpos($src, "'$key' =>") !== false, "epub: $l に「{$key}」がある");
    }
}

// --- プラグイン: 他のテストが読み込んだ関数に頼らないよう、別プロセスで描画する ---
$epub_child = KONA3_DIR_CACHE . '/epub_child.php';
file_put_contents("$epub_dir/plugin.md", "# t\n\n```#column\n左の段\n====\n右の段\n```\n");
file_put_contents($epub_child, '<?php
foreach (["DATA", "PRIVATE", "CACHE"] as $i => $d) { define("KONA3_DIR_$d", $argv[$i + 2]); }
define("KONA3_DIR_INDEX", KONA3_DIR_CACHE);
require $argv[1] . "/index.inc.php";
require $argv[1] . "/kona3epub.inc.php";
echo kona3epub_renderPage("kona3_epubtest/plugin");');
$out = [];
exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, $epub_child, $epub_root, KONA3_DIR_DATA, KONA3_DIR_PRIVATE, KONA3_DIR_CACHE])) . ' 2>&1', $out, $code);
$out = implode("\n", $out);
test_assert(__LINE__, $code === 0 && strpos($out, '右の段') !== false && strpos($out, 'No Plugin') === false, 'epub: #column を単独のプロセスで描画できる: ' . substr($out, 0, 300));
unlink($epub_child);
unlink("$epub_dir/plugin.md");

// --- 収録ページの一覧の編集 (JavaScript) ---
$epub_action = file_get_contents($epub_root . '/action/epub.inc.php');
$pos_core = strpos($epub_action, "'epub_pages_core.js'");
$pos_ui = strpos($epub_action, "'epub_pages.js'");
test_assert(__LINE__, $pos_core !== false && $pos_ui !== false && $pos_core < $pos_ui, 'epub: coreを先に読み込む');
$epub_html = file_get_contents($epub_root . '/template/epub.html');
preg_match_all("/byId\('(\w+)'\)/", file_get_contents($epub_root . '/resource/epub_pages.js'), $m);
foreach (array_unique($m[1]) as $id) {
    test_assert(__LINE__, strpos($epub_html, "id=\"$id\"") !== false, "epub: 画面に #{$id} がある");
}
$node = trim((string)@shell_exec('command -v node 2>/dev/null'));
if ($node !== '') {
    $out = [];
    exec(escapeshellarg($node) . ' ' . escapeshellarg($epub_root . '/tests/js/epub_pages_core.test.js') . ' 2>&1', $out, $code);
    test_assert(__LINE__, $code === 0, 'epub: node behaviour tests pass: ' . implode(' ', array_slice($out, -2)));
} else {
    echo "# epub: node not found, JS behaviour tests skipped\n";
}

// 後始末
foreach (['a.png', 'fake.png', 'book.txt', 'secret.txt', 'book/ch1.md', 'book/ch10.md', 'book/ch2.md', 'book/hidden.md'] as $f) {
    unlink("$epub_dir/$f");
}
kona3db_setPagePrivate('kona3_epubtest/book/hidden', false);
kona3db_setPagePrivate('kona3_epubtest/secret', false);
rmdir("$epub_dir/book");
rmdir($epub_dir);
$epub_meta = dirname(kona3db_getPageMetaFile('kona3_epubtest/secret'));
foreach (['secret', 'book/hidden'] as $f) {
    @unlink("$epub_meta/$f.json");
    @unlink("$epub_meta/$f.json.lock");
}
@rmdir("$epub_meta/book");
@rmdir($epub_meta);
kona3getAllPages(false, true);
$kona3conf = $epub_saved_conf;
if ($epub_saved_session === null) {
    unset($_SESSION);
} else {
    $_SESSION = $epub_saved_session;
}
