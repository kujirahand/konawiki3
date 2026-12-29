<?php
// file: kona3db.inc.php
require_once __DIR__ . '/kona3conf.inc.php';
// ページIDを取得する
function kona3db_getPageId($page, $canCreate = FALSE)
{
    $r = db_get1(
        "SELECT page_id FROM pages WHERE name=?",
        [$page]
    );
    if ($r && isset($r['page_id'])) {
        return intval($r['page_id']);
    }
    $legacy_page_ids = kona3db_loadLegacyPageIds();
    if (isset($legacy_page_ids[$page])) {
        $legacy_page_id = intval($legacy_page_ids[$page]);
        if ($legacy_page_id > 0) {
            $time = time();
            db_exec(
                "INSERT OR IGNORE INTO pages (page_id, name, ctime, mtime) VALUES (?, ?, ?, ?)",
                [$legacy_page_id, $page, $time, 0]
            );
            $r = db_get1(
                "SELECT page_id FROM pages WHERE name=?",
                [$page]
            );
            if ($r && isset($r['page_id'])) {
                return intval($r['page_id']);
            }
        }
    }
    if (!$canCreate) {
        return 0;
    }

    $time = time();
    db_exec(
        "INSERT OR IGNORE INTO pages (name, ctime, mtime) VALUES (?, ?, ?)",
        [$page, $time, 0]
    );
    $r = db_get1(
        "SELECT page_id FROM pages WHERE name=?",
        [$page]
    );
    if ($r && isset($r['page_id'])) {
        return intval($r['page_id']);
    }
    return 0;
}

// ページIDから名前を取得する
function kona3db_getPageNameById($page_id, $default = '')
{
    $r = db_get1(
        "SELECT name FROM pages WHERE page_id=?",
        [intval($page_id)]
    );
    if ($r && isset($r['name'])) {
        return $r['name'];
    }
    $legacy_page_ids = kona3db_loadLegacyPageIds();
    foreach ($legacy_page_ids as $name => $id) {
        if (intval($id) !== intval($page_id)) {
            continue;
        }
        if (intval($page_id) > 0) {
            $time = time();
            db_exec(
                "INSERT OR IGNORE INTO pages (page_id, name, ctime, mtime) VALUES (?, ?, ?, ?)",
                [intval($page_id), $name, $time, 0]
            );
            return $name;
        }
    }
    return $default;
}

function kona3db_loadLegacyPageIds($force = FALSE)
{
    static $legacy_page_ids = NULL;
    if ($force) {
        $legacy_page_ids = NULL;
    }
    if ($legacy_page_ids !== NULL) {
        return $legacy_page_ids;
    }
    $legacy_page_ids = [];
    $path = KONA3_PAGE_ID_JSON;
    if (!file_exists($path)) {
        $path = KONA3_PAGE_ID_JSON . '.bak';
    }
    if (!file_exists($path)) {
        return $legacy_page_ids;
    }
    $jsonData = kona3lock_load($path);
    $legacy_page_ids = kona3db_decodeLegacyPageIds($jsonData);
    return $legacy_page_ids;
}

function kona3db_decodeLegacyPageIds($jsonData)
{
    if (!is_string($jsonData)) {
        return [];
    }
    $data = json_decode($jsonData, TRUE);
    if (!is_array($data)) {
        return [];
    }
    return $data;
}

function kona3db_writePage($page, $body, $user_id = 0, $tags = NULL)
{
    $page_id = kona3db_getPageId($page, TRUE); // in kona3db_writePage
    $hash = kona3getHash($body);
    // check 1 hour history
    $recent_time = time() - (60 * 60 * 1);
    $r = db_get1(
        "SELECT * FROM page_history " .
            "WHERE page_id=? AND mtime > ? AND user_id=?",
        [$page_id, $recent_time, $user_id]
    );
    if ($r) {
        $history_id = $r['history_id'];
        db_exec(
            "UPDATE page_history SET " .
                "body=?,hash=?,mtime=?,user_id=? " .
                "WHERE history_id=?",
            [$body, $hash, time(), $user_id, $history_id]
        );
    } else {
        db_exec(
            "INSERT INTO page_history" .
                "(page_id,user_id,body,hash,mtime)" .
                "VALUES(?,?,?,?,?)",
            [$page_id, $user_id, $body, $hash, time()]
        );
    }
    // update pages.mtime (for #recent plugin)
    if (trim($body) != "") {
        db_exec(
            "UPDATE pages SET mtime=? WHERE page_id=?",
            [time(), $page_id]
        );
    } else {
        // remove page 
        // 間違いかもしれないので履歴は削除しない!!
        // 但し更新履歴には出さないようにしたい	  
        db_exec(
            "UPDATE pages SET mtime=0 WHERE page_id=?",
            [$page_id]
        );
    }
    // tags (deprecated - now using file-based tag system)
    // 互換性のため$tag引数は残しますが、何もしません
    return TRUE;
}

