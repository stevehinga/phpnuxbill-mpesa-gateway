<?php
/**
 * PHPNuxBill - Safaricom MPesa Daraja STK Push Payment Gateway
 * -------------------------------------------------------------
 * Author: Your Name
 * Version: 1.0.0
 * Gateway Name: mpesa
 * Compatible with PHPNuxBill Payment Gateway API
 */

function mpesa_validate_config()
{
    global $config;
    if (
        empty($config['mpesa_consumer_key']) ||
        empty($config['mpesa_consumer_secret']) ||
        empty($config['mpesa_shortcode']) ||
        empty($config['mpesa_passkey'])
    ) {
        sendTelegram("MPesa payment gateway not configured");
        r2(U . 'order/package', 'w', Lang::T("Admin has not yet setup MPesa payment gateway. Please contact admin."));
    }
}

function mpesa_show_config()
{
    global $ui, $config;
    $ui->assign('_title', 'MPesa - Payment Gateway - ' . $config['CompanyName']);
    $ui->display('mpesa.tpl');
}

function mpesa_save_config()
{
    global $admin, $_L;

    $settings = [
        'mpesa_consumer_key' => _post('consumer_key'),
        'mpesa_consumer_secret' => _post('consumer_secret'),
        'mpesa_shortcode' => _post('shortcode'),
        'mpesa_passkey' => _post('passkey'),
        'mpesa_environment' => _post('environment'),
        'mpesa_callback_url' => _post('callback_url'),
    ];

    foreach ($settings as $key => $value) {
        $row = ORM::for_table('tbl_appconfig')->where('setting', $key)->find_one();
        if ($row) {
            $row->value = $value;
            $row->save();
        } else {
            $row = ORM::for_table('tbl_appconfig')->create();
            $row->setting = $key;
            $row->value = $value;
            $row->save();
        }
    }

    _log('[' . $admin['username'] . ']: MPesa settings updated successfully', 'Admin', $admin['id']);
    r2(U . 'paymentgateway/mpesa', 's', $_L['Settings_Saved_Successfully']);
}

function mpesa_create_transaction($trx, $user)
{
    global $config;

    mpesa_validate_config();

    $shortcode = $config['mpesa_shortcode'];
    $passkey = $config['mpesa_passkey'];
    $env = strtolower($config['mpesa_environment']);
    $consumerKey = $config['mpesa_consumer_key'];
    $consumerSecret = $config['mpesa_consumer_secret'];
    $callback = $config['mpesa_callback_url'];

    $phone = preg_replace('/^0/', '254', $user['phonenumber']); // format 2547xxxxxxxx
    $timestamp = date("YmdHis");
    $password = base64_encode($shortcode . $passkey . $timestamp);

    // Step 1: Get Access Token
    $authUrl = ($env == 'production')
        ? 'https://api.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials'
        : 'https://sandbox.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials';

    $ch = curl_init($authUrl);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Basic ' . base64_encode($consumerKey . ':' . $consumerSecret)]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $tokenResponse = json_decode(curl_exec($ch));
    curl_close($ch);

    if (empty($tokenResponse->access_token)) {
        r2(U . 'order/package', 'e', Lang::T('Failed to obtain MPesa access token.'));
    }

    $access_token = $tokenResponse->access_token;

    // Step 2: Initiate STK Push
    $stkUrl = ($env == 'production')
        ? 'https://api.safaricom.co.ke/mpesa/stkpush/v1/processrequest'
        : 'https://sandbox.safaricom.co.ke/mpesa/stkpush/v1/processrequest';

    $payload = [
        "BusinessShortCode" => $shortcode,
        "Password" => $password,
        "Timestamp" => $timestamp,
        "TransactionType" => "CustomerPayBillOnline",
        "Amount" => $trx['price'],
        "PartyA" => $phone,
        "PartyB" => $shortcode,
        "PhoneNumber" => $phone,
        "CallBackURL" => $callback,
        "AccountReference" => $user['username'],
        "TransactionDesc" => "Payment for " . $trx['plan_name']
    ];

    $ch = curl_init($stkUrl);
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $access_token
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload)
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($response, true);

    $logDir = __DIR__ . '/logs';
    if (!is_dir($logDir)) mkdir($logDir, 0777, true);
    file_put_contents($logDir . '/mpesa_log_' . date('Ymd') . '.log', date('c') . " " . $response . "\n", FILE_APPEND);

    if (!empty($data['CheckoutRequestID'])) {
        $trxRow = ORM::for_table('tbl_payment_gateway')->find_one($trx['id']);
        $trxRow->gateway_trx_id = $data['CheckoutRequestID'];
        $trxRow->pg_request = json_encode($payload);
        $trxRow->pg_paid_response = '';
        $trxRow->status = 1; // pending
        $trxRow->save();

        r2(U . "order/view/" . $trx['id'], 's', Lang::T("STK Push sent. Please check your phone to confirm payment."));
    } else {
        r2(U . 'order/package', 'e', Lang::T("Failed to initiate MPesa STK Push."));
    }
}

