<?php
// PHP内蔵サーバー用のルーター
// 使い方: php -S localhost:8899 script/router.php
//
// 内蔵サーバーは .htaccess を無視するため、data/ や private/ のファイルが
// そのまま配信されてしまう。ここで内部ディレクトリへの直接アクセスを拒否する。

/**
 * 直接アクセスを拒否すべきパスかどうかを返す
 * @param string $uri REQUEST_URI または SCRIPT_NAME の値
 * @return bool 拒否するなら TRUE
 */
function kona3router_isDenied($uri)
{
    // "//private/x" をホスト名と誤認しないよう、parse_url は使わない
    $path = preg_replace('#^[a-z][a-z0-9+.\-]*://[^/?\#]*#i', '', $uri);
    $path = preg_replace('/[?#].*$/s', '', $path);
    $path = str_replace('\\', '/', rawurldecode($path));
    $segments = [];
    foreach (explode('/', $path) as $seg) {
        if ($seg === '' || $seg === '.') {
            continue;
        }
        if ($seg === '..') {
            array_pop($segments);
            continue;
        }
        $segments[] = $seg;
    }
    if (!$segments) {
        return FALSE;
    }
    // 大文字小文字を区別しないファイルシステムも考慮する
    if (in_array(strtolower($segments[0]), ['data', 'private', 'cache', 'docs', 'script'], TRUE)) {
        return TRUE;
    }
    // .git や .htaccess などの隠しファイル
    foreach ($segments as $seg) {
        if ($seg[0] === '.') {
            return TRUE;
        }
    }
    return FALSE;
}

// テストなどから読み込まれた場合は関数の定義だけ行う
if (php_sapi_name() !== 'cli-server') {
    return;
}

foreach (['REQUEST_URI', 'SCRIPT_NAME'] as $kona3router_key) {
    if (kona3router_isDenied(isset($_SERVER[$kona3router_key]) ? $_SERVER[$kona3router_key] : '')) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden\n";
        return TRUE;
    }
}
// 通常の処理 (ファイルの配信 / index.php の実行) に任せる
return FALSE;