function kona3db_getUserByName($name)
{
    // select
    $r = db_get1(
        "SELECT * FROM users WHERE name=?",
        [$name]
    );
    return $r;
}

function kona3db_getUserById($user_id)
{
    // check cache
    global $kona3db_users;
    if (!isset($kona3db_users)) {
        $kona3db_users = [];
    }
    $isNumericId = is_int($user_id) || (is_string($user_id) && ctype_digit($user_id));
    $cacheKey = $isNumericId ? intval($user_id) : (string)$user_id;
    if (isset($kona3db_users[$cacheKey])) {
        return $kona3db_users[$cacheKey];
    }
    if (!$isNumericId) {
        $info = [
            'user_id' => $cacheKey,
            'user' => $cacheKey,
            'name' => $cacheKey,
        ];
        $kona3db_users[$cacheKey] = $info;
        return $info;
    }
    $intId = intval($user_id);
    if ($intId === 0) {
        $adminName = lang('Admin');
        $info = [
            'user_id' => 0,
            'user' => $adminName,
            'name' => $adminName,
        ];
        $kona3db_users[$cacheKey] = $info;
        return $info;
    }
    // select
    $r = db_get1(
        "SELECT * FROM users WHERE user_id=?",
        [$intId]
    );
    $kona3db_users[$cacheKey] = $r;
    return $r;
}

function kona3db_getUserNameById($user_id)
{
    $u = kona3db_getUserById($user_id);
    return isset($u['name']) ? $u['name'] : '';
}


// ページの履歴を探すための page_id 候補を返す (#46)
// 履歴 (page_history) は page_id でしか引けないため、pages テーブル
// 上の ID と食い違う ID で登録された履歴は、DB に残っていても
// 編集画面の履歴一覧に出てこなかった。食い違いが起きる主な経路:
// - 旧方式の .kona3_page_id.json (レガシーID) で登録された履歴
// - update_page_history アクションが独自に割り振った ID の履歴
// そのため、現在の ID に加えて、このページ名に対するレガシーIDも
// 候補にする。ただしレガシーIDが pages 上で別ページに割り当て
// 済みの場合は、その履歴は別ページのものなので候補にしない。
function kona3db_getPageIdsForHistory($page)
{
    $ids = [];
    $page_id = intval(kona3db_getPageId($page));
    if ($page_id > 0) {
        $ids[] = $page_id;
    }
    $legacy_ids = kona3db_loadLegacyPageIds();
    if (isset($legacy_ids[$page])) {
        $raw = $legacy_ids[$page];
        $legacy_id = 0;
        if (is_int($raw) || (is_string($raw) && ctype_digit(trim($raw)))) {
            $legacy_id = intval($raw);
        }
        if ($legacy_id > 0 && !in_array($legacy_id, $ids, TRUE)) {
            $owner = db_get1(
                "SELECT name FROM pages WHERE page_id=?",
                [$legacy_id]
            );
            if (!$owner || (isset($owner['name']) && $owner['name'] === $page)) {
                $ids[] = $legacy_id;
            }
        }
    }
    return $ids;
}

