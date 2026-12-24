<?php

namespace EgyptPayments\Events;

use EgyptPayments\Data\WebhookEvent;
class PaymentFailed
{
    public function __construct(public readonly WebhookEvent $event)
    {
    }
}
