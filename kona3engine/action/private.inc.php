<?php

/** KonaWiki3 private: ページの非公開/公開を切り替える */

require_once dirname(__DIR__) . '/kona3lib.inc.php';
require_once dirname(__DIR__) . '/kona3db.inc.php';

function kona3_action_private()
{
    global $kona3conf;
    $page = $kona3conf["page"];

    // ログインが必要
    if (!kona3isLogin()) {
        $url = kona3getPageURL($page, "login");
        $msg_please_login = lang('Please login.');
        kona3error(
            $page,
            "<div><a href='$url'>$msg_please_login</a></div>"
        );
        exit;
    }
    // 対象ページが存在するか
    $fname = koan3getWikiFileText($page);
    if (!file_exists($fname)) {
        kona3error($page, lang('Page Not Found.'));
        exit;
    }
    $now = kona3db_isPagePrivate($page);

    // GET: 確認画面 (POST フォーム) を表示する (#325 と同じ方式)
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        $token_h = htmlspecialchars(kona3_getEditToken('edit_token'), ENT_QUOTES, 'UTF-8');
        $form_action = htmlspecialchars(kona3getPageURL($page, 'private'), ENT_QUOTES, 'UTF-8');
        $next_state = $now ? '0' : '1';
        $label = $now ? lang('Make Public') : lang('Make Private');
        $label_h = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
        $form = "<form method='post' action='$form_action'>"
            . "<input type='hidden' name='edit_token' value='$token_h'>"
            . "<input type='hidden' name='state' value='$next_state'>"
            . "<input class='pure-button pure-button-primary' type='submit' value='$label_h'>"
            . "</form>";
        return kona3showMessage($label, $form);
    }

    // POST: メソッドとトークンを検証する
    if (!kona3_checkEditToken('edit_token')) {
        kona3error(lang('Invalid Token'), lang('Invalid Token'));
        exit;
    }
    // 明示された state ('1'=非公開 / '0'=公開) で設定する (反転トグルにしない)
    $state = kona3param('state');
    if ($state !== '1' && $state !== '0') {
        kona3error($page, lang('Invalid Token'));
        exit;
    }
    if (!kona3db_setPagePrivate($page, $state === '1')) {
        kona3error($page, 'Failed to save the page meta.');
        exit;
    }
    // ページ表示へ戻る
    header('Location: ' . kona3getPageURL($page));
    exit;
}
