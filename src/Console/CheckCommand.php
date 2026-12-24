<?php

namespace EgyptPayments\Console;

use EgyptPayments\PaymentsManager;
use EgyptPayments\Exceptions\PaymentException;
use Illuminate\Console\Command;

class CheckCommand extends Command
{
    protected $signature = 'egypt-payments:check';

    protected $description = 'Show every gateway, its configured credentials and what it supports';

    public function handle(PaymentsManager $payments): int
    {
        $rows = [];

        foreach ($payments->available() as $name) {
            try {
                $gateway = $payments->gateway($name);
                $caps = $gateway->capabilities();

                $rows[] = [
                    $name,
                    $caps->hostedCheckout ? 'yes' : 'no',
                    $caps->paymentRequest ? 'yes' : 'no',
                    $caps->refund ? ($caps->partialRefund ? 'full+partial' : 'full') : 'no',
                    implode(', ', $caps->toArray()['methods']),
                ];
            } catch (PaymentException $e) {
                $rows[] = [$name, 'missing config', '', '', $e->getMessage()];
            }
        }

        $this->table(['Gateway', 'Checkout', 'Payment request', 'Refund', 'Methods / issue'], $rows);

        return self::SUCCESS;
    }
}
