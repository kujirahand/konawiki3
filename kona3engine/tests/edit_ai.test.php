<?php
require_once __DIR__ . '/test_common.inc.php';
require_once KONA3_DIR_ENGINE . '/action/edit.inc.php';

// --- AIモデル名検証機能のテスト ---

// 1. OpenAIプロバイダーで有効なモデルを指定した場合
$model = kona3edit_ai_get_validated_model('gpt-6-luna', 'OpenAI');
test_eq(__LINE__, $model, 'gpt-6-luna', "OpenAI: 有効なモデル 'gpt-6-luna' はそのまま許可される");

$model = kona3edit_ai_get_validated_model('gpt-6.1-sol', 'OpenAI');
test_eq(__LINE__, $model, 'gpt-6.1-sol', "OpenAI: 有効なモデル 'gpt-6.1-sol' はそのまま許可される");

// 2. OpenAIプロバイダーで無効なモデル（未許可のモデルや悪意あるパラメータ）を指定した場合
$model = kona3edit_ai_get_validated_model('gpt-4-expensive-model', 'OpenAI');
$default_model = kona3getConf('openai_apikey_model', 'gpt-6-luna');
test_eq(__LINE__, $model, $default_model, "OpenAI: 無効なモデルが指定された場合はデフォルトモデル（{$default_model}）にフォールバックされる");

$model = kona3edit_ai_get_validated_model('random-string-123', 'OpenAI');
test_eq(__LINE__, $model, $default_model, "OpenAI: ランダムな文字列が指定された場合もデフォルトモデルにフォールバックされる");

// 3. OpenAIプロバイダーで空文字を指定した場合
$model = kona3edit_ai_get_validated_model('', 'OpenAI');
test_eq(__LINE__, $model, $default_model, "OpenAI: 空文字を指定した場合はデフォルトモデルが選択される");

// 3.5 互換性: 旧モデル名を指定した場合は新デフォルトにフォールバックされる
$model = kona3edit_ai_get_validated_model('gpt-4o-mini', 'OpenAI');
test_eq(__LINE__, $model, 'gpt-6-luna', "OpenAI: 旧モデル 'gpt-4o-mini' は新デフォルトにフォールバックされる");

$model = kona3edit_ai_get_validated_model('gpt-5', 'OpenAI');
test_eq(__LINE__, $model, 'gpt-6-luna', "OpenAI: 旧モデル 'gpt-5' は新デフォルトにフォールバックされる");

// 3.6 互換性: 設定ファイルに旧モデル名が残っている場合も新デフォルトが使われる
$old_conf_model = isset($kona3conf['openai_apikey_model']) ? $kona3conf['openai_apikey_model'] : null;
$kona3conf['openai_apikey_model'] = 'gpt-4o-mini';
$model = kona3edit_ai_get_validated_model('', 'OpenAI');
test_eq(__LINE__, $model, 'gpt-6-luna', "OpenAI: 設定に旧モデル名が残っていても新デフォルトが選択される");
$model = kona3edit_ai_get_validated_model('gpt-4-expensive-model', 'OpenAI');
test_eq(__LINE__, $model, 'gpt-6-luna', "OpenAI: 設定に旧モデル名が残っていても無効なモデルのフォールバック先は新デフォルトになる");
if ($old_conf_model === null) {
    unset($kona3conf['openai_apikey_model']);
} else {
    $kona3conf['openai_apikey_model'] = $old_conf_model;
}

// 3.7 設定の選択肢にあるモデルはすべて許可される
$conf_items_for_ai = kona3conf_getConfigItems();
foreach ($conf_items_for_ai['AI']['openai_apikey_model']['items'] as $item_model) {
    $model = kona3edit_ai_get_validated_model($item_model, 'OpenAI');
    test_eq(__LINE__, $model, $item_model, "OpenAI: 選択肢のモデル '{$item_model}' は許可される");
}

// 4. OpenRouterプロバイダーで任意のモデルを指定した場合
$model = kona3edit_ai_get_validated_model('openai/gpt-6-luna', 'OpenRouter');
test_eq(__LINE__, $model, 'openai/gpt-6-luna', "OpenRouter: 任意のモデル名はそのまま許可される");

$model = kona3edit_ai_get_validated_model('anthropic/claude-sonnet-5.5', 'OpenRouter');
test_eq(__LINE__, $model, 'anthropic/claude-sonnet-5.5', "OpenRouter: 別の任意のモデル名も許可される");

