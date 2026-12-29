<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Gokatale POS command line tasks.
 *
 *   php index.php gk_cli migrate
 *   php index.php gk_cli superadmin <email> <password> [full name]
 *   php index.php gk_cli expire_subscriptions
 */
class Gk_cli extends CI_Controller {

    public function __construct() {
        parent::__construct();
        if (!is_cli()) {
            show_404();
        }
        $this->load->library('Gk_migrator');
    }

    public function migrate() {
        $applied = $this->gk_migrator->run(function ($msg) { echo $msg . PHP_EOL; });
        echo "Done. $applied migration(s) applied." . PHP_EOL;
    }

    public function superadmin($email = '', $password = '', $name = 'Platform Admin') {
        // Pass "-" to read them from GK_SA_EMAIL / GK_SA_PASSWORD (keeps the password out of the command line).
        if ($email === '-') { $email = (string) getenv('GK_SA_EMAIL'); }
        if ($password === '-') { $password = (string) getenv('GK_SA_PASSWORD'); }
        if (!$email || strlen($password) < 8) {
            echo "Usage: php index.php gk_cli superadmin <email> <password(min 8)> [name]" . PHP_EOL;
            return;
        }
        $email = urldecode($email);
        $data = array(
            'full_name' => substr(urldecode($name), 0, 25),
            'email_address' => $email,
            'password' => gk_password_hash($password),
            'role' => 'Admin',
            'designation' => 'Super Admin',
            'company_id' => 1,
            'outlet_id' => 1,
            'outlets' => '1',
            'will_login' => 'Yes',
            'active_status' => 'Active',
            'del_status' => 'Live',
            'is_super_admin' => 1,
        );
        $existing = $this->db->where('email_address', $email)->where('del_status', 'Live')->get('tbl_users')->row();
        if ($existing) {
            if ((int) $existing->company_id !== 1) {
                echo "That email belongs to a restaurant account, pick another." . PHP_EOL;
                return;
            }
            $this->db->where('id', $existing->id)->update('tbl_users', $data);
            echo "Updated super admin #{$existing->id}" . PHP_EOL;
        } else {
            $data['phone'] = '';
            $data['created_date'] = date('Y-m-d');
            $this->db->insert('tbl_users', $data);
            echo "Created super admin #" . $this->db->insert_id() . PHP_EOL;
        }
    }

    /** Marks companies whose paid/trial period ended. Run daily from cron. */
    public function expire_subscriptions() {
        $this->load->helper('gk');
        $n = gk_refresh_all_subscription_states();
        echo "Checked subscriptions, $n changed." . PHP_EOL;
    }
}