function kona3db_getPageHistory($page, $edit_token)
{
    $page_ids = kona3db_getPageIdsForHistory($page);
    if (count($page_ids) === 0) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($page_ids), '?'));
    $r = db_get(
        "SELECT * FROM page_history " .
            "WHERE page_id IN ($placeholders) ORDER BY history_id DESC",
        $page_ids
    );
    if ($r) {
        foreach ($r as &$v) {
            $v['user'] = kona3db_resolveHistoryUserName($v['user_id']);
            $v['link'] = kona3getPageURL(
                $page,
                "edit",
                "",
                kona3getURLParams([
                    "q" => "history",
                    "history_id" => $v['history_id'],
                    "edit_token" => $edit_token
                ])
            );
            $v['delete_link'] = kona3getPageURL(
                $page,
                "edit",
                "",
                kona3getURLParams([
                    "cmd" => "history_delete",
                    "history_id" => $v['history_id'],
                    "hash" => $v['hash'],
                    "edit_token" => $edit_token
                ])
            );
            $v['size'] = strlen($v['body']);
        }
    }
    return $r;
}

function kona3db_resolveHistoryUserName($rawUserId)
{
    if ($rawUserId === null) {
        return '';
    }
    if (is_string($rawUserId)) {
        $rawUserId = trim($rawUserId);
        if ($rawUserId === '') {
            return '';
        }
        if (!ctype_digit($rawUserId)) {
            return $rawUserId;
        }
    }
    if (is_numeric($rawUserId)) {
        $intId = intval($rawUserId);
        if ($intId === 0) {
            return lang('Admin');
        }
        $name = kona3db_getUserNameById($intId);
        if ($name !== '') {
            return $name;
        }
        return (string)$rawUserId;
    }
    return (string)$rawUserId;
}

function kona3db_getPageHistoryById($history_id)
{
    $r = db_get1(
        "SELECT * FROM page_history " .
            "WHERE history_id=?",
        [$history_id]
    );
    return $r;
}

function kona3db_getPageHistoryByUserId($user_id)
{
    $pages = [];
    $r = db_get(
        "SELECT * FROM page_history " .
            "WHERE user_id=? " .
            "ORDER BY history_id DESC LIMIT 50",
        [$user_id]
    );
    $result = [];
    foreach ($r as $v) {
        $page_id = $v['page_id'];
        if (isset($pages[$page_id])) {
            continue;
        }
        $v['page'] = kona3db_getPageNameById($page_id);
        $pages[$page_id] = TRUE;
        $result[] = $v;
    }
    return $result;
}

function kona3db_getMetaStr($key, $def = '')
{
    $meta = db_get1("SELECT * FROM meta WHERE name=?", [$key]);
    if ($meta) {
        return $meta['value_s'];
    }
    return $def;
}

function kona3db_getMetaInt($key, $def = 0)
{
    $meta = db_get1("SELECT * FROM meta WHERE name=?", [$key]);
    if ($meta) {
        return $meta['value_i'];
    }
    return $def;
}

function kona3db_setMeta($key, $value_s, $value_i = 0)
{
    $meta = db_get1("SELECT * FROM meta WHERE name=?", [$key]);
    if ($meta) {
        db_exec("UPDATE meta SET value_s=?, value_i=? WHERE name=?", [$value_s, $value_i, $key]);
    } else {
        db_exec("INSERT INTO meta (name, value_s, value_i) VALUES (?, ?, ?)", [$key, $value_s, $value_i]);
    }
}

function kona3db_setMetaStr($key, $val)
{
    kona3db_setMeta($key, $val, 0);
}

function kona3db_setMetaInt($key, $val)
{
    kona3db_setMeta($key, "", $val);
}

// subdb for plugins
function subdb_exec($sql, $params = array())
{
    $dbname = "subdb";
    return db_exec($sql, $params, $dbname);
}

function subdb_insert($sql, $params = array())
{
    $dbname = "subdb";
    return db_insert($sql, $params, $dbname);
}

function subdb_get($sql, $params = array())
{
    $dbname = "subdb";
    return db_get($sql, $params, $dbname);
}

function subdb_get1($sql, $params = array())
{
    $dbname = "subdb";
    return db_get1($sql, $params, $dbname);
}

/**
 * ページのメタ情報を保存する
 * @param string $page ページ名
 * @param array $meta メタ情報の配列
 * @return bool 成功した場合はTRUE
 */
