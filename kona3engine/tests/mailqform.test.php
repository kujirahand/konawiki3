<?php
require_once __DIR__ . '/test_common.inc.php';
require_once dirname(__DIR__) . '/kona3parser.inc.php';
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
  strpos($html, 'plugin&name=mailqform') !== false,
  'プラグインアクションURLを出力できる'
);

test_eq(
  __LINE__,
  kona3plugins_mailqform_execute(array()),
  '[usage - #mailqform(to_email,subject,opt...)]',
  '引数なしでは利用方法を返す'
);