function mpesa_payment_notification()
{
    global $config;

    header("Content-Type: application/json");
    $json = file_get_contents('php://input');
    $data = json_decode($json, true);

    $logDir = __DIR__ . '/logs';
    if (!is_dir($logDir)) mkdir($logDir, 0777, true);
    file_put_contents($logDir . '/callback_' . date('Ymd') . '.log', date('c') . " " . $json . "\n", FILE_APPEND);

    if (isset($data['Body']['stkCallback'])) {
        $callback = $data['Body']['stkCallback'];
        $checkoutId = $callback['CheckoutRequestID'];
        $resultCode = $callback['ResultCode'];

        $trx = ORM::for_table('tbl_payment_gateway')->where('gateway_trx_id', $checkoutId)->find_one();
        if (!$trx) return;

        if ($resultCode == 0) {
            $items = $callback['CallbackMetadata']['Item'];
            $amount = 0;
            $mpesaCode = '';
            foreach ($items as $item) {
                if ($item['Name'] == 'Amount') $amount = $item['Value'];
                if ($item['Name'] == 'MpesaReceiptNumber') $mpesaCode = $item['Value'];
            }

            $trx->pg_paid_response = json_encode($callback);
            $trx->payment_method = 'MPesa';
            $trx->payment_channel = 'Daraja STK Push';
            $trx->paid_date = date('Y-m-d H:i:s');
            $trx->status = 2;
            $trx->save();

            $user = ORM::for_table('tbl_customers')->where('username', $trx['username'])->find_one();
            Package::rechargeUser($user['id'], $trx['routers'], $trx['plan_id'], $trx['gateway'], 'MPesa');

            _log("MPesa Payment Success: " . $mpesaCode);
        } else {
            $trx->status = 1;
            $trx->save();
        }
    }
}

function mpesa_get_status($trx, $user)
{
    global $config;

    mpesa_validate_config();

    $shortcode = $config['mpesa_shortcode'];
    $passkey = $config['mpesa_passkey'];
    $env = strtolower($config['mpesa_environment']);
    $consumerKey = $config['mpesa_consumer_key'];
    $consumerSecret = $config['mpesa_consumer_secret'];

    // Get token
    $authUrl = ($env == 'production')
        ? 'https://api.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials'
        : 'https://sandbox.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials';

    $ch = curl_init($authUrl);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Basic ' . base64_encode($consumerKey . ':' . $consumerSecret)]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $tokenResponse = json_decode(curl_exec($ch));
    curl_close($ch);

    $access_token = $tokenResponse->access_token ?? '';

    $url = ($env == 'production')
        ? 'https://api.safaricom.co.ke/mpesa/stkpushquery/v1/query'
        : 'https://sandbox.safaricom.co.ke/mpesa/stkpushquery/v1/query';

    $timestamp = date("YmdHis");
    $password = base64_encode($shortcode . $passkey . $timestamp);

    $payload = [
        "BusinessShortCode" => $shortcode,
        "Password" => $password,
        "Timestamp" => $timestamp,
        "CheckoutRequestID" => $trx['gateway_trx_id']
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $access_token
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload)
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($response, true);
    if (!empty($data['ResultCode']) && $data['ResultCode'] == 0) {
        r2(U . "order/view/" . $trx['id'], 's', Lang::T("Payment successful."));
    } else {
        r2(U . "order/view/" . $trx['id'], 'w', Lang::T("Transaction pending or failed."));
    }
}