function kona3db_savePageMeta($page, $meta)
{
    // ページIDを取得
    $page_id = kona3db_getPageId($page, TRUE);
    if ($page_id === 0) {
        return FALSE;
    }
    
    // メタ情報にpage_idとpageを追加
    $meta['page_id'] = $page_id;
    $meta['page'] = $page;
    
    // タイムスタンプを更新
    if (!isset($meta['created_at'])) {
        $meta['created_at'] = time();
    }
    $meta['updated_at'] = time();
    
    // メタ情報ファイルのパスを取得
    $metaFile = kona3db_getPageMetaFile($page);
    
    // ディレクトリが存在しない場合は作成
    $dir = dirname($metaFile);
    if (!file_exists($dir)) {
        global $kona3conf;
        $dir_mode = @octdec($kona3conf['chmod_mkdir']);
        if ($dir_mode == 0) {
            $dir_mode = 0755;
        }
        @mkdir($dir, $dir_mode, TRUE);
    }
    
    // JSON形式で保存
    $jsonData = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    return kona3lock_save($metaFile, $jsonData);
}

/**
 * ページのメタ情報を読み込む
 * @param string $page ページ名
 * @return array|null メタ情報の配列、存在しない場合はnull
 */
function kona3db_loadPageMeta($page)
{
    $metaFile = kona3db_getPageMetaFile($page);
    
    // ファイルが存在しない場合はnullを返す
    if (!file_exists($metaFile)) {
        return null;
    }
    
    // ファイルを読み込む
    $jsonData = kona3lock_load($metaFile);
    if ($jsonData === FALSE) {
        return null;
    }
    
    // JSONをデコード
    $meta = json_decode($jsonData, TRUE);
    return $meta;
}

/**
 * ページのメタ情報ファイルのパスを取得
 * @param string $page ページ名
 * @return string メタ情報ファイルのパス
 */
/**
 * ページが非公開かどうかを返す
 * メタ情報の 'private' フラグで判定する (fail-closed)。
 * メタファイルが無ければ公開 (FALSE)、あるのに読めない/壊れている場合は非公開 (TRUE) 扱い。
 * @param string $page ページ名
 * @return bool 非公開なら TRUE
 */
function kona3db_isPagePrivate($page)
{
    $metaFile = kona3db_getPageMetaFile($page);
    if ($metaFile === FALSE || !file_exists($metaFile)) {
        return FALSE;
    }
    try {
        $meta = kona3db_loadPageMeta($page);
    } catch (Throwable $e) {
        return TRUE;
    }
    if (!is_array($meta)) {
        return TRUE;
    }
    return !empty($meta['private']);
}

/**
 * 非公開ページを、いまの閲覧者から隠すべきかを返す
 * 静的出力中は kona3isLogin() が常に FALSE なので、未ログインと同じく隠す。
 * 一覧系・取り込み系のプラグインは、ログイン判定を個別に書かずこれを使う。
 * @param string $page ページ名
 * @return bool 隠すべきなら TRUE
 */
function kona3db_isPageHidden($page)
{
    if (kona3isLogin()) {
        return FALSE;
    }
    return kona3db_isPagePrivate($page);
}

/**
 * data フォルダ内のファイルを、いまの閲覧者から隠すべきかを返す
 * - 本文 (.txt/.md) は、そのページが非公開なら隠す
 * - それ以外 (添付) は、所有ページ (最後の "/" より前) が非公開なら隠す
 * - "." 始まりの要素を含むパス (.meta など) は常に隠す
 * シンボリックリンク経由でも漏れないよう、指定されたパスと実パスの両方で判定する。
 * @param string $fname ファイルの絶対パス
 * @return bool 隠すべきなら TRUE
 */
function kona3db_isFileHidden($fname)
{
    global $kona3conf;
    if (kona3isLogin()) {
        return FALSE;
    }
    $checks = [[KONA3_DIR_DATA, $fname], [realpath(KONA3_DIR_DATA), realpath($fname)]];
    foreach ($checks as list($base, $path)) {
        if ($base === FALSE || $path === FALSE) {
            continue;
        }
        $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
        $path = str_replace('\\', '/', $path);
        if (strpos($path, $base) !== 0) {
            continue;
        }
        $segs = [];
        foreach (explode('/', substr($path, strlen($base))) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg[0] === '.') {
                return TRUE;
            }
            // enc_pagename 有効時はディスク上の名前がエンコード済み
            $segs[] = empty($kona3conf['enc_pagename']) ? $seg : urldecode($seg);
        }
        // 大文字小文字を区別しない環境では Page.TXT でも本文が開けるため、区別せず判定する
        $name = preg_replace('/\.(txt|md)$/i', '', implode('/', $segs), 1, $is_page);
        if (!$is_page) {
            array_pop($segs);
            $name = implode('/', $segs);
        }
        if ($name !== '' && kona3db_isPagePrivate($name)) {
            return TRUE;
        }
    }
    return FALSE;
}

