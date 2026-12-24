<?php
/** タグを追加する
 * - [書式] #tag(TAG1)
 * - [引数]
 * -- TAG1 ... タグ名
 * - [説明]
 * -- ページに指定タグのリンクを追加します。
 * -- 例: #tag(PHP) #tag(プログラミング)
 */
function kona3plugins_tag_execute($args) {
    global $kona3conf;
    
    $page = $kona3conf['page'];
    if (empty($args) || empty($args[0])) {
        return '<span style="color:red;">エラー: タグ名を指定してください</span>';
    }
    
    $tag = trim($args[0]);
    if ($tag === '') {
        return '<span style="color:red;">エラー: タグ名が空です</span>';
    }
    
    // タグ名のバリデーション（ドットは使用不可）
    if (strpos($tag, '.') !== false) {
        return '<span style="color:red;">エラー: タグ名にドット(.)は使用できません</span>';
    }
    
    // タグをリンク付きで表示
    $tag_h = kona3htmlspecialchars($tag);
    $url = kona3getPageURL($page, 'plugin', '', 'name=tags&tag=' . urlencode($tag));
    
    return '<span class="kona3-tag"><a href="' . $url . '" title="' . $tag_h . '">🏷️ ' . $tag_h . '</a></span>';
}
