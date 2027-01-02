<?php
require_once __DIR__ . '/test_common.inc.php';
$root = dirname(__DIR__, 2);
require_once "$root/script/router.php";

// 内部ディレクトリと隠しファイルは拒否する
foreach ([
    '/private/info.sqlite', '/data/FrontPage.txt', '/data', '/cache/x', '/docs/README.md', '/script/reset.php',
    '//private/info.sqlite', '/./private/info.sqlite', '/skin/../private/info.sqlite',
    '/%70rivate/info.sqlite', '/skin/%2e%2e/private/info.sqlite', '/skin/..%5cprivate/info.sqlite',
    '/PRIVATE/info.sqlite', '/private/info.sqlite/extra', '/private/info.sqlite?x=1',
    'http://localhost/private/info.sqlite', '/.git/config', '/skin/.htaccess',
] as $uri) {
    test_eq(__LINE__, kona3router_isDenied($uri), TRUE, "router: 拒否する $uri");
}

// Wikiの通常のURLは通す (ページ名はクエリ文字列なので影響しない)
foreach ([
    '/', '', '/index.php', '/index.php?FrontPage', '/index.php?data/page&edit', '/index.php?.hidden',
    '/index.php?a=../private/x', '/go.php?1', '/sw.js', '/favicon.ico', '/pub/a.png', '/database/x',
] as $uri) {
    test_eq(__LINE__, kona3router_isDenied($uri), FALSE, "router: 通す $uri");
}

// Docker がルーターとボリュームを使っていること
test_assert(__LINE__, strpos(file_get_contents("$root/Dockerfile"), '"script/router.php"') !== FALSE, 'Dockerfile: ルーターを指定する');
$compose = file_get_contents("$root/docker-compose.yml");
foreach (['data', 'private'] as $d) {
    test_assert(__LINE__, strpos($compose, "./$d:/var/www/html/$d") !== FALSE, "docker-compose: $d を永続化する");
}
