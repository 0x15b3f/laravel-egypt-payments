<?php

namespace EgyptPayments;

use EgyptPayments\Contracts\Gateway;
use EgyptPayments\Gateways\FakeGateway;
use EgyptPayments\Gateways\FawryGateway;
use EgyptPayments\Gateways\GeideaGateway;
use EgyptPayments\Gateways\KashierGateway;
use EgyptPayments\Gateways\PaymobGateway;
use EgyptPayments\Gateways\StripeGateway;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Manager;

/**
 * Resolves one gateway driver per name, using config/egypt-payments.php.
 * Add your own with PaymentsManager::extend() in a service provider.
 */
class PaymentsManager extends Manager
{
    public function __construct(
        Container $container,
        protected readonly Repository $configRepository,
        protected readonly Factory $http,
    ) {
        parent::__construct($container);
    }

    public function getDefaultDriver(): string
    {
        return (string) ($this->configRepository->get('egypt-payments.default') ?? 'paymob');
    }

    public function gateway(?string $name = null): Gateway
    {
        return $this->driver($name);
    }

    /** @return array<int, string> */
    public function available(): array
    {
        return array_keys((array) $this->configRepository->get('egypt-payments.gateways', []));
    }

    public function createPaymobDriver(): Gateway
    {
        return new PaymobGateway($this->gatewayConfig('paymob'), $this->http);
    }

    public function createFawryDriver(): Gateway
    {
        return new FawryGateway($this->gatewayConfig('fawry'), $this->http);
    }

    public function createKashierDriver(): Gateway
    {
        return new KashierGateway($this->gatewayConfig('kashier'), $this->http);
    }

    public function createGeideaDriver(): Gateway
    {
        return new GeideaGateway($this->gatewayConfig('geidea'), $this->http);
    }

    public function createStripeDriver(): Gateway
    {
        return new StripeGateway($this->gatewayConfig('stripe'), $this->http);
    }

    public function createFakeDriver(): Gateway
    {
        return new FakeGateway($this->gatewayConfig('fake'), $this->http);
    }

    /** @return array<string, mixed> */
    private function gatewayConfig(string $name): array
    {
        return (array) $this->configRepository->get('egypt-payments.gateways.'.$name, []) + [
            'http_timeout' => $this->configRepository->get('egypt-payments.http.timeout', 30),
            'http_connect_timeout' => $this->configRepository->get('egypt-payments.http.connect_timeout', 10),
        ];
    }
}
