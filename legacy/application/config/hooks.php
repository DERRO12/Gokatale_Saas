<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| Hooks
| -------------------------------------------------------------------------
| This file lets you define "hooks" to extend CI without hacking the core
| files.  Please see the user guide for info:
|
|	https://codeigniter.com/user_guide/general/hooks.html
|
*/
$hook['pre_controller'] = array(
        'class'    => 'Site_setting',
        'function' => 'setSetting',
        'filename' => 'Site_setting.php',
        'filepath' => 'hooks',
        'params'   => ""
);

// Scripts and styles carry the time of their last change in their address (see the class).
$hook['display_override'] = array(
        'class'    => 'Gk_asset_versions',
        'function' => 'send',
        'filename' => 'Gk_asset_versions.php',
        'filepath' => 'hooks',
        'params'   => ""
);