// 5. OpenRouterプロバイダーで空文字を指定した場合のフォールバック
$model = kona3edit_ai_get_validated_model('', 'OpenRouter');
$expected_or_model = kona3getConf('openrouter_model', '');
if ($expected_or_model === '') {
    $expected_or_model = 'openrouter/free';
}
test_eq(__LINE__, $model, $expected_or_model, "OpenRouter: 空文字指定時は設定のデフォルトかフリーモデル（{$expected_or_model}）にフォールバックされる");

$old_provider = isset($kona3conf['openai_provider']) ? $kona3conf['openai_provider'] : null;
$old_openai_key = isset($kona3conf['openai_apikey']) ? $kona3conf['openai_apikey'] : null;
$old_openrouter_key = isset($kona3conf['openrouter_apikey']) ? $kona3conf['openrouter_apikey'] : null;
$old_openrouter_model = isset($kona3conf['openrouter_model']) ? $kona3conf['openrouter_model'] : null;

$kona3conf['openai_provider'] = 'none';
$kona3conf['openai_apikey'] = '';
$kona3conf['openrouter_apikey'] = 'or-test-key';
$kona3conf['openrouter_model'] = 'openrouter/test-model';
$settings = kona3edit_ai_get_provider_settings();
test_eq(__LINE__, $settings['provider'], 'OpenRouter', "AI表示判定: provider未指定でもOpenRouterキーがあればOpenRouterとして扱う");
test_eq(__LINE__, $settings['enabled'], TRUE, "AI表示判定: OpenRouterキーのみでAI機能を有効にする");
test_eq(__LINE__, $settings['default_model'], 'openrouter/test-model', "AI表示判定: OpenRouterモデルを既定モデルにする");

$edit_template = file_get_contents(KONA3_DIR_ENGINE . '/template/edit.html');
test_assert(__LINE__, strpos($edit_template, '{{$ai_edit_conf_url}}') !== FALSE, "AI編集画面: AI設定編集リンクが表示される");
test_assert(__LINE__, strpos($edit_template, '{{\'Edit AI Config\' | lang}}') !== FALSE, "AI編集画面: AI設定編集リンクの文言が翻訳キーを使う");
test_assert(__LINE__, strpos($edit_template, 'https://kujirahand.com/konawiki3/index.php?AI') !== FALSE, "AI編集画面: AIヘルプリンクが表示される");
test_assert(__LINE__, strpos($edit_template, 'target="_blank"') !== FALSE, "AI編集画面: AIヘルプリンクは新規ウィンドウで開く");
test_assert(__LINE__, strpos($edit_template, '>?</a>') !== FALSE, "AI編集画面: AIヘルプリンクは疑問符で表示される");
test_assert(__LINE__, strpos($edit_template, 'id="editor_shortcut_temp_save"') !== FALSE, "編集画面: 一時保存ショートカット設定をJSへ渡す");
test_assert(__LINE__, strpos($edit_template, 'id="editor_shortcut_new"') !== FALSE, "編集画面: 新規ショートカット設定をJSへ渡す");
test_assert(__LINE__, strpos($edit_template, '{{$editor_shortcut_temp_save}}') !== FALSE, "編集画面: 一時保存ショートカットをヘルプに表示する");
test_assert(__LINE__, strpos($edit_template, '{{$editor_shortcut_new}}') !== FALSE, "編集画面: 新規ショートカットをヘルプに表示する");
test_assert(__LINE__, strpos($edit_template, 'id="ai_shortcut_user_prompt1"') !== FALSE, "AI編集画面: USER_PROMPT1ショートカット設定をJSへ渡す");
test_assert(__LINE__, strpos($edit_template, 'id="ai_shortcut_user_prompt2"') !== FALSE, "AI編集画面: USER_PROMPT2ショートカット設定をJSへ渡す");
test_assert(__LINE__, strpos($edit_template, 'id="ai_model"') === FALSE, "AI編集画面: モデル入力UIは表示しない");
test_assert(__LINE__, strpos($edit_template, 'for="ai_model"') === FALSE, "AI編集画面: モデル入力ラベルは表示しない");

$admin_conf_template = file_get_contents(KONA3_DIR_ENGINE . '/template/admin_conf.html');
test_assert(__LINE__, strpos($admin_conf_template, 'id="conf_category_{{$category}}"') !== FALSE, "設定画面: カテゴリ見出しにアンカーを付与する");

$edit_action = file_get_contents(KONA3_DIR_ENGINE . '/action/edit.inc.php');
test_assert(__LINE__, strpos($edit_action, '# USER_PROMPT1') !== FALSE, "AIひな形新規作成: USER_PROMPT1を含める");
test_assert(__LINE__, strpos($edit_action, '# USER_PROMPT2') !== FALSE, "AIひな形新規作成: USER_PROMPT2を含める");

