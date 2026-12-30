<?php

/*
 * The parts of a business's settings row that hold its own accounts and passwords (mail, SMS, WhatsApp, online payments,
 * social login). A new business is made from a copy of the platform's row (business 1), so these are emptied in the copy.
 * Shared by Laravel and the legacy back office.
 */
return [
    'payment_settings' => '{}',
    'sms_enable_status' => 0,
    'sms_service_provider' => 0,
    'sms_details' => '{}',
    'smtp_enable_status' => 0,
    'smtp_details' => '{}',
    'email_settings' => '{"enable_status":"0"}',
    'whatsapp_service_provider' => '0',
    'whatsapp_share_number' => '',
    'whatsapp_app_key' => '',
    'whatsapp_authkey' => '',
    'whatsapp_settings' => null,
    'facebook_app_id' => '',
    'facebook_app_secret' => '',
    'google_client_id' => '',
    'google_client_secret_key' => '',
];
