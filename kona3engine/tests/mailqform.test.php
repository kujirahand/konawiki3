<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(__DIR__) . '/kona3parser.inc.php';
require_once dirname(__DIR__) . '/kona3static.inc.php';
require_once dirname(__DIR__) . '/plugins/mailqform.inc.php';

$params = array(
  'info@nadesi.com',
  'なでしこアンケート',
  'ニックネーム',
  '性別=男|女',
  '年齢',
  '職業',
  'ダウンロード=はじめて|2回目|3回以上',
  '感想',
  '感想を公開しても=良い|NG',
  '@カタカナで「なでしこ」と記入ください=ナデシコ',
);

$parsed = kona3plugins_mailqform_parse_items($params);
test_eq(__LINE__, $parsed['to'], 'info@nadesi.com', '送信先を取得できる');
test_eq(__LINE__, $parsed['subject'], 'なでしこアンケート', '件名を取得できる');
test_eq(__LINE__, count($parsed['items']), 7, 'アンケート項目数を取得できる');
test_eq(__LINE__, $parsed['items'][1]['options'], array('男', '女'), '選択肢を取得できる');
test_eq(__LINE__, $parsed['items'][0]['options'], null, '通常項目の選択肢はnull');
test_eq(
  __LINE__,
  $parsed['spam_q'],
  'カタカナで「なでしこ」と記入ください',
  'スパム対策の質問を取得できる'
);
test_eq(__LINE__, $parsed['spam_a'], 'ナデシコ', 'スパム対策の回答を取得できる');

$pid = kona3plugins_mailqform_pid($params);
test_eq(
  __LINE__,
  $pid,
  kona3plugins_mailqform_pid($params),
  '同じ定義ではPIDが安定している'
);

$changed_params = $params;
$changed_params[2] = 'お名前';
test_assert(
  __LINE__,
  $pid !== kona3plugins_mailqform_pid($changed_params),
  '項目が変わるとPIDも変わる'
);

$body = kona3plugins_mailqform_build_body(
  $parsed,
  array('太郎', '男', '30', '会社員', 'はじめて', '感想です', '良い')
);
$expected_body =
  "ニックネーム=太郎\n" .
  "性別=男\n" .
  "年齢=30\n" .
  "職業=会社員\n" .
  "ダウンロード=はじめて\n" .
  "感想=感想です\n" .
  "感想を公開しても=良い\n";
test_eq(__LINE__, $body, $expected_body, 'メール本文を項目順に作成できる');

$second_params = $params;
$second_params[1] = '二つ目のアンケート';
$page_text =
  '#mailqform(' . implode(',', $params) . ')' . "\n" .
  '#mailqform(' . implode(',', $second_params) . ')' . "\n";
$tokens = konawiki_parser_parse($page_text);

test_eq(
  __LINE__,
  kona3plugins_mailqform_find_definition(
    $tokens,
    kona3plugins_mailqform_pid($second_params)
  ),
  $second_params,
  'PIDに一致する二つ目の定義を取得できる'
);
test_eq(
  __LINE__,
  kona3plugins_mailqform_find_definition($tokens, 'unknown-pid'),
  null,
  '不明なPIDではnullを返す'
);

global $kona3conf;
$kona3conf['page'] = 'MailQFormTest';
$html = kona3plugins_mailqform_execute($params);

test_assert(__LINE__, strpos($html, '<form') !== false, 'フォームを出力できる');
test_assert(__LINE__, strpos($html, "name='mfii'") !== false, 'スパム対策入力欄を出力できる');
test_assert(__LINE__, strpos($html, "name='mfi1'") !== false, '最初の入力欄を出力できる');
test_assert(__LINE__, strpos($html, '<select') !== false, '性別の選択欄を出力できる');
test_assert(
  __LINE__,
  strpos($html, "value='" . kona3plugins_mailqform_pid($params) . "'") !== false,
  '定義PIDを隠しフィールドへ出力できる'
);
test_assert(
  __LINE__,
  strpos($html, 'plugin&amp;name=mailqform') !== false,
  'プラグインアクションURLを出力できる'
);

