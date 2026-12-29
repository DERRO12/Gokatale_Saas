<?php
header('Access-Control-Allow-Origin: *');
// A till page opened over https asks for this before it may reach a computer in the shop.
header('Access-Control-Allow-Private-Network: true');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}
//load library
require __DIR__ . '/escpos-php/autoload.php';
//include helper function
include_once 'include/printer_helper.php';
//include printer load
include_once 'include/printer_load.php';

$object = json_decode(isset($_POST['content_data']) ? $_POST['content_data'] : '');
$print_type = isset($_POST['print_type']) ? $_POST['print_type'] : '';
header('Content-Type: application/json');
ini_set('display_errors', '0');
ini_set('default_socket_timeout', '5');
if (!$object) {
    echo '{"status":"error","message":"Nothing to print"}';
    exit;
}
$failed = array();
// One kitchen printer that is off does not stop the tickets of the others.
$jobs = $print_type == "KOT" ? (array) $object : array($object);
foreach ($jobs as $job) {
    try {
        if ($print_type == "Bill") {
            print_receipt_bill($job);
        } else if ($print_type == "KOT") {
            print_kitchen_printers(array($job));
        } else if ($print_type == "Invoice") {
            print_receipt($job);
        }
    } catch (Throwable $e) {
        $failed[] = $e->getMessage();
    }
}
echo $failed ? json_encode(array('status' => 'error', 'message' => implode('; ', $failed)), JSON_PARTIAL_OUTPUT_ON_ERROR) : '{"status":"success"}';
