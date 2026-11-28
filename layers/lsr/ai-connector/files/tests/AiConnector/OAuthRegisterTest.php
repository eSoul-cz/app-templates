<?php

declare(strict_types=1);

namespace Tests\AiConnector;

use App\Http\Controllers\AiConnector\OAuthRegister;
use App\Services\AiConnector\ClientRegistration;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AiConnector\ConnectorFixture;
use Tests\Support\AiConnector\InMemoryRateLimiter;

#[CoversClass(OAuthRegister::class)]
#[CoversClass(ClientRegistration::class)]
final class OAuthRegisterTest extends TestCase
{
    private ConnectorFixture $fixture;
    private OAuthRegister $controller;

    protected function setUp(): void {
        $this->fixture = new ConnectorFixture();
        $this->controller = new OAuthRegister(new ClientRegistration($this->fixture->config, $this->fixture->store, $this->fixture->clock), new InMemoryRateLimiter());
    }

    private function request(string $ip): ServerRequest {
        return new ServerRequest(
            'POST',
            ConnectorFixture::BASE_URL . '/oauth/register',
            ['Content-Type' => 'application/json'],
            json_encode(['client_name' => 'Claude', 'redirect_uris' => [ConnectorFixture::REDIRECT]], JSON_THROW_ON_ERROR),
            serverParams: ['REMOTE_ADDR' => $ip],
        );
    }

    #[Test]
    public function the_eleventh_registration_in_a_minute_from_one_address_is_refused(): void {
        for ($i = 0; $i < OAuthRegister::MAX_PER_MINUTE; $i++) {
            self::assertSame(201, $this->controller->register($this->request('203.0.113.5'))->getStatusCode());
        }

        $response = $this->controller->register($this->request('203.0.113.5'));

        self::assertSame(429, $response->getStatusCode());
        self::assertSame('42', $response->getHeaderLine('Retry-After'));
        self::assertSame('rate_limited', ConnectorFixture::decode($response)['error']);
        self::assertCount(OAuthRegister::MAX_PER_MINUTE, $this->fixture->store->clients);
        self::assertSame(201, $this->controller->register($this->request('198.51.100.7'))->getStatusCode(), 'another address has its own allowance');
    }

    #[Test]
    public function clients_without_a_token_older_than_a_day_are_swept_on_the_next_registration(): void {
        $abandoned = $this->fixture->registerClient();
        $connected = $this->fixture->connect();
        $this->fixture->clock->advance('+2 days');

        $this->controller->register($this->request('203.0.113.5'));

        self::assertArrayNotHasKey($abandoned['client_id'], $this->fixture->store->clients);
        self::assertArrayHasKey($connected['client_id'], $this->fixture->store->clients);
        self::assertCount(2, $this->fixture->store->clients);
    }

    #[Test]
    public function a_fresh_client_without_a_token_is_kept(): void {
        $fresh = $this->fixture->registerClient();
        $this->fixture->clock->advance('+2 hours');

        $this->controller->register($this->request('203.0.113.5'));

        self::assertArrayHasKey($fresh['client_id'], $this->fixture->store->clients);
    }
}
