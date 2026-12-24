<?php

namespace EgyptPayments\Events;

use EgyptPayments\Data\WebhookEvent;
class PaymentPending
{
    public function __construct(public readonly WebhookEvent $event)
    {
    }
}
