<?php
/** konawiki plugins -- ページごとの「決まった項目の表」(KonaWiki2 の meta_table 互換)
 * - [定義] {{{#meta_table {JSON} }}}
 *   JSON: {"name": "物件", "fields": ["タイプ","価格"], "select": {"タイプ": ["売土地","中古マンション"]}}
 *   - ログイン時は、グループ配下にページを新規作成する入力フォームになる
 * - [表示] #meta_table_show ... 現在のページの値を表で表示
 * - [一覧] #meta_table_list(グループ名) ... グループ配下の全ページの値を物件ごとのブロックで表示
 *   (ログイン中は公開/非公開のバッジ付き)
 * - 値は ページメタ (data/.meta/<ページ>.json) の 'meta_table' キー、
 *   定義は private/meta_table.json に保存する
 * - #meta_table_show / #meta_table_list は同名の薄いプラグインファイルから、この実装を呼ぶ
 */

/** HTML エスケープ */
function kona3plugins_meta_table_h($s)
{
  return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** リクエストパラメータを文字列で取得する (配列が渡された場合は既定値にする) */
function kona3plugins_meta_table_param($key, $def = '')
{
  $v = kona3param($key, $def);
  if (is_array($v) || is_object($v)) {
    return $def;
  }
  return (string)$v;
}

/** ページメタから 'meta_table' の連想配列を返す (無ければ空配列) */
function kona3plugins_meta_table_loadValues($page)
{
  $meta = kona3db_loadPageMeta($page);
  if (is_array($meta) && isset($meta['meta_table']) && is_array($meta['meta_table'])) {
    return $meta['meta_table'];
  }
  return [];
}

/** ページメタの 'meta_table' キーに値を保存する (他のキーは保持する) */
function kona3plugins_meta_table_saveValues($page, $values)
{
  // 壊れたメタは kona3db_updatePageMeta が上書きせず FALSE を返す
  return kona3db_updatePageMeta($page, function ($meta) use ($values) {
    $meta['meta_table'] = $values;
    return $meta;
  });
}

function kona3plugins_meta_table_defFile()
{
  return KONA3_DIR_PRIVATE . '/meta_table.json';
}

/** 定義ファイルの内容 (JSON 文字列) を全定義にする。空なら []、不正なら FALSE。 */
function kona3plugins_meta_table_decodeDefs($json)
{
  if (!is_string($json)) {
    return FALSE;
  }
  if (trim($json) === '') {
    return [];
  }
  $defs = json_decode($json, TRUE);
  return is_array($defs) ? $defs : FALSE;
}

/** private/meta_table.json から全定義を読む (無い/読めない/不正なら空配列。表示用) */
function kona3plugins_meta_table_loadDefs()
{
  $file = kona3plugins_meta_table_defFile();
  if (!is_file($file)) {
    return [];
  }
  $defs = kona3plugins_meta_table_decodeDefs(kona3lock_load($file));
  return is_array($defs) ? $defs : [];
}

/**
 * 定義を1件保存する。内容が変わらなければ書き込まない。
 * 排他ロックを取ったまま 読み込み→差し替え→書き込み を行う。
 * 定義ファイルが存在するのに読めない/不正な JSON のときは、上書きせず FALSE を返す。
 */
function kona3plugins_meta_table_saveDef($name, $def)
{
  $file = kona3plugins_meta_table_defFile();
  // 直列化は専用ロックファイルで行い、定義ファイルは一時ファイル + rename で置き換える
  $lock = @fopen($file . '.lock', 'c');
  if ($lock === FALSE) {
    return FALSE;
  }
  if (!flock($lock, LOCK_EX)) {
    fclose($lock);
    return FALSE;
  }
  $ok = FALSE;
  $raw = is_file($file) ? @file_get_contents($file) : '';
  $defs = kona3plugins_meta_table_decodeDefs($raw);
  if (is_array($defs)) {
    if (isset($defs[$name]) && $defs[$name] == $def) {
      $ok = TRUE;
    } else {
      $defs[$name] = $def;
      $json = json_encode($defs, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
      if ($json !== FALSE) {
        $tmp = @tempnam(dirname($file), 'meta_table_');
        if ($tmp !== FALSE) {
          $ok = file_put_contents($tmp, $json) === strlen($json) &&
            @chmod($tmp, 0666 & ~umask()) && @rename($tmp, $file);
          if (!$ok) {
            @unlink($tmp);
          }
        }
      }
    }
  }
  flock($lock, LOCK_UN);
  fclose($lock);
  return $ok;
}

/** ページの先頭セグメントに一致する定義の fields を返す。無ければ値のキー順。 */
function kona3plugins_meta_table_fieldsFor($page, $values)
{
  $seg = explode('/', (string)$page, 2)[0];
  $defs = kona3plugins_meta_table_loadDefs();
  if (isset($defs[$seg]['fields']) && is_array($defs[$seg]['fields'])) {
    return array_values($defs[$seg]['fields']);
  }
  return array_map('strval', array_keys($values));
}

/** グループ名/ページタイトルとして安全か */
function kona3plugins_meta_table_isSafeName($s)
{
  if (!is_string($s) || trim($s) === '') {
    return FALSE;
  }
  if (strpos($s, '..') !== FALSE || strpos($s, '/') !== FALSE || strpos($s, '\\') !== FALSE) {
    return FALSE;
  }
  if ($s[0] === '.' || preg_match('/[\x00-\x1F\x7F]/', $s)) {
    return FALSE;
  }
  return TRUE;
}

/** 値を表示用の文字列にする */
function kona3plugins_meta_table_valueStr($v)
{
  if (is_scalar($v)) {
    return (string)$v;
  }
  return '';
}

/** 項目名/値の縦型テーブル (show と list で共通) */
function kona3plugins_meta_table_renderValues($page, $values)
{
  $fields = kona3plugins_meta_table_fieldsFor($page, $values);
  $html = "<table class='meta_table_show'>\n";
  foreach ($fields as $f) {
    $v = isset($values[$f]) ? kona3plugins_meta_table_valueStr($values[$f]) : '';
    $html .= '<tr><th>' . kona3plugins_meta_table_h($f) . '</th><td>' .
      kona3plugins_meta_table_h($v) . "</td></tr>\n";
  }
  $html .= "</table>\n";
  return $html;
}

// ---------------------------------------------------------------
// #meta_table_show
// ---------------------------------------------------------------
function kona3plugins_meta_table_show_execute($args)
{
  $page = kona3getPage();
  $values = kona3plugins_meta_table_loadValues($page);
  if (count($values) === 0) {
    return '';
  }
  return kona3plugins_meta_table_renderValues($page, $values);
}

// ---------------------------------------------------------------
// #meta_table_list(グループ名)
// ---------------------------------------------------------------

/** 非公開ページを除いたページ名一覧にする (ログイン中は除外しない) */
function kona3plugins_meta_table_filterPrivate($pages, $logged_in)
{
  if ($logged_in) {
    return array_values($pages);
  }
  $res = [];
  foreach ($pages as $p) {
    if (!kona3db_isPagePrivate($p)) {
      $res[] = $p;
    }
  }
  return $res;
}

/** グループ配下のページ名 (.txt/.md、サブフォルダ含む) を昇順で返す */
function kona3plugins_meta_table_groupPages($group)
{
  if (!kona3plugins_meta_table_isSafeName($group)) {
    return [];
  }
  $dir = kona3getWikiFile($group, FALSE);
  if (!is_dir($dir) || is_link($dir)) {
    return [];
  }
  $names = [];
  $it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
  );
  foreach ($it as $f) {
    if ($f->isLink() || !$f->isFile()) {
      continue;
    }
    $path = str_replace('\\', '/', $f->getPathname());
    if (!preg_match('/\.(txt|md)$/', $path)) {
      continue;
    }
    $name = kona3getWikiName($path);
    $rel = substr($name, strlen($group));
    if (strpos($name, $group . '/') !== 0 || strpos($rel, '/.') !== FALSE) {
      continue;
    }
    $names[$name] = TRUE;
  }
  $list = array_keys($names);
  sort($list, SORT_STRING);
  return $list;
}

/** グループ配下で meta_table の値を持つページを [ページ名 => 値] で返す */
function kona3plugins_meta_table_collect($group, $logged_in)
{
  $pages = kona3plugins_meta_table_filterPrivate(
    kona3plugins_meta_table_groupPages($group),
    $logged_in
  );
  $res = [];
  foreach ($pages as $p) {
    $values = kona3plugins_meta_table_loadValues($p);
    if (count($values) > 0) {
      $res[$p] = $values;
    }
  }
  return $res;
}

/**
 * ページ名の配列を表示順に並び替える。
 * 公開を先 → ページIDの降順 (新しいものが先) → ページ名の昇順
 */
function kona3plugins_meta_table_orderPages($pages)
{
  $keys = [];
  foreach ($pages as $p) {
    $p = (string)$p;
    $id = (int)kona3db_getPageId($p, FALSE);
    $keys[$p] = [kona3db_isPagePrivate($p) ? 1 : 0, $id];
  }
  $list = array_keys($keys);
  usort($list, function ($a, $b) use ($keys) {
    $a = (string)$a;
    $b = (string)$b;
    if ($keys[$a][0] !== $keys[$b][0]) {
      return $keys[$a][0] - $keys[$b][0];
    }
    if ($keys[$a][1] !== $keys[$b][1]) {
      return $keys[$a][1] < $keys[$b][1] ? 1 : -1;
    }
    return strcmp($a, $b);
  });
  return $list;
}

function kona3plugins_meta_table_list_execute($args)
{
  $group = isset($args[0]) ? trim((string)$args[0]) : '';
  if ($group === '') {
    return '[usage - #meta_table_list(group)]';
  }
  $logged_in = kona3isLogin();
  $rows = kona3plugins_meta_table_collect($group, $logged_in);
  if (count($rows) === 0) {
    return '';
  }
  $html = "<div class='meta_table_list'>\n";
  foreach (kona3plugins_meta_table_orderPages(array_keys($rows)) as $page) {
    $page = (string)$page;
    $values = $rows[$page];
    $url = kona3plugins_meta_table_h(kona3getPageURL($page));
    $label = kona3plugins_meta_table_h(substr($page, strlen($group) + 1));
    $badge = '';
    if ($logged_in) {
      if (kona3db_isPagePrivate($page)) {
        $badge = " <span class='meta_table_badge meta_table_badge_private'>🔒 非公開</span>";
      } else {
        $badge = " <span class='meta_table_badge meta_table_badge_public'>公開</span>";
      }
    }
    $html .= "<div class='meta_table_list_item'>\n";
    $html .= "<div class='meta_table_list_title'><a href='{$url}'>{$label}</a>{$badge}</div>\n";
    $html .= kona3plugins_meta_table_renderValues($page, $values);
    $html .= "</div>\n";
  }
  $html .= "</div>\n";
  return $html;
}

// ---------------------------------------------------------------
// #meta_table (定義ブロック + 入力フォーム)
// ---------------------------------------------------------------

/** 引数 (JSON 文字列) をパースして検証する。失敗したら文字列のエラー理由を返す。 */
function kona3plugins_meta_table_parseDef($args)
{
  if (!is_array($args) || count($args) === 0) {
    return 'JSON is empty';
  }
  $data = json_decode(trim((string)end($args)), TRUE);
  if (!is_array($data)) {
    // 引数がカンマで分割された場合に備えて結合し直す
    $data = json_decode(trim(implode(',', $args)), TRUE);
  }
  if (!is_array($data)) {
    return 'invalid JSON';
  }
  if (!isset($data['name']) || !is_string($data['name']) ||
      !kona3plugins_meta_table_isSafeName($data['name'])) {
    return 'name is missing or invalid';
  }
  if (!isset($data['fields']) || !is_array($data['fields']) || count($data['fields']) === 0) {
    return 'fields is missing';
  }
  $fields = [];
  foreach ($data['fields'] as $f) {
    if (!is_string($f) || $f === '') {
      return 'fields must be non-empty strings';
    }
    if (!in_array($f, $fields, TRUE)) {
      $fields[] = $f;
    }
  }
  $select = [];
  if (isset($data['select'])) {
    if (!is_array($data['select'])) {
      return 'select must be an object';
    }
    foreach ($data['select'] as $k => $opts) {
      if (!in_array((string)$k, $fields, TRUE) || !is_array($opts)) {
        continue;
      }
      $list = [];
      foreach ($opts as $o) {
        if (is_scalar($o)) {
          $list[] = (string)$o;
        }
      }
      $select[(string)$k] = $list;
    }
  }
  return [
    'name' => $data['name'],
    'def' => ['fields' => $fields, 'select' => $select],
  ];
}

function kona3plugins_meta_table_execute($args)
{
  $parsed = kona3plugins_meta_table_parseDef($args);
  if (is_string($parsed)) {
    return '<!-- meta_table error: ' . str_replace('--', '- -', $parsed) . ' -->';
  }
  $name = $parsed['name'];
  $def = $parsed['def'];
  // 定義を保存するのはログイン中のみ (静的出力時は保存しない)
  $can_write = kona3isLogin() && !kona3static_isStaticMode();
  if ($can_write) {
    kona3plugins_meta_table_saveDef($name, $def);
  }

  $name_h = kona3plugins_meta_table_h($name);
  $fields_h = implode(', ', array_map('kona3plugins_meta_table_h', $def['fields']));

  // 未ログイン時、静的出力時は定義の要約だけ
  if (!$can_write) {
    return "<div class='meta_table_def'>{$name_h}: {$fields_h}</div>";
  }

  $page = kona3getPage();
  $action = kona3plugins_meta_table_h(
    kona3getPageURL($page, 'plugin', '', 'name=meta_table')
  );
  $token = kona3plugins_meta_table_h(kona3_getEditToken('edit_token'));
  $form = "<form action='{$action}' method='post' class='meta_table_form'><table>\n";
  $form .= "<tr><th>{$name_h}</th><td><input type='text' name='title' size='40' required></td></tr>\n";
  foreach ($def['fields'] as $i => $f) {
    $f_h = kona3plugins_meta_table_h($f);
    $form .= "<tr><th>{$f_h}</th><td>";
    if (!empty($def['select'][$f])) {
      $form .= "<select name='f_{$i}'>";
      foreach ($def['select'][$f] as $o) {
        $o_h = kona3plugins_meta_table_h($o);
        $form .= "<option value='{$o_h}'>{$o_h}</option>";
      }
      $form .= '</select>';
    } else {
      $form .= "<input type='text' name='f_{$i}' size='50'>";
    }
    $form .= "</td></tr>\n";
  }
  $form .= "<tr><th></th><td><input type='submit'></td></tr>\n</table>";
  $form .= "<input type='hidden' name='group' value='{$name_h}'>";
  $form .= "<input type='hidden' name='edit_token' value='{$token}'>";
  $form .= '</form>';
  return $form;
}

/** 自動生成するページ本文 */
function kona3plugins_meta_table_pageBody()
{
  return "#rem(このページは自動で作成されたページです。)\n" .
    "#rem(--- 以下を削除しないでください ---)\n" .
    "#meta_table_show\n" .
    "#attachfiles\n" .
    "#rem(--- ここまで ---)\n";
}

function kona3plugins_meta_table_error($msg)
{
  kona3error('meta_table', kona3plugins_meta_table_h($msg));
}

/**
 * 値の保存とページの作成を、ページ単位のロックの中で直列化して行う。
 * 存在確認 → 凍結確認 → 値の保存 → ページ作成 が同一ロック内。
 * @return string 失敗時はエラー理由、成功時は ''
 */
function kona3plugins_meta_table_saveEntry($page, $values)
{
  $lock = @fopen(KONA3_DIR_CACHE . '/meta_table_' . md5($page) . '.lock', 'c');
  if ($lock === FALSE) {
    return 'Cannot lock';
  }
  if (!flock($lock, LOCK_EX)) {
    fclose($lock);
    return 'Cannot lock';
  }
  try {
    return kona3plugins_meta_table_saveEntryLocked($page, $values);
  } finally {
    flock($lock, LOCK_UN);
    fclose($lock);
  }
}

/** saveEntry の本体 (ページ単位のロックを保持して呼ぶ) */
function kona3plugins_meta_table_saveEntryLocked($page, $values)
{
  $txt = kona3getWikiFile($page, TRUE, '.txt');
  $md = kona3getWikiFile($page, TRUE, '.md');
  $exists = file_exists($txt) || file_exists($md);

  $frozen_msg = lang('This page is frozen. Only administrators can edit it.');
  // 凍結ページは管理者だけが編集できる (編集アクションと同じ権限モデル)
  if ($exists && kona3pageIsFrozen($page) && !kona3isAdmin()) {
    return $frozen_msg;
  }

  // 先に値を保存する。失敗したらページは作らない。
  // 値の保存後にページ作成が失敗してメタだけが残っても、同じ内容を再送信すれば回復できる。
  if (!kona3plugins_meta_table_saveValues($page, $values)) {
    return 'Cannot save values';
  }

  $recover_body = NULL; // DB へ登録するページ本文
  if (!$exists) {
    // ページが無ければ排他的に新規作成する
    $dir = dirname($txt);
    if (!is_dir($dir) && !@mkdir($dir, 0777, TRUE) && !is_dir($dir)) {
      return 'Cannot create directory';
    }
    $body = kona3plugins_meta_table_pageBody();
    $fp = @fopen($txt, 'x');
    if ($fp === FALSE) {
      if (!file_exists($txt) && !file_exists($md)) {
        return 'Cannot save page';
      }
      // 他経路で先に作られていた場合は本文を書き換えない
      if (kona3pageIsFrozen($page) && !kona3isAdmin()) {
        return $frozen_msg;
      }
    } else {
      $written = fwrite($fp, $body) === strlen($body);
      fclose($fp);
      if (!$written) {
        @unlink($txt);
        return 'Cannot save page';
      }
      $recover_body = $body;
    }
  } else if (kona3db_getPageId($page, FALSE) === 0) {
    // 既存ページが DB 未登録のまま値だけ保存された状態。
    // 値の保存 (kona3db_savePageMeta) の時点でページ登録されるため通常は到達しない。
    // ここで本文を読み直して kona3db_writePage で再保存すると、通常編集と競合した
    // 場合に古い本文で上書きする恐れがあるため、再保存はせずエラーにする。
    return 'Cannot register page';
  }
  if ($recover_body !== NULL) {
    $r = kona3db_writePage($page, $recover_body, kona3getUserId());
    if ($r === FALSE || kona3db_getPageId($page, FALSE) === 0) {
      return 'Cannot register page';
    }
  }
  return '';
}

function kona3plugins_meta_table_action()
{
  if (!kona3isLogin()) {
    kona3error('meta_table', lang('Please login.'));
    return;
  }
  if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST' ||
      !kona3_checkEditToken('edit_token')) {
    kona3plugins_meta_table_error('Invalid Token');
    return;
  }
  $group = kona3plugins_meta_table_param('group', '');
  $defs = kona3plugins_meta_table_loadDefs();
  if (!kona3plugins_meta_table_isSafeName($group) || !isset($defs[$group]['fields'])) {
    kona3plugins_meta_table_error('Unknown group');
    return;
  }
  $def = $defs[$group];

  $title = trim(kona3plugins_meta_table_param('title', ''));
  if (!kona3plugins_meta_table_isSafeName($title)) {
    kona3plugins_meta_table_error('Invalid title');
    return;
  }
  $page = $group . '/' . $title;
  $err = kona3validatePageName($page);
  if ($err !== '') {
    kona3plugins_meta_table_error($err);
    return;
  }

  $values = [];
  foreach ($def['fields'] as $i => $f) {
    $v = kona3plugins_meta_table_param("f_{$i}", '');
    if (!empty($def['select'][$f]) && $v !== '' && !in_array($v, $def['select'][$f], TRUE)) {
      kona3plugins_meta_table_error('Invalid value: ' . $f);
      return;
    }
    $values[$f] = $v;
  }

  $err = kona3plugins_meta_table_saveEntry($page, $values);
  if ($err !== '') {
    kona3plugins_meta_table_error($err);
    return;
  }
  header('Location: ' . kona3getPageURL($page));
  exit;
}
