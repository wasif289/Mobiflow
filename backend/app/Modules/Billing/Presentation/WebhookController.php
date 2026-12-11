<?php
declare(strict_types=1);

namespace App\Modules\Billing\Presentation;

use App\Modules\Billing\Application\ConfirmGatewayPayment;
use App\Modules\Billing\Infrastructure\GatewayRegistry;
use App\Shared\Exceptions\AppException;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;

final class WebhookController
{
    public function stripe(Request $r, GatewayRegistry $gateways, ConfirmGatewayPayment $confirm): JsonResponse
    {
        return $this->handle('stripe', $r->header('Stripe-Signature'), $r, $gateways, $confirm);
    }

    public function safepay(Request $r, GatewayRegistry $gateways, ConfirmGatewayPayment $confirm): JsonResponse
    {
        return $this->handle('safepay', $r->header('X-SFPY-SIGNATURE'), $r, $gateways, $confirm);
    }

    private function handle(string $provider, ?string $signature, Request $r, GatewayRegistry $gateways, ConfirmGatewayPayment $confirm): JsonResponse
    {
        $gw = $gateways->named($provider) ?? throw new AppException(404, 'NOT_FOUND', 'Not found.');
        $e = $gw->parseWebhook($r->getContent(), $signature);

        // the unique key makes a retried delivery a no-op
        if ($e['paid'] && $e['session_id'] && DB::table('payment_events')->insertOrIgnore(['provider' => $provider, 'event_id' => $e['event_id']]) > 0) {
            $id = DB::table('payments')->where('provider', $provider)->where('reference', $e['session_id'])->value('id');
            $id && $confirm((int) $id, trusted: true);
        }

        return response()->json(['ok' => true]);
    }
}