test_eq(
  __LINE__,
  kona3plugins_mailqform_execute(array()),
  '[usage - #mailqform(to_email,subject,opt...)]',
  '引数なしでは利用方法を返す'
);

// ---------------------------------------------------------------
// 送信処理 (kona3plugins_mailqform_action) のテスト
// kona3showMessage は static_mode では例外を投げるので、それで表示内容を確認する
// ---------------------------------------------------------------
function mailqform_test_action($post)
{
  global $kona3conf;
  $_REQUEST = $post;
  $kona3conf['static_mode'] = TRUE;
  try {
    kona3plugins_mailqform_action();
    $res = '(no message)';
  } catch (Kona3StaticException $e) {
    $res = $e->getMessage();
  }
  $kona3conf['static_mode'] = FALSE;
  $_REQUEST = array();
  return $res;
}

function mailqform_test_has($haystack, $key)
{
  return strpos($haystack, lang($key)) !== FALSE;
}

$admin_params = $params;
$admin_params[0] = 'admin@nadesi.com';
$def_kona = '#mailqform(' . implode(',', $params) . ')';
$def_admin = '#mailqform(' . implode(',', $admin_params) . ')';
$def_md = '!!mailqform(' . implode(',', $params) . ')';
kona3lock_save(KONA3_DIR_DATA . '/MailQFormTest.txt', "テスト\n{$def_kona}\n{$def_admin}\n");
kona3lock_save(KONA3_DIR_DATA . '/MailQFormMd.md', "# テスト\n\n{$def_md}\n");
@mkdir(KONA3_DIR_DATA . '/sub', 0777, true);
kona3lock_save(KONA3_DIR_DATA . '/sub/Parts.txt', "{$def_kona}\n");

$kona3conf['page'] = 'MailQFormTest';
$kona3conf['admin_email'] = 'admin@nadesi.com';
$pid = kona3plugins_mailqform_pid($params);
$pid_admin = kona3plugins_mailqform_pid($admin_params);
$ok_post = array('pid' => $pid, 'mfii' => 'ナデシコ', 'mfi1' => '太郎');

// 1. ユーザー登録が可能な設定では、管理者以外へは送信しない
$kona3conf['allow_add_user'] = TRUE;
test_assert(__LINE__, mailqform_test_has(mailqform_test_action($ok_post), 'mailqform admin only'),
  'ユーザー登録可能な設定で管理者以外宛てなら送信しない');
test_eq(__LINE__, kona3plugins_mailqform_canSendTo('ADMIN@nadesi.com'), TRUE,
  '管理者宛ては大文字小文字を区別せず許可');
test_eq(__LINE__, kona3plugins_mailqform_canSendTo('info@nadesi.com'), FALSE,
  '管理者以外宛ては拒否');
$r = mailqform_test_action(array('pid' => $pid_admin, 'mfii' => 'ちがう'));
test_assert(__LINE__, !mailqform_test_has($r, 'mailqform admin only'), '管理者宛ては制限されない');
test_assert(__LINE__, mailqform_test_has($r, 'mailqform spam error'), '管理者宛てでも防止回答は検査する');
$kona3conf['allow_add_user'] = FALSE;
test_eq(__LINE__, kona3plugins_mailqform_canSendTo('info@nadesi.com'), TRUE,
  'ユーザー登録不可なら管理者以外宛ても許可');
test_assert(__LINE__, mailqform_test_has(mailqform_test_action(array('pid' => $pid, 'mfii' => 'x')), 'mailqform spam error'),
  'ユーザー登録不可なら制限されず、防止回答の検査へ進む');
foreach (array('ja', 'en') as $lang_code) {
  $lang_data = array();
  include dirname(__DIR__) . "/lang/{$lang_code}.inc.php";
  test_assert(__LINE__, !empty($lang_data['mailqform admin only']), "{$lang_code}: 管理者限定メッセージがある");
}
$lang_data = null;

