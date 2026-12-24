<?php
// メール送信と Discord 通知の関数群。kona3lib.inc.php から切り出した (#428 R4)

// 戻り値: TRUE=送信を試みた, FALSE=送信設定が未完了のため送信しなかった
// (admin_email が未設定または初期値のままでは送信しない。その場合に
// 呼び出し側が無言で「送信しました」と案内しないよう、結果を返す)
function kona3lib_send_email($to, $subject, $email_body)
{
    $admin_email = kona3getConf('admin_email', '');
    if ($admin_email == '' || $admin_email == 'admin@example.com') {
        return FALSE;
    }
    $headers = "From: $admin_email";
    @mb_send_mail($to, $subject, $email_body, $headers);
    //
    // 送信したことを記録する
    $db = database_get();
    $stmt = $db->prepare(
        'INSERT INTO email_logs (mailto, body, title, ctime) ' .
            'VALUES(?, ?,?,?)'
    );
    $stmt->execute([$to, $email_body, $subject, time()]);
    return TRUE;
}

function kona3lib_send_email_to_admin($subject, $email_body)
{
    $admin_email = kona3getConf('admin_email', '');
    kona3lib_send_email($admin_email, $subject, $email_body);
}

function kona3postDiscordWebhook($page, $msg = '')
{
    $discord_webhook_url = kona3getConf('discord_webhook_url', '');
    if ($discord_webhook_url == '') {
        return;
    }
    // Webhook
    $wikiTitle = kona3getConf('wiki_title', 'konawiki3');
    // MenuやFrontPageは除外
    if (preg_match('#^(Menu|FrontPage|GlobalBar|SideBar)$#', $page)) {
        return;
    }
    // check interval
    $last_times = json_decode(kona3db_getMetaStr('discord_webhook_last_times', '{}'), TRUE);
    // 3時間以内のエントリのみ残す
    $remain = [];
    $limit = time() - 60 * 60 * 3;
    // ~~~~~~~~~ $limit -----$val------ $now
    foreach ($last_times as $key => $val) {
        if ($limit < $val) {
            $remain[$key] = $val;
        }
    }
    $last_times = $remain;
    // check interval
    $last_t = isset($last_times[$page]) ? $last_times[$page] : 0;
    if ($last_t == 0) { // new post
        $last_times[$page] = time();
        kona3db_setMetaStr('discord_webhook_last_times', json_encode($last_times));
    } else {
        return;
    }

    // page link
    $app_url = kona3getPageURL($page);
    //メッセージの内容を定義
    $contents = sprintf(lang('The page "%s" has been updated.'), $page) . "\n$app_url";
    $message = array(
        'username' => $wikiTitle,
        'content'  => $contents
    );
    $message_json = json_encode($message);
    // curlを利用してポスト(非同期)
    $curl_command = sprintf(
        'curl -X POST %s -H "Content-Type: application/json; charset=utf-8" -d %s --insecure > /dev/null 2>&1 &',
        escapeshellarg($discord_webhook_url),
        escapeshellarg($message_json)
    );
    @exec($curl_command);
}
