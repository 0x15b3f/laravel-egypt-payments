<?php

namespace EgyptPayments\Tests;

use EgyptPayments\PaymentsManager;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Http\Client\Factory;
use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected Container $container;

    protected Repository $config;

    protected function setUp(): void
    {
        parent::setUp();

        $this->container = new Container();
        // Built inline instead of loading config/egypt-payments.php so the tests do
        // not depend on Laravel's env() helper (the package config uses env()).
        $this->config = new Repository([
            'egypt-payments' => [
                'default' => 'paymob',
                'currency' => 'EGP',
                'http' => ['timeout' => 30, 'connect_timeout' => 10],
                'webhooks' => ['enabled' => true, 'route' => 'egypt-payments/webhook', 'middleware' => []],
                'gateways' => [],
            ],
        ]);

        $this->config->set('egypt-payments.gateways.paymob', [
            'secret_key' => 'sk_test_paymob',
            'public_key' => 'pk_test_paymob',
            'api_key' => 'api_key_paymob',
            'hmac_secret' => 'hmac_secret_paymob',
            'integration_ids' => ['card' => 123456, 'wallet' => 654321],
        ]);

        $this->config->set('egypt-payments.gateways.fawry', [
            'merchant_code' => 'merchant_code_fawry',
            'secure_key' => 'secure_key_fawry',
            'sandbox' => true,
        ]);

        $this->config->set('egypt-payments.gateways.kashier', [
            'merchant_id' => 'MID-123-123',
            'api_key' => 'kashier_api_key',
            'secret_key' => 'kashier_secret_key',
            'sandbox' => true,
        ]);

        $this->config->set('egypt-payments.gateways.geidea', [
            'public_key' => 'geidea_public_key',
            'api_password' => 'geidea_api_password',
            'region' => 'egypt',
        ]);

        $this->config->set('egypt-payments.gateways.stripe', [
            'secret' => 'sk_test_stripe',
            'webhook_secret' => 'whsec_test',
        ]);

        $this->config->set('egypt-payments.gateways.fake', ['secret' => 'fake-secret']);

        $this->container->instance('config', $this->config);
    }

    protected function manager(?Factory $http = null): PaymentsManager
    {
        return new PaymentsManager($this->container, $this->config, $http ?? new Factory());
    }

    protected function response(mixed $body = [], int $status = 200): \GuzzleHttp\Promise\PromiseInterface|\Illuminate\Http\Client\Response
    {
        return (new Factory())->response($body, $status);
    }

    /** @param  array<string, mixed>|callable  $stubs */
    protected function fakeHttp(array|callable $stubs): Factory
    {
        $factory = new Factory();
        $factory->fake($stubs);

        return $factory;
    }
}
