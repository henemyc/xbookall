<?php

namespace App\Services;

use App\Models\WhatsAppLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    private string $phoneNumberId;
    private string $accessToken;
    private string $apiVersion;
    private string $otpTemplateName;

    public function __construct()
    {
        $this->phoneNumberId = env('WHATSAPP_PHONE_NUMBER_ID', config('services.whatsapp.phone_number_id', ''));
        $this->accessToken   = env('WHATSAPP_API_TOKEN', config('services.whatsapp.api_token', ''));
        $this->apiVersion    = env('WHATSAPP_API_VERSION', 'v20.0');

        // MUST be the EXACT template name approved in Meta Business Suite.
        // Use the NEW 'gymxbook_otp' template (or fallback to 'otp' if still using the old one).
        // Add WHATSAPP_OTP_TEMPLATE_NAME=gymxbook_otp in .env to be explicit.
        $this->otpTemplateName = env('WHATSAPP_OTP_TEMPLATE_NAME', 'gymxbook_otp');
    }

    public function isConfigured(): bool
    {
        return !empty($this->phoneNumberId) && !empty($this->accessToken);
    }

    // ==================== PER-GYM SENDER (custom branded apps) ====================

    /**
     * Resolve which WhatsApp sender to use for a gym.
     *
     * Default: the platform's own number/token from .env.
     * If the gym owner is linked to a Branded App with "custom WhatsApp" enabled,
     * that app's phone_number_id / token / api version / template names are used
     * instead — so the message arrives from the gym's own WhatsApp number.
     *
     * $kind = member_welcome | member_renew | member_expired | otp | generic
     */
    private function senderFor(int $parentId, string $kind = 'generic'): array
    {
        $default = [
            'phone_number_id' => $this->phoneNumberId,
            'access_token'    => $this->accessToken,
            'api_version'     => $this->apiVersion,
            'template'        => null,       // null → caller's default template
            'branded'         => false,
            'label'           => 'platform',
        ];

        try {
            $b = \App\Models\BrandedApp::whatsappSenderForGym($parentId);
        } catch (\Throwable $e) {
            $b = null;
        }
        if (!$b) {
            return $default;
        }

        // OTP stays on the platform number unless explicitly allowed for this app.
        if ($kind === 'otp' && empty($b['otp_from_branded'])) {
            return $default;
        }

        return [
            'phone_number_id' => $b['phone_number_id'],
            'access_token'    => $b['access_token'] ?: $this->accessToken,  // blank → same WABA as platform
            'api_version'     => $b['api_version'] ?: $this->apiVersion,
            'template'        => $b['templates'][$kind] ?? null,
            'branded'         => true,
            'label'           => $b['branded_app'] . ($b['display_number'] ? ' (' . $b['display_number'] . ')' : ''),
        ];
    }

    private function messagesUrl(array $sender): string
    {
        return "https://graph.facebook.com/{$sender['api_version']}/{$sender['phone_number_id']}/messages";
    }

    /**
     * Send a business template for a gym, letting a branded sender override
     * both the sending number and the template name.
     */
    private function sendBusinessTemplate(string $kind, string $to, string $defaultTemplate, array $params, int $parentId, string $toName): array
    {
        $sender = $this->senderFor($parentId, $kind);
        $template = $sender['template'] ?: $defaultTemplate;
        return $this->sendTemplateVia($sender, $to, $template, 'en', $params, $parentId, $toName);
    }

    /**
     * Format phone number exactly like the old WhatsAppHelper
     */
    public function formatPhone(string $phone): ?string
    {
        if (empty($phone)) return null;

        $digits = preg_replace('/\D/', '', $phone);

        if (strlen($digits) < 10) return null;

        if (strlen($digits) == 10) {
            $digits = '91' . $digits;
        } elseif (strlen($digits) == 11 && $digits[0] == '0') {
            $digits = '91' . substr($digits, 1);
        } elseif (strlen($digits) == 12 && substr($digits, 0, 3) == '091') {
            $digits = '91' . substr($digits, 3);
        }

        return (strlen($digits) >= 11 && strlen($digits) <= 15) ? $digits : null;
    }

    /**
     * Send approved template message (core method)
     */
    public function sendTemplate(
        string $to,
        string $templateName,
        string $language = 'en',
        array $params = [],
        int $parentId = 0,
        string $toName = ''
    ): array {
        // Generic template send: use the gym's branded number if it has one,
        // otherwise the platform number. Template name is used as given.
        return $this->sendTemplateVia($this->senderFor($parentId, 'generic'), $to, $templateName, $language, $params, $parentId, $toName);
    }

    /**
     * Core template sender bound to an explicit sender (number/token/version).
     */
    private function sendTemplateVia(
        array $sender,
        string $to,
        string $templateName,
        string $language,
        array $params,
        int $parentId,
        string $toName
    ): array {
        if (empty($sender['phone_number_id']) || empty($sender['access_token'])) {
            return ['success' => false, 'error' => 'WhatsApp not configured'];
        }

        $formattedTo = $this->formatPhone($to);
        if (!$formattedTo) {
            $this->log($to, $toName, $templateName, $language, $params, 'failed', null, null, 'Invalid phone', $parentId, $sender);
            return ['success' => false, 'error' => 'Invalid phone number'];
        }

        $url = $this->messagesUrl($sender);

        $components = [];
        if (!empty($params)) {
            $bodyParams = [];
            foreach ($params as $key => $value) {
                $p = ['type' => 'text', 'text' => (string)$value];
                // Named template variables ({{name}}) need parameter_name;
                // positional ones ({{1}}) must NOT have it. Decided by array key.
                if (is_string($key) && $key !== '') {
                    $p['parameter_name'] = $key;
                }
                $bodyParams[] = $p;
            }
            $components[] = ['type' => 'body', 'parameters' => $bodyParams];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $formattedTo,
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => ['code' => $language],
                'components' => $components
            ]
        ];

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $sender['access_token'],
                'Content-Type' => 'application/json',
            ])->timeout(15)->post($url, $payload);

            $data = $response->json();
            $success = $response->successful() && isset($data['messages'][0]['id']);

            if ($success) {
                $messageId = $data['messages'][0]['id'];
                $this->log($formattedTo, $toName, $templateName, $language, $params, 'sent', $messageId, $data, null, $parentId, $sender);
                return ['success' => true, 'message_id' => $messageId, 'to' => $formattedTo, 'sender' => $sender['label'], 'template' => $templateName];
            }

            $error = $this->extractError($response, $data);
            $this->log($formattedTo, $toName, $templateName, $language, $params, 'failed', null, $data, $error, $parentId, $sender);
            return [
                'success' => false, 
                'error' => $error,
                'http_status' => $response->status(),
                'raw' => $data,
                'sender' => $sender['label'],
                'template' => $templateName,
            ];

        } catch (\Exception $e) {
            $this->log($formattedTo, $toName, $templateName, $language, $params, 'failed', null, null, $e->getMessage(), $parentId, $sender);
            return ['success' => false, 'error' => $e->getMessage(), 'sender' => $sender['label']];
        }
    }

    // ==================== BUSINESS TEMPLATES (Exact names from old system) ====================

    public function sendMemberWelcome(string $phone, string $memberName, string $gymName, string $expiry, int $parentId = 0): array
    {
        $params = [
            $memberName ?: 'Member',
            $gymName ?: 'Your Gym',
            $this->formatDate($expiry)
        ];
        return $this->sendBusinessTemplate('member_welcome', $phone, 'gymxbook_member_welcome', $params, $parentId, $memberName);
    }

    public function sendMemberRenew(string $phone, string $memberName, string $gymName, string $expiry, $amount, int $parentId = 0): array
    {
        $amountStr = is_numeric($amount) ? number_format((float)$amount) : (string)$amount;
        $params = [
            $memberName ?: 'Member',
            $gymName ?: 'Your Gym',
            $this->formatDate($expiry),
            $amountStr
        ];
        return $this->sendBusinessTemplate('member_renew', $phone, 'gymxbook_member_renew', $params, $parentId, $memberName);
    }

    /**
     * Gym -> Gym referral reward (sent from the PLATFORM number, parent 0).
     * Template `gymxbook_referral_reward`: {{1}} owner name, {{2}} referred gym, {{3}} days.
     */
    public function sendReferralReward(string $phone, string $ownerName, string $referredGym, int $days): array
    {
        $params = [$ownerName ?: 'there', $referredGym ?: 'A gym', (string) $days];
        return $this->sendBusinessTemplate('referral_reward', $phone, 'gymxbook_referral_reward', $params, 0, $ownerName);
    }

    /**
     * New GYM OWNER account confirmation (Hinglish), sent from the PLATFORM number.
     * Template `gxb_user_welcome` (override: WHATSAPP_OWNER_WELCOME_TEMPLATE)
     * uses NAMED variables: {{name}} owner name, {{gym_name}} gym name.
     * Never throws — registration must not fail because of WhatsApp.
     */
    public function sendOwnerWelcome(string $phone, string $ownerName, string $gymName): array
    {
        try {
            if (!$this->isConfigured()) {
                return ['success' => false, 'error' => 'WhatsApp not configured'];
            }
            $template = env('WHATSAPP_OWNER_WELCOME_TEMPLATE', 'gxb_user_welcome');
            // String keys → sent as parameter_name (named variables in Meta).
            $params = [
                'name'     => $ownerName ?: 'Gym Owner',
                'gym_name' => $gymName ?: 'Your Gym',
            ];
            $sender = $this->senderFor(0, 'generic');

            // Try the language the template was most likely created in; Meta
            // rejects a template with the wrong locale (error 132001), so fall
            // back through the common English locales before giving up.
            $languages = array_values(array_unique(array_filter([
                env('WHATSAPP_OWNER_WELCOME_LANG', 'en'), 'en', 'en_US', 'en_GB',
            ])));
            $result = ['success' => false, 'error' => 'Not sent'];
            foreach ($languages as $lang) {
                $result = $this->sendTemplateVia($sender, $phone, $template, $lang, $params, 0, $ownerName);
                if (!empty($result['success'])) {
                    return $result;
                }
                $code = $result['raw']['error']['code'] ?? null;
                if ($code !== 132001) {
                    break; // not a locale problem — retrying won't help
                }
            }
            return $result;
        } catch (\Throwable $e) {
            \Log::warning('Owner welcome WhatsApp failed: ' . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function sendMemberExpired(string $phone, string $memberName, string $expiry, int $parentId = 0): array
    {
        $params = [
            $memberName ?: 'Member',
            $this->formatDate($expiry)
        ];
        return $this->sendBusinessTemplate('member_expired', $phone, 'gymxbook_member_expired', $params, $parentId, $memberName);
    }

    /**
     * OTP — same payload flow as the working PWA
     * (gymxbook/api.php + lib/WhatsAppHelper.php::sendOtp)
     *
     * Now supports BOTH templates:
     *   - 'otp' (legacy approved)
     *   - 'gymxbook_otp' (NEW approved template)
     *
     * The template name is read from env('WHATSAPP_OTP_TEMPLATE_NAME', 'gymxbook_otp')
     * This replicates the payload + index as string '0' exactly.
     */
    public function sendOtp(string $phone, string $otp, int $parentId = 0): array
    {
        // OTP goes from the platform number unless the gym's branded app has
        // "send OTP from branded number" turned on.
        $sender = $this->senderFor($parentId, 'otp');

        if (empty($sender['phone_number_id']) || empty($sender['access_token'])) {
            return ['success' => false, 'error' => 'WhatsApp not configured'];
        }

        $formattedTo = $this->formatPhone($phone);
        if (!$formattedTo) {
            return ['success' => false, 'error' => 'Invalid phone number'];
        }

        $otp = str_pad((string)$otp, 6, '0', STR_PAD_LEFT);
        $templateName = $sender['template'] ?: $this->otpTemplateName;   // 'gymxbook_otp' / 'otp'
        $language = 'en';

        $url = $this->messagesUrl($sender);

        // === EXACT payload from working PWA WhatsAppHelper::sendOtp ===
        // Attempt 1: Body + Copy Code button (the one succeeding from api.php)
        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $formattedTo,
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => ['code' => $language],
                'components' => [
                    [
                        'type' => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => $otp]
                        ]
                    ],
                    [
                        'type' => 'button',
                        'sub_type' => 'copy_code',
                        'index' => '0',                    // string '0' — critical match
                        'parameters' => [
                            ['type' => 'coupon_code', 'coupon_code' => $otp]
                        ]
                    ]
                ]
            ]
        ];

        $result = $this->sendRawPayload($url, $payload, $formattedTo, $templateName, $otp, $parentId, $sender);
        if ($result['success']) return $result;

        // Attempt 2: Body + URL (PWA fallback)
        $payload['template']['components'][1] = [
            'type' => 'button',
            'sub_type' => 'url',
            'index' => '0',
            'parameters' => [['type' => 'text', 'text' => $otp]]
        ];
        $result = $this->sendRawPayload($url, $payload, $formattedTo, $templateName, $otp, $parentId, $sender);
        if ($result['success']) return $result;

        // Attempt 3: Body only
        $payload['template']['components'] = [
            ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $otp]]]
        ];
        return $this->sendRawPayload($url, $payload, $formattedTo, $templateName, $otp, $parentId, $sender);
    }

    private function sendRawPayload(string $url, array $payload, string $to, string $template, string $otp, int $parentId, ?array $sender = null): array
    {
        $sender = $sender ?: $this->senderFor(0);
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $sender['access_token'],
                'Content-Type' => 'application/json',
            ])->timeout(15)->post($url, $payload);

            $data = $response->json();

            if ($response->successful() && isset($data['messages'][0]['id'])) {
                $msgId = $data['messages'][0]['id'];
                $this->log($to, 'OTP', $template, 'en', [$otp], 'sent', $msgId, $data, null, $parentId, $sender);
                return ['success' => true, 'message_id' => $msgId, 'to' => $to, 'response' => $data, 'sender' => $sender['label']];
            }

            $error = $this->extractError($response, $data);
            $this->log($to, 'OTP', $template, 'en', [$otp], 'failed', null, $data, $error, $parentId, $sender);
            return [
                'success' => false, 
                'error' => $error,
                'http_status' => $response->status(),
                'raw_response' => $data,
                'response' => $data,
                'sender' => $sender['label'],
            ];

        } catch (\Exception $e) {
            $this->log($to, 'OTP', $template, 'en', [$otp], 'failed', null, null, $e->getMessage(), $parentId, $sender);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Super-admin helper: send a test message through a branded app's sender
     * (used by the "Send test" button on the Branded App form).
     */
    public function sendBrandedTest(\App\Models\BrandedApp $app, string $to, string $kind = 'member_welcome'): array
    {
        $cfg = $app->whatsappSender();
        if (!$cfg) {
            return ['success' => false, 'error' => 'Custom WhatsApp is not enabled or Phone Number ID is empty for this app.'];
        }
        $sender = [
            'phone_number_id' => $cfg['phone_number_id'],
            'access_token'    => $cfg['access_token'] ?: $this->accessToken,
            'api_version'     => $cfg['api_version'] ?: $this->apiVersion,
            'template'        => $cfg['templates'][$kind] ?? null,
            'branded'         => true,
            'label'           => $cfg['branded_app'] . ' (test)',
        ];
        $defaults = \App\Models\BrandedApp::WHATSAPP_TEMPLATE_KEYS;
        $template = $sender['template'] ?: ($defaults[$kind] ?? null);
        if (!$template) {
            return ['success' => false, 'error' => "No template name configured for '{$kind}'."];
        }
        $expiry = $this->formatDate(now()->addDays(30));
        $params = match ($kind) {
            'member_renew'   => ['Test Member', $app->name, $expiry, '1,000'],
            'member_expired' => ['Test Member', $expiry],
            default          => ['Test Member', $app->name, $expiry],
        };
        return $this->sendTemplateVia($sender, $to, $template, 'en', $params, 0, 'Branded test');
    }

    // ==================== LOGGING ====================

    private function log($to, $toName, $template, $language, $params, $status, $messageId = null, $response = null, $error = null, $parentId = 0, ?array $sender = null)
    {
        try {
            WhatsAppLog::create([
                'parent_id'     => $parentId,
                'to_number'     => $to,
                'to_name'       => $toName,
                'template_name' => $template,
                'message'       => is_array($params) ? json_encode($params) : $params,
                'message_id'    => $messageId,
                'status'        => $status,
                'response'      => is_array($response) ? json_encode($response) : $response,
                'sender_phone_number_id' => $sender['phone_number_id'] ?? $this->phoneNumberId,
            ]);
        } catch (\Exception $e) {
            Log::error('WhatsApp log failed: ' . $e->getMessage());
        }
    }

    private function formatDate($date): string
    {
        if (empty($date)) return 'N/A';
        try {
            return \Carbon\Carbon::parse($date)->format('d-m-Y');
        } catch (\Exception $e) {
            return (string)$date;
        }
    }

    // ==================== STATS ====================

    public function getMonthlyStats(int $parentId, ?string $month = null): array
    {
        $month = $month ?? now()->format('Y-m');
        return WhatsAppLog::where('parent_id', $parentId)
            ->where('created_at', 'like', $month . '%')
            ->selectRaw('template_name, COUNT(*) as count')
            ->groupBy('template_name')
            ->pluck('count', 'template_name')
            ->toArray();
    }

    public function getTotalCount(int $parentId, ?string $month = null): int
    {
        $query = WhatsAppLog::where('parent_id', $parentId)->where('status', 'sent');
        if ($month) {
            $query->where('created_at', 'like', $month . '%');
        }
        return $query->count();
    }

    public function getConfig(): array
    {
        return [
            'configured'        => $this->isConfigured(),
            'phone_number_id'   => $this->phoneNumberId ?: 'NOT SET',
            'api_version'       => $this->apiVersion,
            'token_length'      => $this->accessToken ? strlen($this->accessToken) : 0,
            'token_preview'     => $this->accessToken ? substr($this->accessToken, 0, 15) . '...' : 'MISSING',
            'api_url_used'      => "https://graph.facebook.com/{$this->apiVersion}/{$this->phoneNumberId}/messages",
            'otp_template_name' => $this->otpTemplateName,
        ];
    }

    /**
     * Test authentication + basic connectivity
     */
    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'error' => 'WhatsApp not configured (missing phone_number_id or token)'];
        }

        // Simple test: get phone number info (this validates token + phone_number_id)
        $url = "https://graph.facebook.com/{$this->apiVersion}/{$this->phoneNumberId}";

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->accessToken,
            ])->timeout(15)->get($url);

            $data = $response->json();

            if ($response->successful() && isset($data['id'])) {
                return [
                    'success' => true,
                    'message' => 'Authentication successful',
                    'phone_number_id' => $data['id'] ?? $this->phoneNumberId,
                    'display_phone_number' => $data['display_phone_number'] ?? null,
                    'verified_name' => $data['verified_name'] ?? null,
                ];
            }

            $error = $data['error']['message'] ?? 'Authentication failed';
            $result = [
                'success' => false,
                'error' => $error,
                'full_error' => $data['error'] ?? $data,
                'http_status' => $response->status(),
            ];

            // Very common case: token expired / user logged out
            if (str_contains(strtolower($error), 'logged out') || ($data['error']['code'] ?? 0) == 190) {
                $result['hint'] = 'TOKEN IS DEAD. Generate a fresh "Never expire" token in Meta Business Suite.';
                $result['next_step'] = '1. Meta Business Settings → System Users → Select user → Generate new token (Never expire)  2. Update .env  3. php artisan config:clear';
            }

            return $result;

        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Get detailed error from Meta response
     */
    private function extractError($response, $data): string
    {
        if (isset($data['error']['message'])) {
            $msg = $data['error']['message'];
            if (isset($data['error']['error_user_msg'])) {
                $msg .= ' | ' . $data['error']['error_user_msg'];
            }
            if (isset($data['error']['code'])) {
                $msg .= ' (code: ' . $data['error']['code'] . ')';
            }
            return $msg;
        }

        if (isset($data['error'])) {
            return is_string($data['error']) ? $data['error'] : json_encode($data['error']);
        }

        // Sometimes Meta returns error at top level
        if (isset($data['message'])) {
            return $data['message'];
        }

        return $response->successful() ? 'Unknown API error' : 'HTTP ' . $response->status();
    }

    /**
     * === DIAGNOSTIC METHOD ===
     * Run this in tinker to debug "Authentication Error"
     */
    public function diagnose(): array
    {
        $results = [
            'timestamp' => now()->toDateTimeString(),
            'env_values' => [
                'WHATSAPP_PHONE_NUMBER_ID' => env('WHATSAPP_PHONE_NUMBER_ID') ?: 'MISSING',
                'WHATSAPP_API_TOKEN_length' => env('WHATSAPP_API_TOKEN') ? strlen(env('WHATSAPP_API_TOKEN')) : 0,
                'WHATSAPP_API_VERSION' => env('WHATSAPP_API_VERSION') ?: 'MISSING (default v20.0)',
                'WHATSAPP_API_URL' => env('WHATSAPP_API_URL') ?: 'NOT SET',
                'WHATSAPP_OTP_TEMPLATE_NAME' => env('WHATSAPP_OTP_TEMPLATE_NAME') ?: 'otp (default)',
            ],
            'service' => [
                'phoneNumberId' => $this->phoneNumberId ?: 'EMPTY',
                'accessToken_length' => strlen($this->accessToken ?? ''),
                'accessToken_preview' => $this->accessToken ? substr($this->accessToken, 0, 25) . '...' : 'MISSING',
                'apiVersion' => $this->apiVersion,
                'otpTemplateName' => $this->otpTemplateName,
                'isConfigured' => $this->isConfigured(),
            ],
        ];

        // Test 1: Basic connection to phone number endpoint (this often reveals auth problems)
        $results['connection_test'] = $this->testConnection();

        // Test 2: Show what the OTP send URL would be
        $results['send_url'] = "https://graph.facebook.com/{$this->apiVersion}/{$this->phoneNumberId}/messages";

        return $results;
    }

    /**
     * Debug helper for OTP (shows what would be sent)
     */
    public function debugSendOtp(string $phone, string $otp, int $parentId = 0): array
    {
        $formattedTo = $this->formatPhone($phone);
        $otp = str_pad($otp, 6, '0', STR_PAD_LEFT);

        return [
            'configured'      => $this->isConfigured(),
            'phone_number_id' => $this->phoneNumberId,
            'api_version'     => $this->apiVersion,
            'token_preview'   => $this->accessToken ? substr($this->accessToken, 0, 20) . '...' : 'MISSING',
            'formatted_phone' => $formattedTo,
            'url'             => "https://graph.facebook.com/{$this->apiVersion}/{$this->phoneNumberId}/messages",
            'first_attempt'   => 'copy_code',
            'template_name'   => $this->otpTemplateName,
        ];
    }
}
