<?php

/** KonaWiki3 EPUB出力 (#459): 設定画面の表示と、EPUBファイルのダウンロード */

require_once dirname(__DIR__) . '/kona3lib.inc.php';
require_once dirname(__DIR__) . '/kona3epub.inc.php';
header('X-Frame-Options: SAMEORIGIN');

function kona3_action_epub()
{
    global $kona3conf;
    $page = $kona3conf['page'];
    $title = lang('EPUB Output');

    // 編集画面のメニューなので、編集と同じくログインが必要
    if (!kona3isLogin()) {
        header('HTTP/1.0 403 Forbidden');
        $url = kona3htmlspecialchars(kona3getPageURL($page, 'login'));
        kona3error($title, "<a href=\"$url\">" . lang('Please login.') . '</a>');
        exit;
    }
    $missing = kona3epub_missingExtensions();
    if ($missing) {
        kona3error($title, lang('EPUB missing extension') . ': ' . implode(', ', $missing));
        exit;
    }

    $opts = kona3epub_defaultOptions();
    $errors = [];
    if (kona3post('mode') === 'pages') {
        kona3epub_ajaxPages();
        exit;
    }
    if ((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '') === 'POST') {
        if (kona3post('mode') !== 'build' || !kona3_checkEditToken('edit_token')) {
            // post_max_size を超えるとフォームの内容が全て失われ、ここに来る
            $errors[] = lang('Invalid edit token.');
        } else {
            list($opts, $errors) = kona3epub_parseOptions($_POST);
            $cover = isset($_FILES['cover']) ? $_FILES['cover'] : null;
            list($opts['cover'], $coverError) = kona3epub_loadUploadedCover($cover);
            if ($coverError !== '') {
                $errors[] = $coverError;
            }
            if (!$errors) {
                try {
                    kona3epub_download($opts);
                    exit;
                } catch (Kona3EpubException $e) {
                    $errors[] = $e->getMessage();
                }
            }
        }
    }
    kona3epub_showForm($page, $opts, $errors);
}

/** 収録ページの指定を展開した結果を返す (設定画面の「展開」「全ページに戻す」用) */
function kona3epub_ajaxPages()
{
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    if (!kona3_checkEditToken('edit_token')) {
        echo json_encode(['pages' => [], 'errors' => [lang('Invalid edit token.')]]);
        return;
    }
    $text = kona3post('pages', '');
    $text = (is_string($text) && preg_match('//u', $text)) ? $text : '';
    list($pages, $errors) = kona3epub_expandPages($text);
    echo json_encode(['pages' => $pages, 'errors' => $errors]);
}

/** @return array [表紙 (無ければ NULL), エラーメッセージ] */
function kona3epub_loadUploadedCover($file)
{
    if (!is_array($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, ''];
    }
    $error = lang('EPUB invalid cover');
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, $error];
    }
    $data = (string)file_get_contents($file['tmp_name']);
    $type = kona3epub_coverType($data);
    return ($type === false) ? [null, $error] : [['data' => $data, 'type' => $type], ''];
}

/** EPUBを作ってダウンロードさせる */
function kona3epub_download($opts)
{
    @set_time_limit(300);
    // 描画中は一時的に未ログイン扱いにするので、その状態がセッションに保存されないようにする
    kona3_getEditToken('edit_token');
    session_write_close();

    $tmp = tempnam(sys_get_temp_dir(), 'kona3epub');
    if ($tmp === false) {
        throw new Kona3EpubException(lang('EPUB write error'));
    }
    try {
        kona3epub_write($opts, $tmp);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $name = kona3epub_fileName($opts['title']);
        header('Content-Type: application/epub+zip');
        header('Content-Length: ' . filesize($tmp));
        header('Content-Disposition: attachment; filename="book.epub"; filename*=UTF-8\'\'' . rawurlencode($name . '.epub'));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($tmp);
    } finally {
        @unlink($tmp);
    }
}

function kona3epub_showForm($page, $opts, $errors)
{
    global $kona3conf;
    $kona3conf['robots'] = 'noindex';
    $kona3conf['js'][] = kona3getResourceURL('epub_pages_core.js', TRUE);
    $kona3conf['js'][] = kona3getResourceURL('epub_pages.js', TRUE);
    list($pages, $pageErrors) = kona3epub_expandPages($opts['patterns']);
    if ($opts['patterns'] === kona3epub_defaultOptions()['patterns'] && $pages) {
        // 並べ替えや削除ができるように、全ページを1行に1つずつ並べておく
        $opts['patterns'] = implode("\n", $pages);
    }
    kona3template('epub.html', [
        'page_title' => $page,
        'action_url' => kona3getPageURL($page, 'epub'),
        'edit_url' => kona3getPageURL($page, 'edit'),
        'edit_token' => kona3_getEditToken('edit_token'),
        'errors' => $errors,
        'opts' => $opts,
        'pages_count' => count($pages),
        'page_errors' => $pageErrors,
    ]);
}
