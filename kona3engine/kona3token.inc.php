<?php
// 編集トークン (CSRF) 関連の関数群。kona3lib.inc.php から切り出した (#428 R4)

// -----------------------------------------------
// CSRF token functions
// -----------------------------------------------
function kona3_getEditTokenKeyName($key)
{
    return "konawiki3_edit_token::{$key}";
}

function kona3_getEditTokenForceUpdate($key = 'default')
{
    $snameKey = kona3_getEditTokenKeyName($key);
    $snameTime = kona3_getEditTokenKeyName("{$key}.time");
    // generate new token
    $token = bin2hex(random_bytes(128));
    $_SESSION[$snameKey] = $token;
    $_SESSION[$snameTime] = time();
    return $_SESSION[$snameKey];
}

function kona3_getEditToken($key = 'default', $update = FALSE)
{
    $snameKey = kona3_getEditTokenKeyName($key);
    $snameTime = kona3_getEditTokenKeyName("{$key}.time");
    $limit = 60 * 60 * 24; // 1day

    // force update?
    if ($update) {
        return kona3_getEditTokenForceUpdate($key);
    }

    // check empty
    if (empty($_SESSION[$snameKey])) {
        return kona3_getEditTokenForceUpdate($key);
    }

    // check expire
    $time = isset($_SESSION[$snameTime]) ? $_SESSION[$snameTime] : time();
    if (time() - $time >  $limit) {
        return kona3_getEditTokenForceUpdate($key);
    }

    return $_SESSION[$snameKey];
}

// トークン検証の結果を理由付きで返す (#132)
// 戻り値: 'ok' | 'no_session_token' | 'no_post_token' | 'mismatch'
// - no_session_token: セッション側にトークンがない (セッション切れ等で、
//   フォームを開いたときのセッションが失われている)
// - no_post_token: 送信データ (POST、なければ GET) にトークンが
//   含まれていない (古いフォームやトークンなしの送信)
// - mismatch: トークンが一致しない (別のタブでフォームを開き直して
//   トークンが更新された、期限切れで再発行された等)
function kona3_checkEditTokenReason($key = 'default')
{
    $sname = kona3_getEditTokenKeyName($key);
    $sessionValue = isset($_SESSION[$sname]) && is_string($_SESSION[$sname])
        ? trim($_SESSION[$sname]) : '';
    if ($sessionValue === '') {
        return 'no_session_token';
    }
    $postRaw = kona3post($key, '');
    $postValue = is_string($postRaw) ? trim($postRaw) : '';
    if ($postValue === '') {
        // GETリンクでトークンを渡す画面もあるため、POSTになければGETも見る (#46)。
        // 履歴の表示/削除リンク (kona3db_getPageHistory が生成) や
        // ユーザー一覧のリンクは GET で edit_token を渡す設計で、
        // #126 では GET も照合していたが、#132 の理由付き化で
        // POST のみに後退し、履歴削除リンクが常に Invalid Token に
        // なっていた。POST を優先し、値が送られた場合だけ GET を使う。
        $getRaw = isset($_GET[$key]) ? $_GET[$key] : '';
        $postValue = is_string($getRaw) ? trim($getRaw) : '';
    }
    if ($postValue === '') {
        return 'no_post_token';
    }
    return hash_equals($sessionValue, $postValue) ? 'ok' : 'mismatch';
}

function kona3_checkEditToken($key = 'default')
{
    return kona3_checkEditTokenReason($key) === 'ok';
}

function kona3_getEditTokenForm($page = 'default', $action = 'edit', $label = 'Edit', $style = '')
{
    // style
    if ($style !== '') {
        $style = "style='$style'";
    }
    // get token
    $edit_token = kona3_getEditToken("edit_token");
    $url = kona3getPageURL($page, $action);
    // html
    $html = implode("\n", [
        "<form method='POST' action='$url'>",
        "<input type='hidden' name='edit_token' value='$edit_token'>",
        "<input type='submit' class='pure-button pure-button-primary' value='$label' $style>",
        "</form>",
    ]);
    return $html;
}
