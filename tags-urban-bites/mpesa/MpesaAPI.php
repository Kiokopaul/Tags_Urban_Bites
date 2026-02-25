<?php
// mpesa/MpesaAPI.php
require_once __DIR__ . '/../config/mpesa_config.php';

class MpesaAPI {
    private $consumerKey;
    private $consumerSecret;
    private $apiUrl;
    private $businessShortCode;
    private $passkey;
    
    public function __construct() {
        $this->consumerKey = MPESA_CONSUMER_KEY;
        $this->consumerSecret = MPESA_CONSUMER_SECRET;
        $this->apiUrl = MPESA_API_URL;
        $this->businessShortCode = MPESA_BUSINESS_SHORTCODE;
        $this->passkey = MPESA_PASSKEY;
    }
    
    /**
     * Get OAuth Token
     */
    private function getToken() {
        $url = $this->apiUrl . '/oauth/v1/generate?grant_type=client_credentials';
        
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        $credentials = base64_encode($this->consumerKey . ':' . $this->consumerSecret);
        curl_setopt($curl, CURLOPT_HTTPHEADER, array('Authorization: Basic ' . $credentials));
        curl_setopt($curl, CURLOPT_HEADER, false);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        
        if ($httpCode == 200) {
            $result = json_decode($response);
            return $result->access_token ?? null;
        }
        
        error_log("M-Pesa Token Error: HTTP $httpCode - $response");
        return null;
    }
    
    /**
     * Generate Password for STK Push
     */
    private function generatePassword($timestamp) {
        $data = $this->businessShortCode . $this->passkey . $timestamp;
        return base64_encode($data);
    }
    
    /**
     * Initiate STK Push
     */
    public function stkPush($phone, $amount, $accountReference, $transactionDesc, $callbackUrl = null) {
        $token = $this->getToken();
        
        if (!$token) {
            return ['success' => false, 'message' => 'Failed to get access token'];
        }
        
        $timestamp = date('YmdHis');
        $password = $this->generatePassword($timestamp);
        
        // Format phone number (convert 07XXXXXXXX to 254XXXXXXXX)
        $phone = preg_replace('/^0/', '254', $phone);
        $phone = preg_replace('/^\+?254/', '254', $phone);
        
        $url = $this->apiUrl . '/mpesa/stkpush/v1/processrequest';
        
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token
        ));
        
        $curl_post_data = [
            'BusinessShortCode' => $this->businessShortCode,
            'Password' => $password,
            'Timestamp' => $timestamp,
            'TransactionType' => 'CustomerPayBillOnline',
            'Amount' => round($amount),
            'PartyA' => $phone,
            'PartyB' => $this->businessShortCode,
            'PhoneNumber' => $phone,
            'CallBackURL' => $callbackUrl ?? MPESA_CALLBACK_URL,
            'AccountReference' => $accountReference,
            'TransactionDesc' => $transactionDesc
        ];
        
        $data_string = json_encode($curl_post_data);
        
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $data_string);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        
        $result = json_decode($response, true);
        
        if ($httpCode == 200 && isset($result['ResponseCode']) && $result['ResponseCode'] == '0') {
            return [
                'success' => true,
                'message' => 'STK Push initiated successfully',
                'data' => $result,
                'merchant_request_id' => $result['MerchantRequestID'],
                'checkout_request_id' => $result['CheckoutRequestID']
            ];
        } else {
            $errorMsg = $result['errorMessage'] ?? $result['ResponseDescription'] ?? 'Unknown error';
            error_log("M-Pesa STK Push Error: " . json_encode($result));
            return [
                'success' => false,
                'message' => $errorMsg,
                'data' => $result
            ];
        }
    }
    
    /**
     * Query STK Push Status
     */
    public function queryStatus($checkoutRequestID) {
        $token = $this->getToken();
        
        if (!$token) {
            return ['success' => false, 'message' => 'Failed to get access token'];
        }
        
        $timestamp = date('YmdHis');
        $password = $this->generatePassword($timestamp);
        
        $url = $this->apiUrl . '/mpesa/stkpushquery/v1/query';
        
        $curl_post_data = [
            'BusinessShortCode' => $this->businessShortCode,
            'Password' => $password,
            'Timestamp' => $timestamp,
            'CheckoutRequestID' => $checkoutRequestID
        ];
        
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token
        ));
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($curl_post_data));
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($curl);
        curl_close($curl);
        
        return json_decode($response, true);
    }
}
?>