$edit_js = file_get_contents(KONA3_DIR_ENGINE . '/resource/edit.js');
$edit_ai_core_js = file_get_contents(KONA3_DIR_ENGINE . '/resource/edit_ai_core.js');
$edit_shortcut_core_js = file_get_contents(KONA3_DIR_ENGINE . '/resource/edit_shortcut_core.js');
test_assert(__LINE__, strpos($edit_ai_core_js, 'function aiNormalizeJsonRow') !== FALSE, "AI結果表示: JSONキー正規化関数がある");
test_assert(__LINE__, strpos($edit_ai_core_js, "'ErrorLocation'") !== FALSE, "AI結果表示: ErrorLocationキーをngとして扱う");
test_assert(__LINE__, strpos($edit_ai_core_js, "'Correction'") !== FALSE, "AI結果表示: Correctionキーをokとして扱う");
test_assert(__LINE__, strpos($edit_ai_core_js, "'Reason'") !== FALSE, "AI結果表示: Reasonキーをdescとして扱う");
test_assert(__LINE__, strpos($edit_js, "getShortcutValue('editor_shortcut_temp_save')") !== FALSE, "編集ショートカット: 一時保存は設定値を使う");
test_assert(__LINE__, strpos($edit_js, "getShortcutValue('editor_shortcut_new')") !== FALSE, "編集ショートカット: 新規は設定値を使う");
test_assert(__LINE__, strpos($edit_shortcut_core_js, "Boolean(e.altKey) !== wantsAlt") !== FALSE, "AIショートカット: 余分なAltキーを許可しない");
test_assert(__LINE__, strpos($edit_shortcut_core_js, "Boolean(e.shiftKey) !== wantsShift") !== FALSE, "AIショートカット: 余分なShiftキーを許可しない");
test_assert(__LINE__, strpos($edit_shortcut_core_js, "if (wantsCtrl && wantsMeta)") !== FALSE, "AIショートカット: CtrlとMetaの同時指定は無効にする");
test_assert(__LINE__, strpos($edit_shortcut_core_js, "if (e.ctrlKey && e.metaKey)") !== FALSE, "AIショートカット: Ctrl代替のCmdとCtrlの同時押しは許可しない");

$ja_rephrase_prompt = file_get_contents(KONA3_DIR_ENGINE . '/template/prompt/ja/rephrase.md');
test_assert(__LINE__, strpos($ja_rephrase_prompt, '__INSTRUCTION__') !== FALSE, "AI標準プロンプト: 言い換えは指示の差し込み変数を持つ");
test_assert(__LINE__, strpos($ja_rephrase_prompt, '__TEXT__') !== FALSE, "AI標準プロンプト: 言い換えは対象テキストの差し込み変数を持つ");

$ai_post_start = strpos($edit_js, 'function aiPost');
$ai_post_end = strpos($edit_js, 'function aiInsertDirect');
$ai_post_body = ($ai_post_start !== FALSE && $ai_post_end !== FALSE) ? substr($edit_js, $ai_post_start, $ai_post_end - $ai_post_start) : '';
test_assert(__LINE__, $ai_post_body !== '', "AI実行: aiPost関数の範囲を取得できる (#364)");
test_assert(__LINE__, strpos($ai_post_body, "aiPaneSet(true, true)") !== FALSE, "AI実行: 結果表示時にAIパネルを強制表示する (#364, #378)");
test_assert(__LINE__, strpos($ai_post_body, "closeEditDrawer()") !== FALSE, "AI実行: ドロワーを閉じて本文を見えるようにする (#378)");
test_assert(__LINE__, strpos($ai_post_body, "openToolPanel('#ai_div')") === FALSE, "AI実行: トグル動作のopenToolPanelでパネルを閉じない (#364)");

if ($old_provider === null) {
    unset($kona3conf['openai_provider']);
} else {
    $kona3conf['openai_provider'] = $old_provider;
}
if ($old_openai_key === null) {
    unset($kona3conf['openai_apikey']);
} else {
    $kona3conf['openai_apikey'] = $old_openai_key;
}
if ($old_openrouter_key === null) {
    unset($kona3conf['openrouter_apikey']);
} else {
    $kona3conf['openrouter_apikey'] = $old_openrouter_key;
}
if ($old_openrouter_model === null) {
    unset($kona3conf['openrouter_model']);
} else {
    $kona3conf['openrouter_model'] = $old_openrouter_model;
}

echo "edit_ai.test.php: ALL OK\n";