// 2. 配列でパラメータを渡されても落ちない
$_REQUEST = array('mfi1' => array('x'));
$html = kona3plugins_mailqform_execute($params);
test_assert(__LINE__, strpos($html, "name='mfi1' size='50' value=''") !== false, '配列の初期値は空として扱う');
$_REQUEST = array();
test_eq(__LINE__, kona3plugins_mailqform_build_body(
  kona3plugins_mailqform_parse_items(array('a@b', 's', '名前')),
  array(kona3plugins_mailqform_param('none'))), "名前=\n", 'paramは文字列を返す');
test_assert(__LINE__, mailqform_test_has(
  mailqform_test_action(array('pid' => array($pid), 'mfii' => array('ナデシコ'))), 'mailqform not found'),
  '配列のpidは無効として扱う');

// 3. Markdownのページでも定義を見つけられる
$kona3conf['page'] = 'MailQFormMd';
test_assert(__LINE__, mailqform_test_has(mailqform_test_action(array('pid' => $pid, 'mfii' => 'x')), 'mailqform spam error'),
  'Markdownページの定義を見つけて防止回答の検査へ進む');
test_assert(__LINE__, kona3plugins_mailqform_find_definition(
  kona3plugins_mailqform_parseText("{$def_md}\n", TRUE), $pid) === $params,
  'Markdownのトークンから定義を取得できる');

// 4. #include で取り込んだページの定義を見つけられる
$kona3conf['page'] = 'MailQFormTest';
global $kona3_include_file_stack;
$kona3_include_file_stack = array(KONA3_DIR_DATA . '/sub/Parts.txt');
test_eq(__LINE__, kona3plugins_mailqform_getSource(), 'sub/Parts.txt', '取り込み中のファイルを送信元にする');
$html = kona3plugins_mailqform_execute($params);
test_assert(__LINE__, strpos($html, "name='src' value='sub/Parts.txt'") !== false, '送信元を隠しフィールドに出力する');
$kona3_include_file_stack = array();
test_eq(__LINE__, kona3plugins_mailqform_getSource(), 'MailQFormTest', '通常は現在ページを送信元にする');
$kona3conf['page'] = 'Other';
test_assert(__LINE__, mailqform_test_has(
  mailqform_test_action(array('pid' => $pid, 'src' => 'sub/Parts.txt', 'mfii' => 'x')), 'mailqform spam error'),
  '取り込み元ページの定義を見つけられる');
test_assert(__LINE__, mailqform_test_has(
  mailqform_test_action(array('pid' => $pid, 'src' => '../private/x', 'mfii' => 'x')), 'mailqform load error'),
  'dataフォルダ外の送信元は読み込まない');
test_assert(__LINE__, mailqform_test_has(
  mailqform_test_action(array('pid' => $pid, 'src' => '.meta/x.json')), 'mailqform load error'),
  '隠しファイルの送信元は読み込まない');

// 静的モードではフォームを出力しない
$kona3conf['static_mode'] = TRUE;
$html = kona3plugins_mailqform_execute($params);
$kona3conf['static_mode'] = FALSE;
test_assert(__LINE__, strpos($html, '<form') === false && strpos($html, 'mailqform-static') !== false,
  '静的モードではフォームの代わりに案内を表示する');

// 他のテスト (静的ビルド等) に影響しないよう、作成したページを削除する
@unlink(KONA3_DIR_DATA . '/MailQFormTest.txt');
@unlink(KONA3_DIR_DATA . '/MailQFormMd.md');
@unlink(KONA3_DIR_DATA . '/sub/Parts.txt');
@rmdir(KONA3_DIR_DATA . '/sub');
$kona3conf['page'] = 'FrontPage';
unset($kona3conf['admin_email'], $kona3conf['allow_add_user']);
