<?php
/** konawiki plugins -- メールでアンケートを送信する
 * [書式] #mailqform(to_email,subject,options...)
 * - 項目名=選択肢1|選択肢2 ... セレクトボックス
 * - @質問=答え ... いたずら送信防止用の質問
 * - ユーザー登録を許可している場合 (allow_add_user)、送信先は管理者 (admin_email) に限る
 * - KonaWiki記法/Markdownのページ、#include で取り込んだページのどちらでも使える
 */

include_once dirname(__DIR__) . '/kona3parser.inc.php';
include_once dirname(__DIR__) . '/kona3parser_md.inc.php';
include_once __DIR__ . '/include.inc.php';

/** リクエストパラメータを文字列で取得する (配列が渡された場合は空文字にする) */
function kona3plugins_mailqform_param($key, $def = '')
{
  $v = kona3param($key, $def);
  if (is_array($v) || is_object($v)) {
    return $def;
  }
  return (string)$v;
}

/** ユーザー登録が可能な設定のとき、送信先が管理者以外なら FALSE を返す */
function kona3plugins_mailqform_canSendTo($to)
{
  if (!kona3getConf('allow_add_user', FALSE)) {
    return TRUE;
  }
  $admin_email = trim((string)kona3getConf('admin_email', ''));
  if ($admin_email === '') {
    return FALSE;
  }
  return strcasecmp(trim($to), $admin_email) === 0;
}

/** フォーム定義が書かれているファイルを、dataフォルダ相対のページ名で返す。
 * #include で取り込み中なら取り込み中のファイル (拡張子付き)、それ以外は現在ページ。 */
function kona3plugins_mailqform_getSource()
{
  global $kona3_include_file_stack, $kona3conf;

  if (!empty($kona3_include_file_stack)) {
    $data = realpath(KONA3_DIR_DATA);
    $real = realpath(end($kona3_include_file_stack));
    if ($data !== false && $real !== false) {
      $data = rtrim($data, '/\\') . DIRECTORY_SEPARATOR;
      if (strpos($real, $data) === 0) {
        $rel = str_replace('\\', '/', substr($real, strlen($data)));
        // enc_pagename 有効時はディスク上の名前がエンコード済みなので、ページ名の形式に戻す
        if (!empty($kona3conf['enc_pagename'])) {
          $rel = implode('/', array_map('urldecode', explode('/', $rel)));
        }
        return $rel;
      }
    }
  }
  return kona3getPage();
}

/** ページ名 (拡張子付きも可) から本文を読み込み、プラグイン定義を含むトークン列を返す */
function kona3plugins_mailqform_loadTokens($src)
{
  $name = kona3plugins_include_normalize_path(str_replace('\\', '/', $src));
  if ($name === false || $name === '') {
    return null;
  }
  $fname = kona3plugins_include_find_wiki_file($name);
  if ($fname === false || kona3db_isFileHidden($fname)) {
    return null;
  }
  $text = kona3lock_load($fname);
  if ($text === false || $text === null) {
    return null;
  }

  $is_md = (strtolower(kona3getFileExt($fname)) === 'md');
  // 拡張子なしで指定されたページは、表示時と同じくメタデータの mode を優先する
  if (kona3stripEditableExt($name) === $name) {
    $meta = kona3db_loadPageMeta($name);
    $mode = (is_array($meta) && isset($meta['mode'])) ? $meta['mode'] : '';
    if ($mode === 'Markdown') {
      $is_md = TRUE;
    } else if ($mode === 'KonaNotation') {
      $is_md = FALSE;
    }
  }

  return kona3plugins_mailqform_parseText($text, $is_md);
}

function kona3plugins_mailqform_parseText($text, $is_md)
{
  if ($is_md) {
    return kona3markdown_parser_parse($text);
  }
  return konawiki_parser_parse($text);
}

/** エラーメッセージを表示する */
function kona3plugins_mailqform_error($key)
{
  $msg = htmlspecialchars(lang($key), ENT_QUOTES, 'UTF-8');
  kona3showMessage(lang('mailqform error'), "<p>{$msg}</p>");
}

function kona3plugins_mailqform_pid($params)
{
  return hash('sha256', implode("\x00", $params));
}

function kona3plugins_mailqform_parse_items($params)
{
  $parsed = array(
    'to' => isset($params[0]) ? $params[0] : '',
    'subject' => isset($params[1]) ? $params[1] : '',
    'items' => array(),
    'spam_q' => null,
    'spam_a' => null,
  );

  foreach (array_slice($params, 2) as $item) {
    if (substr($item, 0, 1) === '@') {
      $spam = explode('=', substr($item, 1), 2);
      $parsed['spam_q'] = $spam[0];
      $parsed['spam_a'] = isset($spam[1]) ? $spam[1] : '';
      continue;
    }

    $name = $item;
    $options = null;
    if (preg_match('/^(.+)=(.+)$/u', $item, $matches)) {
      $name = $matches[1];
      $options = explode('|', $matches[2]);
    }

    $parsed['items'][] = array(
      'name' => $name,
      'options' => $options,
    );
  }

  return $parsed;
}

function kona3plugins_mailqform_build_body($parsed, $values)
{
  $body = '';

  foreach ($parsed['items'] as $index => $item) {
    $value = isset($values[$index]) ? $values[$index] : '';
    $body .= $item['name'] . '=' . $value . "\n";
  }

  return $body;
}