/**
 * ページの非公開フラグを設定する
 * 既存のメタ情報 (タグなど) は保持し、'private' キーだけを追加/削除する。
 * @param string $page ページ名
 * @param bool $flag TRUE で非公開にする、FALSE で公開に戻す
 * @return bool 保存に成功したら TRUE
 */
function kona3db_setPagePrivate($page, $flag)
{
    // 壊れたメタは kona3db_updatePageMeta が拒否する (上書きして公開に戻してしまわない)
    return kona3db_updatePageMeta($page, function ($meta) use ($flag) {
        if ($flag) {
            $meta['private'] = TRUE;
        } else {
            unset($meta['private']);
        }
        return $meta;
    });
}

/**
 * ページのメタ情報をロック付きで 読み込み→更新→保存 する (原子的 read-modify-write)
 * kona3db_savePageMeta が対象ファイル自体を flock するため、直列化は別ファイル (.lock) で行う。
 * @param string $page ページ名
 * @param callable $fn 現在のメタ配列を受け取り、新しいメタ配列か FALSE (中止) を返す
 * @return bool 保存に成功したら TRUE。壊れたメタ/中止/失敗は FALSE (メタは変更しない)
 */
function kona3db_updatePageMeta($page, $fn)
{
    $metaFile = kona3db_getPageMetaFile($page);
    if ($metaFile === FALSE) {
        return FALSE;
    }
    $dir = dirname($metaFile);
    if (!file_exists($dir)) {
        global $kona3conf;
        $dir_mode = @octdec($kona3conf['chmod_mkdir']);
        if ($dir_mode == 0) {
            $dir_mode = 0755;
        }
        @mkdir($dir, $dir_mode, TRUE);
    }
    $lock = @fopen($metaFile . '.lock', 'c');
    if ($lock === FALSE) {
        return FALSE;
    }
    if (!flock($lock, LOCK_EX)) {
        fclose($lock);
        return FALSE;
    }
    $result = FALSE;
    try {
        $meta = [];
        $ok = TRUE;
        if (file_exists($metaFile)) {
            $meta = kona3db_loadPageMeta($page);
            $ok = is_array($meta);
        }
        if ($ok) {
            $new = $fn($meta);
            if (is_array($new)) {
                $result = kona3db_savePageMeta($page, $new);
            }
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    return $result;
}

function kona3db_getPageMetaFile($page)
{
    global $kona3conf;
    
    // ページ名から拡張子を除去する
    // 除去するのは直接編集できる拡張子 (.txt / .md) だけ (#53)。
    // それ以外の拡張子 (php, html など) はページ名の一部なので残す。
    // (例: "Page.txt" → "Page", "xxxx.php" → "xxxx.php" のまま。
    //  従来は任意の拡張子を除去していたため、"xxxx.php" と "xxxx" の
    //  メタファイルが衝突していた)
    $pageName = kona3stripEditableExt($page);
    
    // kona3getWikiFileを使用してパスを生成（パストラバーサル対策が含まれる）
    // data/.meta/{タイトル}.json の形式で保存
    $wikiFile = kona3getWikiFile($pageName, TRUE, '.json');
    
    // data/ を data/.meta/ に変換（先頭のプレフィックスのみ置換）
    $dataDir = KONA3_DIR_DATA;
    $metaDir = $dataDir . '/.meta';
    $dataDirPrefix = $dataDir . '/';
    if (strpos($wikiFile, $dataDirPrefix) === 0) {
        $metaFile = $metaDir . '/' . substr($wikiFile, strlen($dataDirPrefix));
    } else {
        // kona3getWikiFileは常にKONA3_DIR_DATAで始まるパスを返すため、
        // この分岐に到達することはないはずだが、安全のためにログを出力
        error_log("kona3db_getPageMetaFile: Unexpected path format: " . $wikiFile);
        return FALSE;
    }
    
    return $metaFile;
}
