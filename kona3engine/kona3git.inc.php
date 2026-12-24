<?php
// Git 連携の関数群。kona3lib.inc.php から切り出した (#428 R4)

/**
 * Git commit and push helper for hooks.
 * 
 * @param string $page
 * @param string $edit_ext
 * @return void
 * @throws Exception
 */
function kona3git_commit_and_push($page, $edit_ext, $old_ext = '') {
    global $kona3conf;
    $autoload_file = __DIR__ . '/vendor/autoload.php';
    if (file_exists($autoload_file)) {
        require_once $autoload_file;
    } else {
        throw new Exception('vendor/autoload.php not found. Please run composer install.');
    }

    // edit_ext / old_ext の検証 (#53 agy レビュー指摘):
    // 直接編集できる拡張子以外が渡された場合は、実際のファイルから解決する。
    // (改ざんされた edit_ext='php' 等で data/xxxx.php を対象にしてしまわないため)
    if (!kona3isEditableExt($edit_ext)) {
        $resolved_ext = kona3getFileExt(koan3getWikiFileText($page));
        $edit_ext = kona3isEditableExt($resolved_ext)
            ? $resolved_ext : kona3getConf('def_text_ext', 'md');
        if (!kona3isEditableExt($edit_ext)) {
            $edit_ext = 'md';
        }
    }
    if (!kona3isEditableExt($old_ext)) {
        $old_ext = '';
    }

    // Get absolute path of wiki file
    // 直接編集できる拡張子 (.txt / .md) の場合だけ、それがファイルの拡張子である。
    // それ以外の拡張子 (php など) はページ名の一部なので、edit_ext を付与する (#53)
    $test_ext = kona3getFileExt($page);
    if ($test_ext != '' && kona3isEditableExt($test_ext)) {
        $fname = kona3getWikiFile($page, FALSE, '');
        $page_no_ext = kona3stripEditableExt($page);
    } else {
        $fname = kona3getWikiFile($page . '.' . $edit_ext, FALSE, '');
        $page_no_ext = $page;
    }

    if (!file_exists($fname)) {
        return;
    }

    // Resolve old file path for removal if provided
    $old_fname = '';
    if ($old_ext !== '' && $old_ext !== $edit_ext) {
        $old_fname = kona3getWikiFile($page_no_ext . '.' . $old_ext, FALSE, '');
    }

    try {
        $branch = $kona3conf["git_branch"];
        $remote_repository = $kona3conf["git_remote_repository"];
        $repo = new Cz\Git\GitRepository(dirname($fname));

        if ($repo->getCurrentBranchName() != $branch) {
            $repo->checkout($branch);
        }

        // Remove old file from Git if it exists and is different
        if ($old_fname !== '' && $old_fname !== $fname) {
            try {
                $repo->removeFile($old_fname);
            } catch (Exception $e) {
                // Ignore errors if the file is not tracked or doesn't exist in git index
            }
        }

        $repo->addFile($fname);
        if ($repo->hasChanges()) {
            $userId = kona3getUserId();
            $repo->commit("Update $page by $userId");
            $repo->push($remote_repository, array($branch));
        }
    } catch (Exception $e) {
        throw new Exception('Git Error:' . $e->getMessage());
    }
}
