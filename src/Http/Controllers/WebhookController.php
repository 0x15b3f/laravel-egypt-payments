<?php

namespace EgyptPayments\Http\Controllers;

use EgyptPayments\Data\WebhookEvent;
use EgyptPayments\Enums\PaymentStatus;
use EgyptPayments\Events\PaymentFailed;
use EgyptPayments\Events\PaymentPending;
use EgyptPayments\Events\PaymentSucceeded;
use EgyptPayments\Events\WebhookReceived;
use EgyptPayments\Exceptions\InvalidSignatureException;
use EgyptPayments\Exceptions\UnsupportedOperationException;
use EgyptPayments\PaymentsManager;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController
{
    public function __invoke(Request $request, PaymentsManager $payments, Dispatcher $events, string $gateway): JsonResponse
    {
        try {
            $event = $payments->gateway($gateway)->parseWebhook(
                $request->all(),
                $this->headers($request),
                $request->query(),
                $request->getContent(),
            );
        } catch (InvalidSignatureException $e) {
            return new JsonResponse(['status' => 'invalid_signature', 'message' => $e->getMessage()], 401);
        } catch (UnsupportedOperationException $e) {
            return new JsonResponse(['status' => 'unsupported', 'message' => $e->getMessage()], 422);
        }

        $events->dispatch(new WebhookReceived($event));

        $events->dispatch(match (true) {
            $event->isSuccessful() => new PaymentSucceeded($event),
            $event->status === PaymentStatus::Pending => new PaymentPending($event),
            default => new PaymentFailed($event),
        });

        return new JsonResponse(['status' => 'ok']);
    }

    /** @return array<string, string> */
    private function headers(Request $request): array
    {
        $headers = [];

        foreach ($request->headers->all() as $key => $values) {
            $headers[strtolower($key)] = is_array($values) ? (string) ($values[0] ?? '') : (string) $values;
        }

        return $headers;
    }
}
