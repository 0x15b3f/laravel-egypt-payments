<?php

namespace EgyptPayments\Events;

use EgyptPayments\Data\WebhookEvent;
class WebhookReceived
{
    public function __construct(public readonly WebhookEvent $event)
    {
    }
}
