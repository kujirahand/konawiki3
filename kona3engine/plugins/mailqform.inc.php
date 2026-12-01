<?php
/** konawiki plugins -- メールでアンケートを送信する
 * [書式] #mailqform(to_email,subject,options...)
 */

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

  $parsed = kona3plugins_mailqform_parse_items($params);
  $pid = kona3plugins_mailqform_pid($params);
  $page = kona3getPage();
  $action = 'index.php?' . urlencode($page) . '&plugin&name=mailqform';

  $form = "<form action='{$action}' method='post'><table>";

  foreach ($parsed['items'] as $index => $item) {
    $no = $index + 1;
    $name = htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8');
    $default = kona3param("mfi{$no}", '');
    $default_escaped = htmlspecialchars($default, ENT_QUOTES, 'UTF-8');

    $form .= "<tr><th>{$name}</th>";
    if ($item['options'] !== null) {
      $form .= "<td><select name='mfi{$no}' rows='1'>";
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
  $form .= '</form>';

  return $form;
}

function kona3plugins_mailqform_action()
{
  $page = kona3getPage();
  $pid = kona3param('pid', '');
  $fname = koan3getWikiFileText($page);
  $text = kona3lock_load($fname);

  if ($text === false) {
    kona3showMessage('エラー', '<p>アンケートの定義を読み込めませんでした。</p>');
    return;
  }

  $tokens = konawiki_parser_parse($text);
  $params = kona3plugins_mailqform_find_definition($tokens, $pid);

  if ($params === null || count($params) < 2) {
    kona3showMessage('エラー', '<p>アンケートの定義が見つかりませんでした。</p>');
    return;
  }

  $parsed = kona3plugins_mailqform_parse_items($params);

  if ($parsed['spam_q'] !== null &&
      kona3param('mfii', '') !== $parsed['spam_a']) {
    kona3showMessage('エラー', '<p>いたずら送信防止用の質問に正しく回答してください。</p>');
    return;
  }

  $to = $parsed['to'];
  if (strpos($to, '@') === false || preg_match('/[\r\n]/', $to)) {
    kona3showMessage('エラー', '<p>送信先メールアドレスが正しくありません。</p>');
    return;
  }

  $values = array();
  foreach ($parsed['items'] as $index => $item) {
    $no = $index + 1;
    $values[] = kona3param("mfi{$no}", '');
  }

  $body = kona3plugins_mailqform_build_body($parsed, $values);
  if (!kona3lib_send_email($to, $parsed['subject'], $body)) {
    kona3showMessage(
      'エラー',
      '<p>メールを送信できません。サーバーのメール設定を確認してください。</p>'
    );
    return;
  }

  $back = htmlspecialchars(kona3getPageURL($page), ENT_QUOTES, 'UTF-8');
  $html = "<div class='column'>送信しました。ありがとうございます。";
  $html .= "<br><a href='{$back}'>[戻る]</a></div>";
  kona3showMessage('送信完了', $html);
}
