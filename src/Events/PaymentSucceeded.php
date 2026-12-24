<?php

namespace EgyptPayments\Events;

use EgyptPayments\Data\WebhookEvent;
class PaymentSucceeded
{
    public function __construct(public readonly WebhookEvent $event)
    {
    }
}
