<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Models\SubscriptionOrder;
use App\Models\User;
use App\Services\CashfreeService;
use App\Services\RazorpayService;
use App\Services\PayUService;
use App\Services\PhonePeService;
use App\Services\InstamojoService;
use App\Services\Payments\PaymentGatewayManager;
use App\Models\PaymentGatewaySetting;
use App\Models\Setting;
use App\Models\SubscriptionTier;
use App\Models\SubscriptionTierPrice;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SubscriptionController extends BaseController
{
    public function plans(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user) return $this->error('Unauthorized', 401);

        if (!$this->isSubscriptionUser($user)) {
            return $this->error('Only gym owners can manage subscription', 403);
        }

        $this->ensureTrialDiscountColumns();

        // New SaaS tier system: Bronze / Silver / Gold with duration pricing.
        $tiers = [];
        $trialOffer = $this->getTrialOffer($user);

        if (\Illuminate\Support\Facades\Schema::hasTable('subscription_tiers')) {
            $cardFeaturesByTier = [];
            if (\Illuminate\Support\Facades\Schema::hasTable('subscription_tier_card_features')) {
                foreach (DB::table('subscription_tier_card_features')
                    ->where('is_visible', true)
                    ->orderBy('sort_order')
                    ->get() as $cf) {
                    $cardFeaturesByTier[(int) $cf->subscription_tier_id][] = [
                        'id' => $cf->id,
                        'label' => $cf->feature_label,
                        'is_included' => (bool) $cf->is_included,
                        'tooltip' => $cf->tooltip_text,
                        'sort_order' => $cf->sort_order,
                    ];
                }
            }

            $tiers = SubscriptionTier::with(['features', 'prices' => function ($q) {
                    $q->orderBy('sort_order')->orderBy('duration_months');
                }])
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get()
                ->map(function ($tier) use ($cardFeaturesByTier, $trialOffer) {
                    $code = strtolower($tier->code ?? '');
                    $discountForTier = 0;
                    if ($trialOffer && ($trialOffer['is_active'] ?? false)) {
                        $discounts = $trialOffer['discounts'] ?? [];
                        $discountForTier = $discounts[$code] ?? 0;
                    }

                    return [
                        'id' => $tier->id,
                        'code' => $tier->code,
                        'name' => $tier->name,
                        'description' => $tier->description,
                        'badge_text' => $tier->badge_text,
                        'is_active' => (bool) $tier->is_active,
                        'is_coming_soon' => (bool) $tier->is_coming_soon,
                        'features' => $tier->features->map(function ($feature) {
                            return [
                                'id' => $feature->id,
                                'key' => $feature->feature_key,
                                'label' => $feature->feature_label,
                                'value_type' => $feature->value_type,
                                'value' => $feature->castValue(),
                                'raw_value' => $feature->value,
                                'is_highlighted' => (bool) $feature->is_highlighted,
                                'sort_order' => $feature->sort_order,
                            ];
                        })->values(),
                        'card_features' => $cardFeaturesByTier[$tier->id] ?? [],
                        'prices' => $tier->prices->map(function ($price) use ($code, $trialOffer, $tier) {
                            $original = (float) $price->price;
                            $months = max(1, (int) $price->duration_months);
                            // Task 59: percent "first-year" offer on 12-month prices, flat ₹ on shorter ones.
                            $discountForTier = $this->trialDiscountAmount($trialOffer, $code, $months, $original);
                            $hasDiscount = $discountForTier > 0;
                            $discounted = $hasDiscount ? max(1, round($original - $discountForTier, 2)) : $original;
                            // Annual-first helpers for the paywall UI
                            $monthly = $tier->prices->firstWhere('duration_months', 1);
                            $monthlyPrice = $monthly ? (float) $monthly->price : null;
                            $perMonth = round(($hasDiscount ? $discounted : $original) / $months, 0);
                            $annualSaving = ($monthlyPrice && $months >= 12) ? max(0, round($monthlyPrice * $months - $original, 0)) : 0;
                            $freeMonths = ($monthlyPrice && $months >= 12 && $monthlyPrice > 0) ? (int) floor($annualSaving / $monthlyPrice) : 0;
                            return [
                                'per_month' => $perMonth,
                                'annual_saving' => $annualSaving,
                                'free_months_text' => $freeMonths > 0 ? ($freeMonths . ' month' . ($freeMonths == 1 ? '' : 's') . ' free') : null,
                                'is_default' => $months >= 12,
                                'id' => $price->id,
                                'billing_cycle' => $price->billing_cycle,
                                'duration_months' => $price->duration_months,
                                'price' => $hasDiscount ? $discounted : $original,
                                'original_price' => $original,
                                'discounted_price' => $discounted,
                                'discount_amount' => $hasDiscount ? $discountForTier : 0,
                                'has_trial_discount' => $hasDiscount,
                                'strike_price' => $price->strike_price === null ? null : (float) $price->strike_price,
                                'discount_text' => $hasDiscount
                                    ? ($months >= 12 && !empty($trialOffer['percent'])
                                        ? ('Trial Offer: ' . $trialOffer['percent'] . '% OFF first year')
                                        : ('Trial Offer: Rs ' . $discountForTier . ' OFF'))
                                    : $price->discount_text,
                                'is_active' => (bool) $price->is_active,
                                'sort_order' => $price->sort_order,
                            ];
                        })->values(),
                        'trial_discount_amount' => $discountForTier,
                    ];
                })->values();
        }

        // Legacy plans are still returned for backward compatibility until the
        // payment phase is fully switched to tier prices.
        $legacyPlans = Subscription::where('package_amount', '>', 0)
            ->orderBy('package_amount')
            ->get();

        $currentLegacy = null;
        $currentTier = null;
        $daysLeft = null;
        $isExpired = false;

        if ($user->subscription) {
            $currentLegacy = Subscription::find($user->subscription);
        }
        if (!empty($user->subscription_tier_id) && \Illuminate\Support\Facades\Schema::hasTable('subscription_tiers')) {
            $currentTier = SubscriptionTier::with('features', 'prices')->find($user->subscription_tier_id);
        }

        $expiry = $user->subscription_ends_at ?: $user->subscription_expire_date;
        if ($expiry) {
            $daysLeft = (int) now('Asia/Kolkata')->startOfDay()->diffInDays($expiry, false);
            $isExpired = $daysLeft < 0;
        }

        $gateway = $this->defaultGateway();
        $cashfree = $gateway && $gateway->gateway_key === 'cashfree'
            ? new CashfreeService($gateway)
            : new CashfreeService();

        return $this->success([
            'tiers' => $tiers,
            'plans' => $legacyPlans,
            'current_subscription' => $currentLegacy,
            'current_tier' => $currentTier,
            'current_tier_id' => $user->subscription_tier_id,
            'current_price_id' => $user->subscription_price_id,
            'subscription_status' => $user->subscription_status,
            'days_left' => $daysLeft,
            'is_expired' => $isExpired,
            'subscription_expire_date' => $expiry ? \Carbon\Carbon::parse($expiry)->toDateString() : null,
            'trial_offer' => $trialOffer,
            // Task 59 paywall extras: honest social proof + annual-first default + value ledger.
            'live_gyms' => $this->liveGymCount(),
            'default_duration_months' => 12,
            // Super-admin WhatsApp number → "Help me choose a plan" card (hidden if empty)
            'support_phone' => preg_replace('/\D/', '', (string) \App\Models\Setting::getValue('support_phone', 1, '')),
            // Phase/ledger for trial gyms AND expired paid gyms (soft landing); null while a paid plan is active.
            'trial' => (function () use ($user) {
                try {
                    $svc = app(\App\Services\TrialService::class);
                    return $svc->phase($user) === 'paid' ? null : $svc->progress($user);
                } catch (\Throwable $e) {
                    return null;
                }
            })(),
            'default_gateway' => $gateway ? [
                'key' => $gateway->gateway_key,
                'name' => $gateway->name,
                'mode' => $gateway->mode,
                'enabled' => $gateway->enabled,
            ] : null,
            'cashfree_configured' => $cashfree->isConfigured(),
        ]);
    }

    public function createPaymentLink(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user) return $this->error('Unauthorized', 401);

        if (!$this->isSubscriptionUser($user)) {
            return $this->error('Only gym owners can buy subscription', 403);
        }

        $this->ensureTrialDiscountColumns();
        $trialOffer = $this->getTrialOffer($user);

        $gateway = $this->defaultGateway();
        if (!$gateway || !$gateway->enabled) {
            return $this->error('No payment gateway is enabled. Please contact support.', 503);
        }

        if (!in_array($gateway->gateway_key, ['cashfree', 'razorpay', 'payu', 'phonepe', 'instamojo'])) {
            return $this->error($gateway->name . ' is selected as default but is not supported for subscription payments yet.', 400);
        }

        $cashfree = null;
        $razorpay = null;
        $payu = null;
        $phonepe = null;
        $instamojo = null;
        if ($gateway->gateway_key === 'cashfree') {
            $cashfree = new CashfreeService($gateway);
            if (!$cashfree->isConfigured()) return $this->error('Cashfree credentials are not configured in Super Admin → Payment Gateways.', 503);
        }
        if ($gateway->gateway_key === 'razorpay') {
            $razorpay = new RazorpayService($gateway);
            if (!$razorpay->isConfigured()) return $this->error('Razorpay credentials are not configured in Super Admin → Payment Gateways.', 503);
        }
        if ($gateway->gateway_key === 'payu') {
            $payu = new PayUService($gateway);
            if (!$payu->isConfigured()) return $this->error('PayU merchant key/salt are not configured in Super Admin → Payment Gateways.', 503);
        }
        if ($gateway->gateway_key === 'phonepe') {
            $phonepe = new PhonePeService($gateway);
            if (!$phonepe->isConfigured()) return $this->error('PhonePe merchant id/salt key/salt index are not configured in Super Admin → Payment Gateways.', 503);
        }
        if ($gateway->gateway_key === 'instamojo') {
            $instamojo = new InstamojoService($gateway);
            if (!$instamojo->isConfigured()) return $this->error('Instamojo API key/auth token are not configured in Super Admin → Payment Gateways.', 503);
        }

        $request->validate([
            'type' => 'nullable|in:renew,upgrade,topup',
            'plan_id' => 'nullable|integer|exists:subscriptions,id',
            'subscription_tier_id' => 'nullable|integer|exists:subscription_tiers,id',
            'subscription_tier_price_id' => 'nullable|integer|exists:subscription_tier_prices,id',
        ]);

        $type = $request->input('type', 'topup');
        $isTierFlow = $request->filled('subscription_tier_price_id');
        $tier = null;
        $tierPrice = null;
        $legacyPlan = null;
        $planId = 0;
        $tierId = null;
        $tierPriceId = null;
        $billingCycle = null;
        $durationMonths = null;

        $discountAmount = 0;
        $originalAmount = 0;

        if ($isTierFlow) {
            $tierPrice = SubscriptionTierPrice::with('tier')->find((int) $request->subscription_tier_price_id);
            if (!$tierPrice || !$tierPrice->tier) return $this->error('Invalid subscription duration selected.', 400);
            $tier = $tierPrice->tier;
            if (!$tier->is_active || $tier->is_coming_soon) return $this->error($tier->name . ' is coming soon.', 400);
            if (!$tierPrice->is_active) return $this->error('Selected duration is not active. Please choose another option.', 400);
            if ($request->filled('subscription_tier_id') && (int) $request->subscription_tier_id !== (int) $tier->id) {
                return $this->error('Plan and price selection mismatch.', 400);
            }

            $originalAmount = round((float) $tierPrice->price, 2);
            $amount = $originalAmount;

            // Apply trial discount if active (Task 59: % on 12-month, flat ₹ on shorter)
            if ($trialOffer && ($trialOffer['is_active'] ?? false)) {
                $code = strtolower($tier->code ?? '');
                $discountAmount = $this->trialDiscountAmount($trialOffer, $code, (int) $tierPrice->duration_months, $originalAmount);
                if ($discountAmount > 0) {
                    $amount = max(1, round($originalAmount - $discountAmount, 2));
                }
            }

            $title = $tier->name . ' - ' . $tierPrice->duration_months . ' Month' . ($tierPrice->duration_months == 1 ? '' : 's');
            if ($discountAmount > 0) {
                $title .= ' (Trial -Rs' . $discountAmount . ')';
            }
            $tierId = $tier->id;
            $tierPriceId = $tierPrice->id;
            $billingCycle = $tierPrice->billing_cycle;
            $durationMonths = $tierPrice->duration_months;
        } else {
            if (!$request->filled('plan_id')) return $this->error('Please select a subscription plan.', 422);
            $legacyPlan = Subscription::find((int) $request->plan_id);
            if (!$legacyPlan || (float) $legacyPlan->package_amount <= 0) return $this->error('Invalid subscription plan', 400);
            $originalAmount = round((float) $legacyPlan->package_amount, 2);
            $amount = $originalAmount;
            $title = $legacyPlan->title ?? 'Plan';
            $planId = $legacyPlan->id;
            $billingCycle = $legacyPlan->interval ?? null;
            $durationMonths = $this->monthsForInterval($legacyPlan->interval ?? 'monthly');
        }

        if ($amount < 1) return $this->error('Invalid payment amount', 400);

        // Close any of this user's links that have passed the 24h validity window.
        SubscriptionOrder::expireStaleLinks((int) $user->id);

        $linkTtlHours = SubscriptionOrder::LINK_TTL_HOURS;
        $linkExpiresAt = now()->addHours($linkTtlHours);
        $hasExpiresAt = \Illuminate\Support\Facades\Schema::hasColumn('subscription_orders', 'expires_at');

        // Reuse a still-valid link for the same plan/price (avoid piling up links)
        // as long as it has at least 30 minutes of life left.
        $existingQuery = SubscriptionOrder::where('parent_id', $user->id)
            ->where(function ($q) use ($gateway) {
                $q->where('gateway', $gateway->gateway_key);
                if ($gateway->gateway_key === 'cashfree') $q->orWhereNull('gateway');
            })
            ->whereIn('status', SubscriptionOrder::OPEN_STATUSES)
            ->where('amount', $amount);

        if ($isTierFlow) $existingQuery->where('subscription_tier_price_id', $tierPriceId);
        else $existingQuery->where('plan_id', $planId);

        $existing = $existingQuery->latest()->first();
        if ($existing && $existing->link_url && $existing->link_id && $existing->secondsUntilExpiry() > 30 * 60) {
            return $this->success([
                'order_id' => $existing->order_id,
                'link_id' => $existing->link_id,
                'payment_link' => $existing->link_url,
                'amount' => (float) $existing->amount,
                'gateway' => $existing->gateway ?: $gateway->gateway_key,
                'reused' => true,
                'expires_in_seconds' => $existing->secondsUntilExpiry(),
                'expires_at' => $existing->linkExpiresAt()?->toIso8601String(),
            ], 'Existing payment link reused');
        }

        SubscriptionOrder::where('parent_id', $user->id)
            ->where(function ($q) use ($gateway) {
                $q->where('gateway', $gateway->gateway_key);
                if ($gateway->gateway_key === 'cashfree') $q->orWhereNull('gateway');
            })
            ->whereIn('status', SubscriptionOrder::OPEN_STATUSES)
            ->update(['status' => 'EXPIRED', 'gateway_status' => 'EXPIRED']);

        $itemIdForOrder = $isTierFlow ? ('T' . $tierId . 'P' . $tierPriceId) : ('P' . $planId);
        $orderId = 'GXB_' . $user->id . '_' . $itemIdForOrder . '_' . now('Asia/Kolkata')->format('YmdHis') . '_' . strtoupper(Str::random(6));
        $linkId = 'gxb_' . strtolower($orderId);
        $rawCustomerPhone = $user->phone_number
            ?: Setting::getValue('company_phone', (int) $user->id, '')
            ?: Setting::getValue('phone', (int) $user->id, '')
            ?: '';
        $customerPhone = $this->cleanPhone($rawCustomerPhone);
        $razorpayCustomerPhone = $this->razorpayPhone($customerPhone);
        $customerEmail = filter_var($user->email, FILTER_VALIDATE_EMAIL) ? $user->email : 'support@gymxbook.com';

        $createOrder = function (array $extra) use ($orderId, $user, $planId, $tierId, $tierPriceId, $type, $billingCycle, $durationMonths, $amount, $discountAmount, $originalAmount, $linkExpiresAt, $hasExpiresAt) {
            $base = [
                'order_id' => $orderId,
                'parent_id' => $user->id,
                'plan_id' => $planId,
                'subscription_tier_id' => $tierId,
                'subscription_tier_price_id' => $tierPriceId,
                'order_type' => $type,
                'billing_cycle' => $billingCycle,
                'duration_months' => $durationMonths,
                'amount' => $amount,
            ];
            if ($hasExpiresAt) {
                $base['expires_at'] = $linkExpiresAt;
            }
            // Store discount if column exists (migration may add later)
            if ($discountAmount > 0 && \Illuminate\Support\Facades\Schema::hasColumn('subscription_orders', 'discount_amount')) {
                $base['discount_amount'] = $discountAmount;
                if (\Illuminate\Support\Facades\Schema::hasColumn('subscription_orders', 'original_amount')) {
                    $base['original_amount'] = $originalAmount;
                }
            }
            return SubscriptionOrder::create(array_merge($base, $extra));
        };

        $returnPayload = function (SubscriptionOrder $created, string $gatewayKey, string $gatewayName, bool $sandbox = false) use ($amount, $discountAmount, $originalAmount, $linkTtlHours, $linkExpiresAt) {
            return $this->success([
                'order_id' => $created->order_id,
                'link_id' => $created->link_id,
                'payment_link' => $created->link_url,
                'amount' => $amount,
                'original_amount' => $originalAmount ?: $amount,
                'discount_amount' => $discountAmount,
                'gateway' => $gatewayKey,
                'gateway_name' => $gatewayName,
                'expires_in_seconds' => $linkTtlHours * 3600,
                'expires_at' => $linkExpiresAt->toIso8601String(),
                'sandbox' => $sandbox,
            ], 'Payment link created');
        };

        $data = [];
        $result = [];

        if ($gateway->gateway_key === 'cashfree') {
            $linkData = [
                'link_id' => $linkId,
                'link_amount' => $amount,
                'link_currency' => 'INR',
                'link_purpose' => 'GymXBook Subscription - ' . $title,
                'link_expiry_time' => $linkExpiresAt->copy()->setTimezone('UTC')->format('Y-m-d\TH:i:s\Z'),
                'customer_details' => ['customer_name' => $user->name ?: 'Gym Owner', 'customer_email' => $customerEmail, 'customer_phone' => $customerPhone],
                'link_notify' => ['send_email' => false, 'send_sms' => false],
                'link_meta' => ['return_url' => url('/subscription/return?order_id=' . urlencode($orderId)), 'notify_url' => url('/api/v1/subscription/webhook')],
                'link_notes' => ['order_id' => $orderId, 'plan_id' => (string) $planId, 'subscription_tier_id' => (string) ($tierId ?? ''), 'subscription_tier_price_id' => (string) ($tierPriceId ?? ''), 'user_id' => (string) $user->id, 'order_type' => $type, 'gateway' => 'cashfree', 'app' => 'gymxbook_flutter'],
            ];
            $result = $cashfree->createPaymentLink($linkData);
            $data = $result['data'] ?? [];
            if (($result['status'] ?? 500) >= 200 && ($result['status'] ?? 500) < 300 && !empty($data['link_url'])) {
                $created = $createOrder(['gateway' => 'cashfree', 'gateway_status' => $data['link_status'] ?? 'CREATED', 'status' => $data['link_status'] ?? 'CREATED', 'link_id' => $data['link_id'] ?? $linkId, 'link_url' => $data['link_url'], 'cf_order_id' => $data['cf_link_id'] ?? null]);
                return $returnPayload($created, 'cashfree', $gateway->name, $cashfree->isSandbox());
            }
        } elseif ($gateway->gateway_key === 'razorpay') {
            $result = $razorpay->createPaymentLink([
                'amount' => (int) round($amount * 100),
                'currency' => 'INR',
                'accept_partial' => false,
                'description' => 'GymXBook Subscription - ' . $title,
                'reference_id' => $orderId,
                'customer' => ['name' => $user->name ?: 'Gym Owner', 'email' => $customerEmail, 'contact' => $razorpayCustomerPhone],
                'notify' => ['sms' => false, 'email' => false],
                'reminder_enable' => false,
                'expire_by' => $linkExpiresAt->timestamp,
                'callback_url' => url('/api/v1/subscription/webhook/razorpay?order_id=' . urlencode($orderId)),
                'callback_method' => 'get',
                'notes' => ['order_id' => $orderId, 'plan_id' => (string) $planId, 'subscription_tier_id' => (string) ($tierId ?? ''), 'subscription_tier_price_id' => (string) ($tierPriceId ?? ''), 'user_id' => (string) $user->id, 'order_type' => $type, 'gateway' => 'razorpay', 'app' => 'gymxbook_flutter'],
            ]);
            $data = $result['data'] ?? [];
            if (($result['status'] ?? 500) >= 200 && ($result['status'] ?? 500) < 300 && !empty($data['short_url'])) {
                $created = $createOrder(['gateway' => 'razorpay', 'gateway_order_id' => $data['id'] ?? null, 'gateway_status' => strtoupper($data['status'] ?? 'CREATED'), 'status' => strtoupper($data['status'] ?? 'CREATED'), 'link_id' => $data['id'] ?? $linkId, 'link_url' => $data['short_url'], 'cf_order_id' => null]);
                return $returnPayload($created, 'razorpay', $gateway->name, $gateway->mode !== 'production');
            }
        } elseif ($gateway->gateway_key === 'payu') {
            $created = $createOrder(['gateway' => 'payu', 'gateway_order_id' => $orderId, 'gateway_status' => 'CREATED', 'status' => 'CREATED', 'link_id' => $orderId, 'link_url' => url('/payment/payu/redirect/' . urlencode($orderId)), 'cf_order_id' => null]);
            return $returnPayload($created, 'payu', $gateway->name, $gateway->mode !== 'production');
        } elseif ($gateway->gateway_key === 'phonepe') {
            $result = $phonepe->createPayPage(['transaction_id' => $orderId, 'user_id' => (string) $user->id, 'amount_paise' => (int) round($amount * 100), 'redirect_url' => url('/api/v1/subscription/webhook/phonepe?order_id=' . urlencode($orderId)), 'callback_url' => url('/api/v1/subscription/webhook/phonepe?order_id=' . urlencode($orderId)), 'phone' => $customerPhone]);
            $data = $result['data'] ?? [];
            $redirectUrl = $data['data']['instrumentResponse']['redirectInfo']['url'] ?? null;
            if (($result['status'] ?? 500) >= 200 && ($result['status'] ?? 500) < 300 && $redirectUrl) {
                $created = $createOrder(['gateway' => 'phonepe', 'gateway_order_id' => $orderId, 'gateway_status' => $data['code'] ?? 'CREATED', 'status' => 'CREATED', 'link_id' => $orderId, 'link_url' => $redirectUrl, 'cf_order_id' => null]);
                return $returnPayload($created, 'phonepe', $gateway->name, $gateway->mode !== 'production');
            }
        } elseif ($gateway->gateway_key === 'instamojo') {
            $result = $instamojo->createPaymentRequest(['purpose' => 'GymXBook Subscription - ' . $title, 'amount' => number_format($amount, 2, '.', ''), 'buyer_name' => $user->name ?: 'Gym Owner', 'email' => $customerEmail, 'phone' => $customerPhone, 'redirect_url' => url('/api/v1/subscription/webhook/instamojo?order_id=' . urlencode($orderId)), 'webhook' => url('/api/v1/subscription/webhook/instamojo?order_id=' . urlencode($orderId)), 'allow_repeated_payments' => 'False', 'send_email' => 'False', 'send_sms' => 'False', 'expires_at' => $linkExpiresAt->copy()->setTimezone('UTC')->format('Y-m-d\TH:i:s\Z')]);
            $data = $result['data'] ?? [];
            $paymentRequest = $data['payment_request'] ?? [];
            $paymentRequestId = $paymentRequest['id'] ?? null;
            $longUrl = $paymentRequest['longurl'] ?? null;
            if (!empty($data['success']) && $paymentRequestId && $longUrl) {
                $created = $createOrder(['gateway' => 'instamojo', 'gateway_order_id' => $paymentRequestId, 'gateway_status' => strtoupper($paymentRequest['status'] ?? 'CREATED'), 'status' => 'CREATED', 'link_id' => $paymentRequestId, 'link_url' => $longUrl, 'cf_order_id' => null]);
                return $returnPayload($created, 'instamojo', $gateway->name, $gateway->mode !== 'production');
            }
        }

        Log::warning('Payment link create failed', ['gateway' => $gateway->gateway_key, 'status' => $result['status'] ?? null, 'data' => $data]);
        return $this->error($data['message'] ?? $data['error']['description'] ?? $data['error'] ?? 'Failed to create payment link', 400, $data);
    }

    public function verify(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user) return $this->error('Unauthorized', 401);

        if (!$this->isSubscriptionUser($user)) {
            return $this->error('Only gym owners can verify subscription payments', 403);
        }


        $orderId = trim((string) $request->get('order_id', ''));
        if (!$orderId) return $this->error('Order ID required', 400);

        $order = SubscriptionOrder::where('order_id', $orderId)
            ->where('parent_id', $user->id)
            ->first();

        if (!$order) return $this->error('Order not found', 404);

        if ($order->status === 'PAID') {
            $user->refresh();
            $plan = Subscription::find($order->plan_id);
            return $this->success([
                'status' => 'PAID',
                'plan_title' => $plan?->title,
                'new_expiry' => optional($user->subscription_expire_date)->toDateString(),
                'message' => 'Payment already confirmed',
            ]);
        }

        if (in_array($order->status, ['FAILED', 'CANCELLED', 'EXPIRED', 'USER_DROPPED'])) {
            return $this->success([
                'status' => $order->status,
                'message' => 'Payment ' . strtolower(str_replace('_', ' ', $order->status)),
            ]);
        }

        $orderGatewayKey = $order->gateway ?: 'cashfree';

        // 24h validity: if the link is past its expiry, still ask the gateway once
        // (payment might have happened at the last second), otherwise close it.
        if ($order->isLinkExpired()) {
            $late = $this->lateGatewayCheck($order, $orderGatewayKey);
            if ($late) return $late;
            $order->markExpired();
            return $this->success([
                'status' => 'EXPIRED',
                'message' => 'Payment link expired. Please create a new payment request.',
            ]);
        }
        if (!in_array($orderGatewayKey, ['cashfree', 'razorpay', 'payu', 'phonepe', 'instamojo'])) {
            return $this->error('Verification for this gateway is not integrated yet. Please contact support.', 400);
        }

        if ($orderGatewayKey === 'instamojo') {
            return $this->verifyInstamojoOrder($order);
        }

        if ($orderGatewayKey === 'phonepe') {
            return $this->verifyPhonePeOrder($order);
        }

        if ($orderGatewayKey === 'payu') {
            return $this->verifyPayUOrder($order);
        }

        if (!$order->link_id) {
            return $this->error('Payment link reference missing. Please create a new payment link.', 400);
        }

        if ($orderGatewayKey === 'razorpay') {
            return $this->verifyRazorpayOrder($order);
        }

        $cashfree = new CashfreeService(PaymentGatewayManager::find('cashfree'));
        $res = $cashfree->getPaymentLink($order->link_id);
        $data = $res['data'] ?? [];
        $linkStatus = strtoupper((string) ($data['link_status'] ?? $order->status));

        if (in_array($linkStatus, ['PAID', 'SUCCESS'])) {
            return $this->activateSubscription($order, $data);
        }

        if (in_array($linkStatus, ['EXPIRED', 'CANCELLED', 'FAILED', 'USER_DROPPED'])) {
            $order->update(['status' => $linkStatus]);
            return $this->success([
                'status' => $linkStatus,
                'message' => 'Payment ' . strtolower(str_replace('_', ' ', $linkStatus)),
            ]);
        }

        // Optional deeper check: Payment links may create order entries before link_status flips.
        $orders = $cashfree->getLinkOrders($order->link_id);
        $ordersData = $orders['data'] ?? [];
        if (is_array($ordersData)) {
            foreach ($ordersData as $cfOrder) {
                $cfOrderId = $cfOrder['order_id'] ?? $cfOrder['cf_order_id'] ?? null;
                if (!$cfOrderId) continue;
                $payments = $cashfree->getOrderPayments($cfOrderId);
                foreach (($payments['data'] ?? []) as $payment) {
                    $paymentStatus = strtoupper((string) ($payment['payment_status'] ?? ''));
                    if (in_array($paymentStatus, ['SUCCESS', 'PAID'])) {
                        $order->update(['cf_order_id' => $cfOrderId]);
                        return $this->activateSubscription($order, $data);
                    }
                }
            }
        }

        $order->update(['status' => in_array($linkStatus, ['ACTIVE', 'CREATED']) ? $linkStatus : 'ACTIVE']);

        return $this->success([
            'status' => $order->status,
            'message' => 'Payment pending',
            'link_status' => $linkStatus,
        ]);
    }

    private function verifyInstamojoOrder(SubscriptionOrder $order): JsonResponse
    {
        $instamojo = new InstamojoService(PaymentGatewayManager::find('instamojo'));
        if (!$instamojo->isConfigured()) {
            return $this->error('Instamojo credentials are not configured.', 503);
        }

        $requestId = $order->gateway_order_id ?: $order->link_id;
        if (!$requestId) {
            return $this->error('Instamojo payment request id missing.', 400);
        }

        $res = $instamojo->getPaymentRequest($requestId);
        $paymentRequest = $res['data']['payment_request'] ?? [];
        $paymentId = $instamojo->extractPaymentId($paymentRequest);

        $order->update([
            'gateway_status' => strtoupper($paymentRequest['status'] ?? 'ACTIVE'),
            'gateway_payment_id' => $paymentId ?: $order->gateway_payment_id,
        ]);

        if ($instamojo->isPaid($paymentRequest)) {
            return $this->activateSubscription($order, ['payment_id' => $paymentId]);
        }

        if ($instamojo->isFailed($paymentRequest)) {
            $order->update(['status' => 'FAILED']);
            return $this->success([
                'status' => 'FAILED',
                'message' => 'Payment failed',
                'link_status' => $order->gateway_status,
            ]);
        }

        return $this->success([
            'status' => $order->status ?: 'CREATED',
            'message' => 'Payment pending',
            'link_status' => $order->gateway_status ?: 'ACTIVE',
        ]);
    }

    private function verifyPhonePeOrder(SubscriptionOrder $order): JsonResponse
    {
        $phonepe = new PhonePeService(PaymentGatewayManager::find('phonepe'));
        if (!$phonepe->isConfigured()) {
            return $this->error('PhonePe credentials are not configured.', 503);
        }

        $transactionId = $order->gateway_order_id ?: $order->order_id;
        $res = $phonepe->status($transactionId);
        $data = $res['data'] ?? [];
        $paymentId = $data['data']['transactionId'] ?? $data['data']['providerReferenceId'] ?? null;

        $order->update([
            'gateway_status' => strtoupper($data['code'] ?? ($data['data']['state'] ?? 'ACTIVE')),
            'gateway_payment_id' => $paymentId ?: $order->gateway_payment_id,
        ]);

        if ($phonepe->isSuccessStatus($data)) {
            return $this->activateSubscription($order, ['payment_id' => $paymentId]);
        }

        if ($phonepe->isFailedStatus($data)) {
            $order->update(['status' => 'FAILED']);
            return $this->success([
                'status' => 'FAILED',
                'message' => 'Payment failed',
                'link_status' => $order->gateway_status,
            ]);
        }

        return $this->success([
            'status' => $order->status ?: 'CREATED',
            'message' => 'Payment pending',
            'link_status' => $order->gateway_status ?: 'ACTIVE',
        ]);
    }

    /**
     * For a link that has passed its 24h window: ask the gateway one last time.
     * Returns the PAID response if the payment actually went through, else null.
     */
    private function lateGatewayCheck(SubscriptionOrder $order, string $gatewayKey): ?JsonResponse
    {
        try {
            $resp = match ($gatewayKey) {
                'razorpay'  => $order->link_id ? $this->verifyRazorpayOrder($order) : null,
                'instamojo' => $this->verifyInstamojoOrder($order),
                'phonepe'   => $this->verifyPhonePeOrder($order),
                'cashfree'  => $order->link_id ? $this->verifyCashfreeLate($order) : null,
                default     => null,   // payu: callback-driven, nothing to poll
            };
            if ($resp && (($resp->getData(true)['data']['status'] ?? '') === 'PAID')) {
                return $resp;
            }
        } catch (\Throwable $e) {
            Log::info('Late gateway check failed: ' . $e->getMessage());
        }
        return null;
    }

    private function verifyCashfreeLate(SubscriptionOrder $order): ?JsonResponse
    {
        $cashfree = new CashfreeService(PaymentGatewayManager::find('cashfree'));
        if (!$cashfree->isConfigured()) return null;
        $res = $cashfree->getPaymentLink($order->link_id);
        $data = $res['data'] ?? [];
        if (in_array(strtoupper((string) ($data['link_status'] ?? '')), ['PAID', 'SUCCESS'])) {
            return $this->activateSubscription($order, $data);
        }
        return null;
    }

    private function verifyPayUOrder(SubscriptionOrder $order): JsonResponse
    {
        if ($order->status === 'PAID') {
            $user = User::find($order->parent_id);
            $plan = Subscription::find($order->plan_id);
            return $this->success([
                'status' => 'PAID',
                'plan_title' => $plan?->title,
                'new_expiry' => optional($user?->subscription_expire_date)->toDateString(),
                'message' => 'Payment already confirmed',
            ]);
        }

        if (in_array($order->status, ['FAILED', 'CANCELLED', 'EXPIRED'])) {
            return $this->success([
                'status' => $order->status,
                'message' => 'Payment ' . strtolower($order->status),
            ]);
        }

        return $this->success([
            'status' => $order->status ?: 'CREATED',
            'message' => 'Payment pending. Complete PayU checkout in browser.',
            'link_status' => $order->gateway_status ?: 'CREATED',
        ]);
    }

    private function verifyRazorpayOrder(SubscriptionOrder $order): JsonResponse
    {
        $razorpay = new RazorpayService(PaymentGatewayManager::find('razorpay'));
        if (!$razorpay->isConfigured()) {
            return $this->error('Razorpay credentials are not configured.', 503);
        }

        $res = $razorpay->getPaymentLink($order->link_id);
        $data = $res['data'] ?? [];
        $status = strtolower((string) ($data['status'] ?? $order->status));

        $paymentId = null;
        if (!empty($data['payments']) && is_array($data['payments'])) {
            $firstPayment = $data['payments'][0] ?? [];
            $paymentId = $firstPayment['payment_id'] ?? $firstPayment['id'] ?? null;
        }

        $order->update([
            'gateway_status' => strtoupper($status ?: 'ACTIVE'),
            'gateway_payment_id' => $paymentId ?: $order->gateway_payment_id,
        ]);

        if ($status === 'paid') {
            return $this->activateSubscription($order, $data);
        }

        if (in_array($status, ['cancelled', 'expired'])) {
            $order->update(['status' => strtoupper($status)]);
            return $this->success([
                'status' => strtoupper($status),
                'message' => 'Payment ' . $status,
            ]);
        }

        return $this->success([
            'status' => strtoupper($status ?: 'ACTIVE'),
            'message' => 'Payment pending',
            'link_status' => strtoupper($status ?: 'ACTIVE'),
        ]);
    }

    private function activateSubscription(SubscriptionOrder $order, array $cashfreePayload = []): JsonResponse
    {
        return DB::transaction(function () use ($order, $cashfreePayload) {
            $order = SubscriptionOrder::where('id', $order->id)->lockForUpdate()->first();
            if (!$order) return $this->error('Order not found', 404);

            $user = User::where('id', $order->parent_id)->lockForUpdate()->first();
            if (!$user) return $this->error('User not found', 400);

            $isTierOrder = !empty($order->subscription_tier_id) && !empty($order->subscription_tier_price_id);
            $tier = null;
            $tierPrice = null;
            $plan = null;
            $title = '';
            $amountExpected = 0;
            $amountExpectedDiscounted = null;
            $months = 1;

            if ($isTierOrder) {
                $tier = SubscriptionTier::find($order->subscription_tier_id);
                $tierPrice = SubscriptionTierPrice::find($order->subscription_tier_price_id);
                if (!$tier || !$tierPrice) return $this->error('Subscription tier or price not found', 400);
                $title = $tier->name;
                $amountExpected = (float) $tierPrice->price;
                $months = max(1, (int) $tierPrice->duration_months);

                // Check if this order had a trial discount
                $this->ensureTrialDiscountColumns();
                $trialOfferForValidation = $this->getTrialOffer($user);
                // Also allow discount even if trial just expired but order was created during trial
                $code = strtolower($tier->code ?? '');
                $possibleDiscounts = ['bronze' => 50, 'silver' => 100, 'gold' => 0];
                $discountFromOrder = 0;
                if (\Illuminate\Support\Facades\Schema::hasColumn('subscription_orders', 'discount_amount')) {
                    $discountFromOrder = (float) ($order->discount_amount ?? 0);
                } else {
                    // Infer from amount difference if trial was active at order creation
                    if ($trialOfferForValidation && ($trialOfferForValidation['is_active'] ?? false)) {
                        $discountFromOrder = $this->trialDiscountAmount($trialOfferForValidation, $code, $months, $amountExpected);
                    } else {
                        // Check if order amount is less than expected by 50 or 100 (trial)
                        $diff = round($amountExpected - (float)$order->amount, 2);
                        if (in_array($diff, [50, 100])) {
                            $discountFromOrder = $diff;
                        }
                    }
                }
                if ($discountFromOrder > 0) {
                    $amountExpectedDiscounted = max(1, $amountExpected - $discountFromOrder);
                }
            } else {
                $plan = Subscription::find($order->plan_id);
                if (!$plan) return $this->error('Plan not found', 400);
                $title = $plan->title;
                $amountExpected = (float) $plan->package_amount;
                $months = $this->monthsForInterval($plan->interval);
            }

            if ($order->status === 'PAID') {
                return $this->success([
                    'status' => 'PAID',
                    'plan_title' => $title,
                    'new_expiry' => optional($user->subscription_ends_at ?: $user->subscription_expire_date)->toDateString(),
                    'message' => 'Payment already processed',
                ]);
            }

            // Security: only activate if amount matches expected or discounted expected
            $orderAmt = round((float) $order->amount, 2);
            $expectedRounded = round($amountExpected, 2);
            $discountedRounded = $amountExpectedDiscounted !== null ? round($amountExpectedDiscounted, 2) : null;

            $amountValid = ($orderAmt === $expectedRounded) || ($discountedRounded !== null && $orderAmt === $discountedRounded);
            // Also allow if discount_amount column says discounted
            if (!$amountValid && $isTierOrder && $discountedRounded === null) {
                // Legacy fallback: if order has discount_amount, compute
                $possible = [50, 100];
                foreach ($possible as $pd) {
                    if (round($amountExpected - $pd, 2) === $orderAmt) {
                        $amountValid = true;
                        break;
                    }
                }
            }

            if (!$amountValid) {
                $order->update(['status' => 'FAILED']);
                return $this->error('Payment amount mismatch. Please contact support.', 400);
            }

            $today = now('Asia/Kolkata')->startOfDay();
            $nowKolkata = now('Asia/Kolkata');
            $currentExpiry = $user->subscription_ends_at
                ? \Carbon\Carbon::parse($user->subscription_ends_at)->startOfDay()
                : ($user->subscription_expire_date ? $user->subscription_expire_date->copy()->startOfDay() : null);

            // Bug fix: If membership is expiring today (06-08-2026), renewal should start next day (07-08-2026)
            // Logic: newStart = max(currentExpiry +1 day, today)
            // If active (expiry >= today): extend from expiry, start = expiry+1, expiry = expiry+months
            // If expired (expiry < today or null): start = today, expiry = today+months
            if ($currentExpiry) {
                $candidateStart = $currentExpiry->copy()->addDay();
                $newStartDate = $candidateStart->greaterThan($today) ? $candidateStart : $today;
                if ($currentExpiry->greaterThanOrEqualTo($today)) {
                    // Active / expiring today: extend from current expiry
                    $newExpiryDate = $currentExpiry->copy()->addMonthsNoOverflow($months);
                } else {
                    // Already expired: start today, expiry today+months
                    $newExpiryDate = $today->copy()->addMonthsNoOverflow($months);
                }
            } else {
                $newStartDate = $today;
                $newExpiryDate = $today->copy()->addMonthsNoOverflow($months);
            }

            $newExpiry = $newExpiryDate->toDateString();

            $userUpdate = [
                'subscription_expire_date' => $newExpiry,
            ];

            // Mark trial discount as used if this order used discount
            $wasTrialDiscountUsed = false;
            if ($isTierOrder && $amountExpectedDiscounted !== null && $orderAmt === $amountExpectedDiscounted) {
                $wasTrialDiscountUsed = true;
            } elseif ($isTierOrder && $orderAmt < $expectedRounded) {
                $wasTrialDiscountUsed = true;
            }

            if ($isTierOrder) {
                $userUpdate = array_merge($userUpdate, [
                    'subscription_tier_id' => $tier->id,
                    'subscription_price_id' => $tierPrice->id,
                    'subscription_status' => 'active',
                    'subscription_started_at' => $newStartDate->copy()->startOfDay(),
                    'subscription_ends_at' => $newExpiryDate->endOfDay(),
                ]);
                if ($wasTrialDiscountUsed) {
                    if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'trial_discount_used')) {
                        $userUpdate['trial_discount_used'] = true;
                    }
                    if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'trial_offer_ends_at')) {
                        // Optionally close trial offer
                        $userUpdate['trial_offer_ends_at'] = $nowKolkata;
                    }
                }
            } else {
                $userUpdate['subscription'] = $plan->id;
                if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'subscription_started_at')) {
                    $userUpdate['subscription_started_at'] = $newStartDate->copy()->startOfDay();
                    $userUpdate['subscription_ends_at'] = $newExpiryDate->endOfDay();
                }
            }

            $user->update($userUpdate);

            $order->update([
                'status' => 'PAID',
                'gateway_status' => 'PAID',
                'gateway_payment_id' => $cashfreePayload['payment_id']
                    ?? ($cashfreePayload['payments'][0]['payment_id'] ?? null)
                    ?? $order->gateway_payment_id,
                'cf_order_id' => $cashfreePayload['order_id'] ?? $cashfreePayload['cf_order_id'] ?? $order->cf_order_id,
                'starts_at' => $order->starts_at ?: $newStartDate->copy()->startOfDay(),
                'ends_at' => $order->ends_at ?: $newExpiryDate->endOfDay(),
            ]);

            $this->logActivity('subscription', 'activated', 'subscription_orders', $order->id, 'Activated subscription: ' . $title, null, ['new_expiry' => $newExpiry, 'tier_id' => $tier?->id, 'discount_used' => $wasTrialDiscountUsed]);

            // Refer & Earn (non-blocking):
            //  1) this buyer was referred and this is their first paid order → reward the referrer
            //  2) this buyer had banked referral days (earned while not on a paid plan) → apply now
            $referralDaysApplied = 0;
            try {
                $referralSvc = app(\App\Services\ReferralService::class);
                $referralSvc->onOrderPaid($order, $user, $tier, $months);
                $referralDaysApplied = $referralSvc->applyPendingCredit($user);
                if ($referralDaysApplied > 0) {
                    $user->refresh();
                    $latest = $user->subscription_ends_at ?: $user->subscription_expire_date;
                    if ($latest) $newExpiry = \Carbon\Carbon::parse($latest)->toDateString();
                }
            } catch (\Throwable $e) {
                \Log::warning('Referral hook failed (non-blocking): ' . $e->getMessage());
            }

            return $this->success([
                'status' => 'PAID',
                'plan_title' => $title,
                'new_expiry' => $newExpiry,
                'referral_days_applied' => $referralDaysApplied,
                'message' => 'Subscription activated successfully',
            ]);
        });
    }

    public function webhook(Request $request): JsonResponse
    {
        // Webhook is intentionally conservative: it never trusts amount/user from
        // request alone. If CASHFREE_WEBHOOK_SECRET is configured, verify the
        // Cashfree signature first, then verify payment server-to-server.
        if (!$this->verifyWebhookSignature($request)) {
            Log::warning('Cashfree subscription webhook signature failed');
            return response()->json(['status' => 'invalid signature'], 401);
        }

        $payload = $request->all();
        Log::info('Cashfree subscription webhook received', ['payload' => $payload]);

        $orderId = $payload['data']['link']['link_notes']['order_id']
            ?? $payload['data']['order']['order_id']
            ?? $payload['order_id']
            ?? null;

        $linkId = $payload['data']['link']['link_id']
            ?? $payload['link_id']
            ?? null;

        $order = null;
        if ($orderId) {
            $order = SubscriptionOrder::where('order_id', $orderId)->first();
        }
        if (!$order && $linkId) {
            $order = SubscriptionOrder::where('link_id', $linkId)->first();
        }

        if ($order && !empty($order->link_id)) {
            $cashfree = new CashfreeService(PaymentGatewayManager::find('cashfree'));
            $res = $cashfree->getPaymentLink($order->link_id);
            $status = strtoupper((string) ($res['data']['link_status'] ?? ''));
            if (in_array($status, ['PAID', 'SUCCESS'])) {
                $this->activateSubscription($order, $res['data'] ?? []);
            } elseif (in_array($status, ['EXPIRED', 'CANCELLED', 'FAILED', 'USER_DROPPED'])) {
                $order->update(['status' => $status]);
            }
        }

        return response()->json(['status' => 'ok']);
    }

    public function instamojoCallback(Request $request): JsonResponse|\Illuminate\Http\Response
    {
        $orderId = $request->get('order_id') ?: $request->input('order_id');
        $payload = $request->all();
        $paymentRequestId = $payload['payment_request_id'] ?? $payload['payment_request'] ?? null;

        $order = null;
        if ($orderId) {
            $order = SubscriptionOrder::where('order_id', $orderId)->where('gateway', 'instamojo')->first();
        }
        if (!$order && $paymentRequestId) {
            $order = SubscriptionOrder::where('link_id', $paymentRequestId)->where('gateway', 'instamojo')->first();
        }

        if (!$order) {
            return response()->view('payments.gateway-result', [
                'title' => 'Order not found',
                'message' => 'Unable to locate Instamojo subscription order.',
                'success' => false,
            ]);
        }

        $instamojo = new InstamojoService(PaymentGatewayManager::find('instamojo'));
        $webhookVerified = $instamojo->verifyWebhook($payload);

        // Always do server-to-server verification before activation.
        $result = $this->verifyInstamojoOrder($order);
        $json = $result->getData(true);
        $paid = (($json['status'] ?? null) === 'PAID') || (($json['data']['status'] ?? null) === 'PAID');

        return response()->view('payments.gateway-result', [
            'title' => $paid ? 'Payment successful' : 'Payment pending',
            'message' => $paid
                ? 'Your GymXBook subscription has been activated. Please return to the app.'
                : ($webhookVerified ? 'Payment is being verified. Return to the app and tap Check Now.' : 'Return to the app and tap Check Now to confirm payment.'),
            'success' => $paid,
        ]);
    }

    public function phonepeCallback(Request $request): JsonResponse|\Illuminate\Http\Response
    {
        $orderId = $request->get('order_id') ?: ($request->input('order_id') ?? null);
        $payload = $request->all();

        if (!$orderId && isset($payload['data']['merchantTransactionId'])) {
            $orderId = $payload['data']['merchantTransactionId'];
        }

        if (!$orderId) {
            return response()->view('payments.gateway-result', [
                'title' => 'Payment response invalid',
                'message' => 'Missing PhonePe order id.',
                'success' => false,
            ]);
        }

        $order = SubscriptionOrder::where('order_id', $orderId)->where('gateway', 'phonepe')->first();
        if (!$order) {
            return response()->view('payments.gateway-result', [
                'title' => 'Order not found',
                'message' => 'Unable to locate PhonePe subscription order.',
                'success' => false,
            ]);
        }

        $result = $this->verifyPhonePeOrder($order);
        $json = $result->getData(true);
        $paid = (($json['status'] ?? null) === 'PAID') || (($json['data']['status'] ?? null) === 'PAID');

        return response()->view('payments.gateway-result', [
            'title' => $paid ? 'Payment successful' : 'Payment pending',
            'message' => $paid ? 'Your GymXBook subscription has been activated. Please return to the app.' : 'Return to the app and tap Check Now to confirm payment.',
            'success' => $paid,
        ]);
    }

    public function payuRedirect(string $orderId)
    {
        $order = SubscriptionOrder::where('order_id', $orderId)
            ->where('gateway', 'payu')
            ->firstOrFail();

        if (!in_array($order->status, ['CREATED', 'ACTIVE'])) {
            return view('payments.gateway-result', [
                'title' => 'Payment not available',
                'message' => 'This PayU payment link is no longer active.',
                'success' => false,
            ]);
        }

        if ($order->isLinkExpired()) {
            $order->markExpired();
            return view('payments.gateway-result', [
                'title' => 'Payment expired',
                'message' => 'This PayU payment link has expired. Please create a new top-up request from the app.',
                'success' => false,
            ]);
        }

        $user = User::findOrFail($order->parent_id);
        $plan = Subscription::findOrFail($order->plan_id);
        $payu = new PayUService(PaymentGatewayManager::find('payu'));
        if (!$payu->isConfigured()) {
            return view('payments.gateway-result', [
                'title' => 'PayU not configured',
                'message' => 'Please contact support.',
                'success' => false,
            ]);
        }

        $successUrl = url('/api/v1/subscription/webhook/payu?result=success');
        $failureUrl = url('/api/v1/subscription/webhook/payu?result=failure');
        $fields = $payu->buildPaymentFields($order, $user, $plan, $successUrl, $failureUrl);

        return view('payments.payu-redirect', [
            'action' => $payu->paymentUrl(),
            'fields' => $fields,
            'order' => $order,
            'plan' => $plan,
        ]);
    }

    public function payuCallback(Request $request): JsonResponse|\Illuminate\Http\Response
    {
        $data = $request->all();
        $txnid = $data['txnid'] ?? null;
        if (!$txnid) {
            return response()->view('payments.gateway-result', [
                'title' => 'Payment response invalid',
                'message' => 'Missing transaction id from PayU.',
                'success' => false,
            ]);
        }

        $order = SubscriptionOrder::where('order_id', $txnid)->where('gateway', 'payu')->first();
        if (!$order) {
            return response()->view('payments.gateway-result', [
                'title' => 'Order not found',
                'message' => 'Unable to locate subscription order.',
                'success' => false,
            ]);
        }

        $payu = new PayUService(PaymentGatewayManager::find('payu'));
        $verified = $payu->verifyResponse($data);
        $status = strtolower((string)($data['status'] ?? 'failed'));
        $paymentId = $data['mihpayid'] ?? $data['payuMoneyId'] ?? null;

        $order->update([
            'gateway_status' => strtoupper($status),
            'gateway_payment_id' => $paymentId ?: $order->gateway_payment_id,
        ]);

        if ($verified && $status === 'success') {
            $this->activateSubscription($order, ['payment_id' => $paymentId]);
            return response()->view('payments.gateway-result', [
                'title' => 'Payment successful',
                'message' => 'Your GymXBook subscription has been activated. Please return to the app.',
                'success' => true,
            ]);
        }

        $order->update(['status' => 'FAILED']);
        return response()->view('payments.gateway-result', [
            'title' => 'Payment failed',
            'message' => $verified ? 'PayU reported payment as failed.' : 'Payment verification failed.',
            'success' => false,
        ]);
    }

    public function razorpayWebhook(Request $request): JsonResponse
    {
        $gateway = PaymentGatewayManager::find('razorpay');
        $razorpay = new RazorpayService($gateway);
        $rawBody = $request->getContent();
        $signature = $request->header('X-Razorpay-Signature');

        if (!$razorpay->verifyWebhookSignature($rawBody, $signature)) {
            Log::warning('Razorpay webhook signature failed');
            return response()->json(['status' => 'invalid signature'], 401);
        }

        $payload = $request->all();
        $paymentLink = $payload['payload']['payment_link']['entity'] ?? [];
        $payment = $payload['payload']['payment']['entity'] ?? [];
        $linkId = $paymentLink['id'] ?? null;
        $referenceId = $paymentLink['reference_id'] ?? null;

        $order = null;
        if ($referenceId) {
            $order = SubscriptionOrder::where('order_id', $referenceId)->first();
        }
        if (!$order && $linkId) {
            $order = SubscriptionOrder::where('link_id', $linkId)->first();
        }

        if ($order) {
            $order->update([
                'gateway_status' => strtoupper($paymentLink['status'] ?? ''),
                'gateway_payment_id' => $payment['id'] ?? $order->gateway_payment_id,
            ]);

            if (strtolower($paymentLink['status'] ?? '') === 'paid') {
                $this->activateSubscription($order, ['payment_id' => $payment['id'] ?? null]);
            }
        }

        return response()->json(['status' => 'ok']);
    }

    public function razorpayReturn(Request $request)
    {
        // Browser callback from Razorpay payment link. Show a clean mobile-first
        // result page instead of raw JSON, and try to verify/activate once here.
        $orderId = trim((string) ($request->get('order_id') ?: $request->get('razorpay_payment_link_reference_id') ?: ''));
        $linkId = trim((string) ($request->get('razorpay_payment_link_id') ?: ''));
        $paymentId = trim((string) ($request->get('razorpay_payment_id') ?: ''));
        $linkStatus = strtolower((string) ($request->get('razorpay_payment_link_status') ?: ''));

        $order = null;
        if ($orderId !== '') {
            $order = SubscriptionOrder::where('order_id', $orderId)->first();
        }
        if (!$order && $linkId !== '') {
            $order = SubscriptionOrder::where('link_id', $linkId)->first();
        }

        $success = false;
        $status = 'pending';
        $title = 'Payment processing';
        $message = 'We received your payment response. Please return to the GymXBook app to confirm your subscription.';
        $newExpiry = null;

        if ($order) {
            if ($paymentId !== '') {
                $order->update(['gateway_payment_id' => $paymentId]);
            }
            if ($linkStatus !== '') {
                $order->update(['gateway_status' => strtoupper($linkStatus)]);
            }

            if ($order->status !== 'PAID') {
                try {
                    $verifyResponse = $this->verifyRazorpayOrder($order);
                    $payload = $verifyResponse->getData(true);
                    $status = strtolower((string) ($payload['status'] ?? $payload['data']['status'] ?? $order->status ?? 'pending'));
                    $newExpiry = $payload['new_expiry'] ?? $payload['data']['new_expiry'] ?? null;
                } catch (\Throwable $e) {
                    Log::warning('Razorpay return verification warning', ['order_id' => $order->order_id, 'error' => $e->getMessage()]);
                    $status = strtolower((string) ($linkStatus ?: $order->status ?: 'pending'));
                }
            } else {
                $status = 'paid';
                $newExpiry = optional($order->parent?->subscription_ends_at ?: $order->parent?->subscription_expire_date)->toDateString();
            }

            $order->refresh();
            if ($order->status === 'PAID' || $status === 'paid') {
                $success = true;
                $status = 'paid';
                $title = 'Payment successful';
                $message = 'Your GymXBook subscription has been activated. Tap the button below to return to the app.';
                $newExpiry = $newExpiry ?: optional($order->parent?->subscription_ends_at ?: $order->parent?->subscription_expire_date)->toDateString();
            } elseif (in_array(strtoupper($order->status), ['FAILED', 'CANCELLED', 'EXPIRED'], true)) {
                $success = false;
                $status = strtolower($order->status);
                $title = 'Payment not completed';
                $message = 'Your payment was not completed. You can return to the app and try again.';
            }
        } elseif ($linkStatus === 'paid') {
            $success = true;
            $status = 'paid';
            $title = 'Payment received';
            $message = 'Payment was received by Razorpay. Return to the GymXBook app and tap Check Now.';
        }

        $finalOrderId = $order?->order_id ?: $orderId;
        $deepLink = 'gymxbook://subscription/result?status=' . urlencode($status) . ($finalOrderId ? '&order_id=' . urlencode($finalOrderId) : '');
        $intentLink = 'intent://subscription/result?status=' . urlencode($status) . ($finalOrderId ? '&order_id=' . urlencode($finalOrderId) : '') . '#Intent;scheme=gymxbook;package=com.gymxbook.app;end';

        return response()->view('payments.gateway-result', [
            'title' => $title,
            'message' => $message,
            'success' => $success,
            'status' => $status,
            'statusText' => strtoupper($status),
            'gateway' => 'Razorpay',
            'orderId' => $finalOrderId,
            'amount' => $order?->amount,
            'newExpiry' => $newExpiry,
            'deepLink' => $deepLink,
            'intentLink' => $intentLink,
        ]);
    }

    public function cancel(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user) return $this->error('Unauthorized', 401);

        SubscriptionOrder::where('parent_id', $user->id)
            ->whereIn('status', ['CREATED', 'ACTIVE'])
            ->update(['status' => 'CANCELLED']);

        return $this->success([], 'Pending payment cancelled');
    }

    private function verifyWebhookSignature(Request $request): bool
    {
        $gateway = PaymentGatewayManager::find('cashfree');
        $credentials = $gateway ? $gateway->getCredentialsArray() : [];
        $secret = $credentials['webhook_secret'] ?? env('CASHFREE_WEBHOOK_SECRET', '');
        if (empty($secret)) {
            // Signature verification is optional for older setups, but server-to-server
            // Cashfree verification still happens before activation.
            return true;
        }

        $signature = $request->header('x-webhook-signature')
            ?: $request->header('X-Webhook-Signature')
            ?: $request->header('x-cf-signature')
            ?: $request->header('X-Cf-Signature');
        $timestamp = $request->header('x-webhook-timestamp')
            ?: $request->header('X-Webhook-Timestamp')
            ?: $request->header('x-cf-timestamp')
            ?: $request->header('X-Cf-Timestamp');

        if (!$signature || !$timestamp) return false;

        $rawBody = $request->getContent();
        $signedPayload = $timestamp . $rawBody;
        $expected = base64_encode(hash_hmac('sha256', $signedPayload, $secret, true));

        return hash_equals($expected, $signature);
    }

    private function defaultGateway(): ?PaymentGatewaySetting
    {
        PaymentGatewayManager::ensureDefaults();
        return PaymentGatewayManager::default();
    }

    private function isSubscriptionUser(User $user): bool
    {
        return in_array($user->type, ['admin', 'owner']);
    }

    private function cleanPhone(?string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone);
        if (strlen($digits) === 10) return $digits;
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) return substr($digits, 2);
        if (strlen($digits) >= 10) return substr($digits, -10);
        return '9999999999';
    }

    private function razorpayPhone(string $phone): string
    {
        $digits = $this->cleanPhone($phone);
        // Razorpay hosted checkout pre-fills contact more reliably with country code.
        return '+91' . $digits;
    }

    private function ensureTrialDiscountColumns(): void
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('users')) return;
            if (!\Illuminate\Support\Facades\Schema::hasColumn('users', 'trial_discount_used')) {
                \Illuminate\Support\Facades\Schema::table('users', function ($table) {
                    $table->boolean('trial_discount_used')->default(false)->after('subscription_status');
                });
            }
            if (!\Illuminate\Support\Facades\Schema::hasColumn('users', 'trial_offer_ends_at')) {
                \Illuminate\Support\Facades\Schema::table('users', function ($table) {
                    $table->timestamp('trial_offer_ends_at')->nullable()->after('trial_discount_used');
                });
            }
            if (!\Illuminate\Support\Facades\Schema::hasTable('subscription_orders')) return;
            if (!\Illuminate\Support\Facades\Schema::hasColumn('subscription_orders', 'discount_amount')) {
                \Illuminate\Support\Facades\Schema::table('subscription_orders', function ($table) {
                    $table->decimal('discount_amount', 10, 2)->default(0)->after('amount');
                });
            }
            if (!\Illuminate\Support\Facades\Schema::hasColumn('subscription_orders', 'original_amount')) {
                \Illuminate\Support\Facades\Schema::table('subscription_orders', function ($table) {
                    $table->decimal('original_amount', 10, 2)->nullable()->after('discount_amount');
                });
            }
        } catch (\Throwable $e) {
            Log::warning('ensureTrialDiscountColumns failed: ' . $e->getMessage());
        }
    }

    /**
     * Task 59: discount for a given tier/duration during trial.
     * 12-month prices get the percent "first-year" offer (Setting trial_offer_percent, default 30);
     * shorter durations keep the historical flat ₹ discount. Gold excluded. 0 when no offer is active.
     */
    private function trialDiscountAmount(?array $trialOffer, string $code, int $months, float $price): float
    {
        if (!$trialOffer || !($trialOffer['is_active'] ?? false)) return 0;
        $code = strtolower($code);
        if ($code === 'gold') return 0;
        if ($months >= 12) {
            $pct = (int) ($trialOffer['percent'] ?? Setting::getValue('trial_offer_percent', 1, 30));
            if ($pct > 0) return (float) round($price * $pct / 100, 0);
        }
        return (float) ($trialOffer['discounts'][$code] ?? 0);
    }

    private function isTrialStatus(User $user): bool
    {
        return strtolower((string) ($user->subscription_status ?? '')) === 'trial';
    }

    /** True count of gyms on a paid, unexpired plan — cached 10 min, never inflated. */
    private function liveGymCount(): int
    {
        try {
            return \Illuminate\Support\Facades\Cache::remember('live_gym_count', 600, function () {
                $q = User::query()->where('type', 'admin')->where('id', '!=', 1);
                if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'subscription_status')) {
                    $q->where('subscription_status', 'active');
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'subscription_expire_date')) {
                    $q->where(function ($w) {
                        $w->whereNull('subscription_expire_date')
                          ->orWhere('subscription_expire_date', '>=', now('Asia/Kolkata')->toDateString());
                    });
                }
                return (int) $q->count();
            });
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function getTrialOffer(User $user): ?array
    {
        try {
            // One-time per owner: if already used, no offer
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'trial_discount_used')) {
                if (!empty($user->trial_discount_used)) {
                    return [
                        'is_active' => false,
                        'used' => true,
                        'ends_at' => null,
                        'starts_at' => null,
                        'seconds_remaining' => 0,
                        'discounts' => ['bronze' => 50, 'silver' => 100, 'gold' => 0],
                        'reason' => 'already_used',
                    ];
                }
            }

            // Must be in trial status
            $status = strtolower((string) ($user->subscription_status ?? ''));
            if ($status !== 'trial') {
                return [
                    'is_active' => false,
                    'used' => false,
                    'ends_at' => null,
                    'starts_at' => null,
                    'seconds_remaining' => 0,
                    'discounts' => ['bronze' => 50, 'silver' => 100, 'gold' => 0],
                    'reason' => 'not_in_trial',
                ];
            }

            // Determine trial end: prefer trial_offer_ends_at, else subscription_ends_at, else subscription_expire_date
            $endsAt = null;
            if (!empty($user->trial_offer_ends_at)) {
                $endsAt = \Carbon\Carbon::parse($user->trial_offer_ends_at);
            } elseif (!empty($user->subscription_ends_at)) {
                $endsAt = \Carbon\Carbon::parse($user->subscription_ends_at);
            } elseif (!empty($user->subscription_expire_date)) {
                $endsAt = \Carbon\Carbon::parse($user->subscription_expire_date)->endOfDay();
            }

            if (!$endsAt) {
                return [
                    'is_active' => false,
                    'used' => false,
                    'ends_at' => null,
                    'starts_at' => null,
                    'seconds_remaining' => 0,
                    'discounts' => ['bronze' => 50, 'silver' => 100, 'gold' => 0],
                    'reason' => 'no_expiry',
                ];
            }

            // Determine trial start: subscription_started_at or created_at
            $trialStartedAt = null;
            if (!empty($user->subscription_started_at)) {
                $trialStartedAt = \Carbon\Carbon::parse($user->subscription_started_at);
            } elseif (!empty($user->created_at)) {
                $trialStartedAt = \Carbon\Carbon::parse($user->created_at);
            } else {
                // Fallback: assume trial started 7 days before expiry
                $trialStartedAt = $endsAt->copy()->subDays(7);
            }

            // Offer should be shown only from Day 3 to Day 7 (hide on Day 1-2)
            // Day 1 = trialStartedAt, Day 3 = trialStartedAt + 2 days
            $offerStartsAt = $trialStartedAt->copy()->addDays(2)->startOfDay();

            $now = now('Asia/Kolkata');

            // Check if offer window has started
            if ($now->lt($offerStartsAt)) {
                $secondsUntilStart = (int) $now->diffInSeconds($offerStartsAt, false);
                return [
                    'is_active' => false,
                    'used' => false,
                    'ends_at' => $endsAt->toIso8601String(),
                    'starts_at' => $offerStartsAt->toIso8601String(),
                    'ends_at_human' => $endsAt->format('d-m-Y H:i:s'),
                    'starts_at_human' => $offerStartsAt->format('d-m-Y H:i:s'),
                    'seconds_remaining' => max(0, (int) $now->diffInSeconds($endsAt, false)),
                    'seconds_until_start' => max(0, $secondsUntilStart),
                    'discounts' => ['bronze' => 50, 'silver' => 100, 'gold' => 0],
                    'reason' => 'not_started_yet',
                    'visible_from_day' => 3,
                ];
            }

            // Check if trial/offer expired
            if ($now->gte($endsAt)) {
                return [
                    'is_active' => false,
                    'used' => false,
                    'ends_at' => $endsAt->toIso8601String(),
                    'starts_at' => $offerStartsAt->toIso8601String(),
                    'ends_at_human' => $endsAt->format('d-m-Y H:i:s'),
                    'seconds_remaining' => 0,
                    'discounts' => ['bronze' => 50, 'silver' => 100, 'gold' => 0],
                    'reason' => 'expired',
                ];
            }

            $secondsRemaining = (int) $now->diffInSeconds($endsAt, false);

            return [
                'is_active' => true,
                'used' => false,
                'ends_at' => $endsAt->toIso8601String(),
                'starts_at' => $offerStartsAt->toIso8601String(),
                'ends_at_human' => $endsAt->format('d-m-Y H:i:s'),
                'starts_at_human' => $offerStartsAt->format('d-m-Y H:i:s'),
                'seconds_remaining' => max(0, $secondsRemaining),
                'discounts' => ['bronze' => 50, 'silver' => 100, 'gold' => 0],
                'reason' => 'active',
                'visible_from_day' => 3,
                'visible_until_day' => 7,
                // Task 59: first-year percent offer (applies to 12-month prices)
                'percent' => (int) Setting::getValue('trial_offer_percent', 1, 30),
            ];
        } catch (\Throwable $e) {
            Log::warning('getTrialOffer failed: ' . $e->getMessage());
            return [
                'is_active' => false,
                'used' => false,
                'ends_at' => null,
                'starts_at' => null,
                'seconds_remaining' => 0,
                'discounts' => ['bronze' => 50, 'silver' => 100, 'gold' => 0],
                'reason' => 'error',
            ];
        }
    }

    private function monthsForInterval(?string $interval): int
    {
        $value = strtolower(trim((string) $interval));
        if ($value === '') return 1;
        if (is_numeric($value)) return max(1, (int) $value);
        if (str_contains($value, 'half') || str_contains($value, '6')) return 6; // before 'year' ("half-yearly")
        if (str_contains($value, 'year') || str_contains($value, 'annual') || str_contains($value, '12')) return 12;
        if (str_contains($value, 'quarter') || str_contains($value, '3')) return 3;
        if (str_contains($value, 'week')) return 1;
        return 1;
    }
}