function kona3plugins_mailqform_find_definition($tokens, $pid)
{
  foreach ($tokens as $token) {
    if (!isset($token['cmd'], $token['text'], $token['params'])) {
      continue;
    }
    if ($token['cmd'] !== 'plugin' || $token['text'] !== 'mailqform') {
      continue;
    }
    if (kona3plugins_mailqform_pid($token['params']) === $pid) {
      return $token['params'];
    }
  }

  return null;
}

function kona3plugins_mailqform_execute($params)
{
  if (count($params) < 2) {
    return '[usage - #mailqform(to_email,subject,opt...)]';
  }

  // 静的サイトではフォームを送信できないので、案内だけを表示する
  if (function_exists('kona3static_isStaticMode') && kona3static_isStaticMode()) {
    $msg = htmlspecialchars(lang('mailqform static'), ENT_QUOTES, 'UTF-8');
    return "<div class='mailqform-static'>{$msg}</div>";
  }

  $parsed = kona3plugins_mailqform_parse_items($params);
  $pid = kona3plugins_mailqform_pid($params);
  $page = kona3getPage();
  $src = htmlspecialchars(kona3plugins_mailqform_getSource(), ENT_QUOTES, 'UTF-8');
  $action = htmlspecialchars(
    kona3getPageURL($page, 'plugin', '', 'name=mailqform'),
    ENT_QUOTES,
    'UTF-8'
  );

  $form = "<form action='{$action}' method='post'><table>";

  foreach ($parsed['items'] as $index => $item) {
    $no = $index + 1;
    $name = htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8');
    $default = kona3plugins_mailqform_param("mfi{$no}", '');
    $default_escaped = htmlspecialchars($default, ENT_QUOTES, 'UTF-8');

    $form .= "<tr><th>{$name}</th>";
    if ($item['options'] !== null) {
      $form .= "<td><select name='mfi{$no}'>";
      foreach ($item['options'] as $option) {
        $option_escaped = htmlspecialchars($option, ENT_QUOTES, 'UTF-8');
        $selected = ($option === $default) ? ' selected' : '';
        $form .= "<option value='{$option_escaped}'{$selected}>{$option_escaped}</option>";
      }
      $form .= '</select></td>';
    } else {
      $form .= "<td><input type='text' name='mfi{$no}' size='50' value='{$default_escaped}'></td>";
    }
    $form .= "</tr>\n";
  }

  if ($parsed['spam_q'] !== null) {
    $question = htmlspecialchars($parsed['spam_q'], ENT_QUOTES, 'UTF-8');
    $form .= "<tr><th>*</th><td>{$question}<br>";
    $form .= "<input type='text' name='mfii'></td></tr>";
  }

  $form .= "<tr><th></th><td><input type='submit'></td></tr>";
  $form .= '</table>';
  $form .= "<input type='hidden' name='pid' value='{$pid}'>";
  $form .= "<input type='hidden' name='src' value='{$src}'>";
  $form .= '</form>';

  return $form;
}

function kona3plugins_mailqform_action()
{
  $page = kona3getPage();
  $pid = kona3plugins_mailqform_param('pid', '');
  $src = kona3plugins_mailqform_param('src', '');
  if ($src === '') {
    $src = $page;
  }

  $tokens = kona3plugins_mailqform_loadTokens($src);
  if ($tokens === null) {
    kona3plugins_mailqform_error('mailqform load error');
    return;
  }

  $params = kona3plugins_mailqform_find_definition($tokens, $pid);
  if ($params === null || count($params) < 2) {
    kona3plugins_mailqform_error('mailqform not found');
    return;
  }

  $parsed = kona3plugins_mailqform_parse_items($params);

  $to = $parsed['to'];
  if (strpos($to, '@') === false || preg_match('/[\r\n]/', $to)) {
    kona3plugins_mailqform_error('mailqform invalid to');
    return;
  }

  // ユーザー登録が可能な場合、第三者へのメール送信に悪用されないよう管理者宛てに限る
  if (!kona3plugins_mailqform_canSendTo($to)) {
    kona3plugins_mailqform_error('mailqform admin only');
    return;
  }

  if ($parsed['spam_q'] !== null &&
      kona3plugins_mailqform_param('mfii', '') !== $parsed['spam_a']) {
    kona3plugins_mailqform_error('mailqform spam error');
    return;
  }

  $values = array();
  foreach ($parsed['items'] as $index => $item) {
    $no = $index + 1;
    $values[] = kona3plugins_mailqform_param("mfi{$no}", '');
  }

  $body = kona3plugins_mailqform_build_body($parsed, $values);
  if (!kona3lib_send_email($to, $parsed['subject'], $body)) {
    kona3plugins_mailqform_error('mailqform send error');
    return;
  }

  $back = htmlspecialchars(kona3getPageURL($page), ENT_QUOTES, 'UTF-8');
  $msg_sent = htmlspecialchars(lang('mailqform sent'), ENT_QUOTES, 'UTF-8');
  $msg_back = htmlspecialchars(lang('mailqform back'), ENT_QUOTES, 'UTF-8');
  $html = "<div class='column'>{$msg_sent}";
  $html .= "<br><a href='{$back}'>[{$msg_back}]</a></div>";
  kona3showMessage(lang('mailqform sent title'), $html);
}
