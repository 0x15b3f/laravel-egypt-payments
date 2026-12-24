<?php

namespace EgyptPayments\Facades;

use EgyptPayments\PaymentsManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \EgyptPayments\Contracts\Gateway gateway(?string $name = null)
 * @method static \EgyptPayments\Contracts\Gateway driver(?string $name = null)
 * @method static array<int, string> available()
 *
 * @see PaymentsManager
 */
class EgyptPayments extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PaymentsManager::class;
    }
}
