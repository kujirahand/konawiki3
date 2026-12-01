<?php
require 'show.inc.php';

// print action
function kona3_action_print()
{
    global $kona3conf;
    $page = $kona3conf["page"];
    kona3show_check_private($page);
    kona3show_check_page_private($page);
    return kona3_action_show("print");
}
