<?php
declare(strict_types=1);

namespace App\Modules\Billing\Infrastructure;


use App\Modules\Billing\Domain\PaymentGateway;
use App\Shared\Exceptions\AppException;
use Illuminate\Http\Client\{ConnectionException, PendingRequest};
use Illuminate\Support\Facades\{Http, Log};

/**
 * Safepay (Pakistan): cards, bank accounts and wallets on Safepay's own page.
 *
 *  1. POST /order/payments/v3/        -> a "tracker" (the payment session) for the amount
 *  2. POST /client/passport/v1/token  -> a short-lived token (tbt) for the checkout page
 *  3. the shop owner is sent to {checkout}/embedded/?tracker=..&tbt=.. and pays there
 *  4. Safepay calls our webhook (X-SFPY-SIGNATURE, HMAC-SHA512), and we can also ask
 *     GET /reporter/api/v1/payments/{tracker}: state TRACKER_ENDED = paid.
 * Server calls carry the secret key in X-SFPY-MERCHANT-SECRET.
 */
final class SafepayGateway implements PaymentGateway
{
    private const HOSTS = [
        'production' => ['api' => 'https://api.getsafepay.com', 'checkout' => 'https://getsafepay.com'],
        'sandbox' => ['api' => 'https://sandbox.api.getsafepay.com', 'checkout' => 'https://sandbox.api.getsafepay.com'],
    ];

    /** Tracker states that mean the money will not come. */
    private const DEAD = ['TRACKER_CANCELLED', 'TRACKER_FAILED', 'TRACKER_EXPIRED'];

    public function __construct(
        private readonly string $environment,
        private readonly string $publicKey,
        private readonly string $secretKey,
        private readonly string $webhookSecret,
    ) {}

    public function name(): string
    {
        return 'safepay';
    }

    private function host(string $which): string
    {
        return self::HOSTS[$this->environment === 'production' ? 'production' : 'sandbox'][$which];
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->host('api'))->acceptJson()->asJson()->timeout(20)
            ->withHeaders(['X-SFPY-MERCHANT-SECRET' => $this->secretKey]);
    }

    public function createCheckout(array $invoice, string $successUrl, string $cancelUrl): array
    {
        try {
            return $this->checkout($invoice, $successUrl, $cancelUrl);
        } catch (ConnectionException $e) {
            Log::warning('Safepay unreachable', ['error' => $e->getMessage()]);
            throw new AppException(502, 'GATEWAY_UNREACHABLE', 'Could not reach Safepay. Please check your internet connection and try again.');
        }
    }

    private function checkout(array $invoice, string $successUrl, string $cancelUrl): array
    {
        $order = $this->http()->post('/order/payments/v3/', [
            'merchant_api_key' => $this->publicKey,
            'intent' => 'CYBERSOURCE',
            'mode' => 'payment',
            'currency' => $invoice['currency'],
            'amount' => $invoice['amount_minor'],          // paisa: Rs 6,000 = 600000
            'metadata' => ['order_id' => (string) $invoice['id']], // Safepay accepts only known keys here (no "description")
            'include_fees' => false,
        ]);
        $tracker = (string) $order->json('data.tracker.token');
        if (! $order->successful() || $tracker === '') {
            Log::warning('Safepay order failed', ['status' => $order->status(), 'body' => mb_substr($order->body(), 0, 500)]);
            throw new AppException(502, 'GATEWAY_ERROR', 'Online payment is unavailable right now. Please try again in a few minutes.');
        }

        $passport = $this->http()->post('/client/passport/v1/token');
        $tbt = $passport->json('data');
        if (! $passport->successful() || ! is_string($tbt) || $tbt === '') {
            Log::warning('Safepay passport failed', ['status' => $passport->status()]);
            throw new AppException(502, 'GATEWAY_ERROR', 'Online payment is unavailable right now. Please try again in a few minutes.');
        }

        $url = $this->host('checkout') . '/embedded/?' . http_build_query([
            'tbt' => $tbt,
            'tracker' => $tracker,
            'environment' => $this->environment === 'production' ? 'production' : 'sandbox',
            'source' => 'hosted',
            'order_id' => (string) $invoice['id'],
            'redirect_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ]);

        return ['id' => $tracker, 'url' => $url];
    }

    /**
     * Safepay signs with HMAC-SHA512 (hex) using the endpoint's shared secret. Its own
     * libraries sign either the raw body or its compact JSON (older ones: the "data"
     * object), so each of those is accepted.
     */
    public function parseWebhook(string $payload, ?string $signature): array
    {
        $signature = strtolower(trim((string) $signature));
        $e = json_decode($payload, true);
        $valid = false;

        if ($this->webhookSecret !== '' && $signature !== '' && is_array($e)) {
            $candidates = [$payload, json_encode($e, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
            isset($e['data']) && $candidates[] = json_encode($e['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            foreach ($candidates as $c) {
                if (is_string($c) && hash_equals(hash_hmac('sha512', $c, $this->webhookSecret), $signature)) {
                    $valid = true;
                    break;
                }
            }
        }
        $valid || throw new AppException(400, 'INVALID_SIGNATURE', 'Webhook signature check failed.');

        $data = (array) ($e['data'] ?? []);
        $tracker = $data['tracker'] ?? null;
        $tracker = is_array($tracker) ? ($tracker['token'] ?? null) : $tracker;
        $tracker ??= $data['token'] ?? null;
        $type = (string) ($e['type'] ?? '');

        return [
            'event_id' => (string) ($e['token'] ?? $e['id'] ?? hash('sha256', $payload)),
            'paid' => $type === 'payment.succeeded' || ($data['state'] ?? null) === 'TRACKER_ENDED',
            'session_id' => is_string($tracker) && $tracker !== '' ? $tracker : null,
        ];
    }

    public function confirm(string $reference): ?bool
    {
        try {
            $res = $this->http()->get('/reporter/api/v1/payments/' . rawurlencode($reference));
        } catch (ConnectionException) {
            return null; // ask again later
        }
        if (! $res->successful()) {
            return null;
        }
        $state = (string) ($res->json('data.tracker.state') ?? $res->json('data.state') ?? '');

        return $state === 'TRACKER_ENDED' ? true : (in_array($state, self::DEAD, true) ? false : null);
    }

    /** Checks the keys by asking Safepay for a checkout token. */
    public function test(): bool
    {
        try {
            $res = $this->http()->post('/client/passport/v1/token');
        } catch (ConnectionException) {
            return false;
        }

        return $res->successful() && is_string($res->json('data')) && $res->json('data') !== '';
    }
}
