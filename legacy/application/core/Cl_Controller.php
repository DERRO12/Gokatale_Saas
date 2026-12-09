<?php

class Cl_Controller extends CI_Controller {

    public function __construct() {
        parent::__construct();
        /*group by issue skip*/
        $this->db->query("SET sql_mode=(SELECT REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', ''));");

        // Gokatale: reload permissions on every request (so role changes apply at once) and log out
        // deactivated users or suspended restaurants, before any controller checks access.
        require_once APPPATH . 'hooks/Gk_tenant_guard.php';
        (new Gk_tenant_guard())->refresh();
    }
}
