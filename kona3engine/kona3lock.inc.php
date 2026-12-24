<?php
// ファイルロック付き読み書きの関数群。kona3lib.inc.php から切り出した (#428 R4)

function kona3lock_save($path, $contents, $retry = 3, $usleep = 100000)
{
    for ($try = 0; $try < $retry; $try++) {
        $fp = fopen($path, 'c+');
        if (!$fp) {
            return FALSE;
        }
        if (flock($fp, LOCK_EX)) {
            ftruncate($fp, 0);
            fwrite($fp, $contents);
            flock($fp, LOCK_UN);
            fclose($fp);
            return TRUE;
        }
        fclose($fp);
        usleep($usleep);
    }
    return FALSE;
}

// kona3lock_save の排他版: ロック保持中に現行内容のハッシュが
// $expected_hash と一致する場合だけ書き換える (issue #239 レビュー対応)。
// 戻り値: TRUE=書き込み成功 / FALSE=I/O失敗 / 'conflict'=内容が変わっていた
function kona3lock_save_checked($path, $contents, $expected_hash, $retry = 3, $usleep = 100000)
{
    for ($try = 0; $try < $retry; $try++) {
        $fp = fopen($path, 'c+');
        if (!$fp) {
            usleep($usleep);
            continue;
        }
        if (flock($fp, LOCK_EX)) {
            rewind($fp);
            $cur = stream_get_contents($fp);
            if ($cur === FALSE || kona3getPageHash($cur) !== $expected_hash) {
                flock($fp, LOCK_UN);
                fclose($fp);
                return 'conflict';
            }
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, $contents);
            flock($fp, LOCK_UN);
            fclose($fp);
            return TRUE;
        }
        fclose($fp);
        usleep($usleep);
    }
    return FALSE;
}

// file lock load
function kona3lock_load($path, $retry = 3, $usleep = 100000)
{
    // ファイルかどうかチェック
    if (is_file($path) === FALSE) {
        return FALSE;
    }
    for ($try = 0; $try < $retry; $try++) {
        $fp = fopen($path, 'r');
        if (!$fp) {
            return FALSE;
        }
        if (flock($fp, LOCK_SH)) {
            $size = filesize($path);
            if ($size > 0) {
                $contents = fread($fp, $size);
            } else {
                $contents = '';
            }
            flock($fp, LOCK_UN);
            fclose($fp);
            return $contents;
        }
        fclose($fp);
        usleep($usleep);
    }
    return FALSE;
}
