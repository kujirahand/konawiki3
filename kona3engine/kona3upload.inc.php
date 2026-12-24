<?php
// アップロード処理の共通関数 (edit アクションと attach アクションで共用)
// 以前は edit.inc.php と attach.inc.php に同じ処理が重複し、検証規則に食い違いがあった。
// 規則を edit 側に寄せて一本化した (issue #428 R2)。

// ファイル名のサニタイズ (attach アクションと同じ規則 + #ref(...) 記法と衝突する文字の置換)
function kona3upload_sanitize_name($name)
{
    $name = basename(trim((string) $name));
    $name = preg_replace('#[\'\"\<\>\\/\:\;\*\?\|\=\s]#', '_', $name);
    // 挿入する #ref(...) 記法の引数区切りと衝突する文字も置換する
    $name = str_replace(array('(', ')', ','), '_', $name);
    return $name;
}

// 設定 allow_upload_ext (セミコロン区切り) で許可されている拡張子か (大文字小文字は区別しない)
function kona3upload_is_allowed_ext($ext)
{
    $ext = strtolower((string) $ext);
    $allow = explode(';', strtolower(kona3getConf('allow_upload_ext', '')));
    return in_array($ext, $allow, true);
}

// 画像拡張子かつ設定 allow_upload_ext で許可されているものだけ通す
function kona3upload_is_allowed_image($ext)
{
    $ext = strtolower((string) $ext);
    $image_exts = array('png', 'jpg', 'jpeg', 'gif', 'bmp', 'ico', 'svg', 'webp', 'avif');
    if (!in_array($ext, $image_exts, true)) {
        return false;
    }
    return kona3upload_is_allowed_ext($ext);
}

// 同名ファイルがあれば _1, _2 ... と連番を付けた保存先を返す (空文字なら空きなし)
function kona3upload_unique_path($dir, $name)
{
    $savefile = $dir . '/' . $name;
    if (!file_exists($savefile)) {
        return $savefile;
    }
    $ext = pathinfo($name, PATHINFO_EXTENSION);
    $base = ($ext === '') ? $name : substr($name, 0, strlen($name) - strlen($ext) - 1);
    $suffix = ($ext === '') ? '' : '.' . $ext;
    for ($i = 1; $i < 200; $i++) {
        $cand = $dir . '/' . $base . '_' . $i . $suffix;
        if (!file_exists($cand)) {
            return $cand;
        }
    }
    return '';
}
