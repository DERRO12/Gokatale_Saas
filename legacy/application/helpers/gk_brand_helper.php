<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Gokatale platform icons for the old screens (favicons, login logo). See resources/gk/brand.php.
require_once FCPATH . '../resources/gk/brand.php';

if (!function_exists('gk_icons')) {
    function gk_icons() {
        static $icons = null;
        if ($icons === null) {
            $v = '';
            $CI =& get_instance();
            if (isset($CI->db) && (!is_cli() || $CI->db->table_exists('gk_platform_settings'))) {
                $row = $CI->db->select('setting_value')->where('setting_key', 'site_icon_v')->get('gk_platform_settings')->row();
                $v = $row ? $row->setting_value : '';
            }
            $icons = gk_brand_icons(base_url(), $v);
        }
        return $icons;
    }
}

if (!function_exists('gk_logo_url')) {
    /** The uploaded full logo (for light backgrounds, or the white one for dark), or null. */
    function gk_logo_url($white = false) {
        $CI =& get_instance();
        $key = $white ? 'site_logo_white' : 'site_logo';
        $row = $CI->db->select('setting_value')->where('setting_key', $key)->get('gk_platform_settings')->row();
        return $row && $row->setting_value !== '' ? base_url('storage/' . $row->setting_value) : null;
    }
}

if (!function_exists('gk_is_retail')) {
    /** True for retail shops and supermarkets: direct billing, stocked products, no kitchen. */
    function gk_is_retail() {
        $CI =& get_instance();
        $oid = (int) $CI->session->userdata('outlet_id');
        if ($oid) {
            $t = $CI->db->select('gk_business_type')->where('id', $oid)->get('tbl_outlets')->row('gk_business_type');
            if ($t) return $t === 'retail';
        }
        return gk_is_retail_company();
    }
    /** The business type the company signed up with; outlets without their own type follow it. */
    function gk_is_retail_company() {
        $c = getCompanyInfo();
        return $c && isset($c->gk_business_type) && $c->gk_business_type === 'retail';
    }
    function gk_outlet_business_type($outlet) {
        if ($outlet && !empty($outlet->gk_business_type)) return $outlet->gk_business_type;
        return gk_is_retail_company() ? 'retail' : 'restaurant';
    }
}
