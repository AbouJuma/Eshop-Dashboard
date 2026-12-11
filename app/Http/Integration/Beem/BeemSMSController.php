<?php

namespace App\Http\Integration\Beem;
use App\Http\Integration\Beem\Constants;
use Illuminate\Support\Facades\Log;
use App\Services\SMSBalanceService;

class BeemSMSController
{
    static function send($phone, $message, $client_id)
    {
        // Use OneMile credentials (same as booking/order SMS)
        $api_key = config('services.beem.api_key');
        $secret_key = config('services.beem.secret_key');

        $postData = array(
            'source_addr' => 'OneMile',
            'encoding' => 0,
            'schedule_time' => '',
            'message' => $message,
            'recipients' => [array('recipient_id' => $client_id, 'dest_addr' => $phone)]
        );

        $Url = Constants::BASE_URL;

        $ch = curl_init($Url);
        error_reporting(E_ALL);
        ini_set('display_errors', 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt_array($ch, array(
            CURLOPT_POST => TRUE,
            CURLOPT_RETURNTRANSFER => TRUE,
            CURLOPT_HTTPHEADER => array(
                'Authorization:Basic ' . base64_encode("$api_key:$secret_key"),
                'Content-Type: application/json'
            ),
            CURLOPT_POSTFIELDS => json_encode($postData)
        ));

        $response = curl_exec($ch);
        if ($response === FALSE) {
            Log::error("Curl Error: " . curl_error($ch));
        } else {
            Log::info("SMS sent successfully to {$phone}: " . $response);
            
            // Track SMS usage
            try {
                $smsBalanceService = new SMSBalanceService();
                $smsBalanceService->deductUsage(1);
            } catch (\Exception $e) {
                Log::error("Failed to track SMS usage: " . $e->getMessage());
            }
        }
        curl_close($ch);
        return;
    }

    /**
     * Sends one SMS and says whether Beem accepted it (send() above does not report back).
     * Tests swap the sender with BeemSMSController::$fake.
     */
    public static $fake = null;

    static function deliver(string $phone, string $message): bool
    {
        if (self::$fake) {
            return (bool) call_user_func(self::$fake, $phone, $message);
        }
        if (! config('services.beem.api_key') || ! config('services.beem.secret_key')) {
            Log::error("SMS to {$phone} not sent: BEEM_API_KEY / BEEM_SECRET_KEY missing in .env (run php artisan config:clear after adding them)");

            return false;
        }
        // same request as the order / booking SMS that reach phones (send() above, OrderController)
        $ch = curl_init(Constants::BASE_URL);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_HTTPHEADER => [
                'Authorization:Basic '.base64_encode(config('services.beem.api_key').':'.config('services.beem.secret_key')),
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode([
                'source_addr' => 'OneMile',
                'encoding' => 0,
                'schedule_time' => '',
                'message' => $message,
                'recipients' => [['recipient_id' => '1', 'dest_addr' => $phone]],
            ]),
        ]);
        $response = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        $json = is_string($response) ? json_decode($response, true) : null;
        $ok = $response !== false && $code >= 200 && $code < 300 && ($json['successful'] ?? true) && (int) ($json['valid'] ?? 1) > 0;
        if ($ok) {
            // request_id lets Beem's delivery report be looked up
            Log::info("SMS sent to {$phone}: ".substr((string) $response, 0, 300));
            try {
                (new SMSBalanceService())->deductUsage(1);
            } catch (\Throwable $e) {
                Log::error('Failed to track SMS usage: '.$e->getMessage());
            }
        } else {
            Log::error("SMS to {$phone} failed (HTTP {$code}".($curlError ? ", {$curlError}" : '').'): '.substr((string) $response, 0, 300));
        }

        return (bool) $ok;
    }

    static function sendToMany($message,$phone_array=null){
        $phone_array = $phone_array != null ? $phone_array : Constants::PHONE_ARRAY;
        foreach($phone_array as $item){
            try {
                BeemSMSController::send($item,$message,$item);
            } catch (\Throwable $th) {
                Log::error($th);
            }
        }
    }


    
}
