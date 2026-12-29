<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Adds the time of the last change to the address of every script and style on a back-office page
 * (custom.js becomes custom.js?v=1798555862). Browsers can then keep these files for a year instead of asking for each
 * of them again every hour, and a changed file still reaches every till the next time a page is opened.
 */
class Gk_asset_versions {

    public function send() {
        $CI =& get_instance();
        $html = $CI->output->get_output();
        if (is_string($html) && stripos($html, '</html>') !== false) {
            $new = self::version($html, base_url());
            if ($new !== null) $CI->output->set_output($new);
        }
        $CI->output->_display();
    }

    /** null when the page could not be read (it is then sent as it was). */
    public static function version($html, $base) {
        static $seen = array();
        return preg_replace_callback(
            '#(\s(?:src|href)=["\'])(' . preg_quote($base, '#') . '((?:assets|asset|frequent_changing)/[A-Za-z0-9_./-]+\.(?:js|css)))(?:\?v?=?([A-Za-z0-9_.-]*))?(?=["\'])#',
            function ($m) use (&$seen) {
                $v = isset($m[4]) ? $m[4] : '';
                if (preg_match('/\d{10}$/', $v) || strpos($m[3], '..') !== false) return $m[0];
                if (!isset($seen[$m[3]])) {
                    $seen[$m[3]] = @filemtime(FCPATH . '../public/' . $m[3]) ?: (@filemtime(FCPATH . $m[3]) ?: 0);
                }
                return $seen[$m[3]] ? $m[1] . $m[2] . '?v=' . ($v !== '' ? $v . '-' : '') . $seen[$m[3]] : $m[0];
            }, $html);
    }
}
