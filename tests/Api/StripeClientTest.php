<?php declare(strict_types=1);

namespace Aaix\StripePayments\Tests\Api;

use Aaix\StripePayments\Api\StripeClient;
use Aaix\StripePayments\Api\StripeException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class StripeClientTest extends TestCase
{
    /**
     * @var array<int, array{request: Request}>
     */
    private array $history = [];

    public function testRepeatsAnUnansweredPaymentWithTheSameIdempotencyKey(): void
    {
        $client = $this->client(
            new ConnectException('timeout', new Request('POST', 'payment_intents')),
            new Response(500),
            new Response(200, [], '{"id":"pi_1"}'),
        );

        self::assertSame('pi_1', $client->post('payment_intents', ['confirm' => true, 'amount' => 100], 'payment-1')['id']);
        self::assertCount(3, $this->history);
        foreach ($this->history as ['request' => $request]) {
            self::assertSame('payment-1', $request->getHeaderLine('Idempotency-Key'));
            self::assertSame('confirm=true&amount=100', (string) $request->getBody());
        }
    }

    public function testDoesNotRepeatADecline(): void
    {
        $body = '{"error":{"message":"Declined","code":"card_declined","decline_code":"insufficient_funds","payment_intent":{"id":"pi_1"}}}';

        try {
            $this->client(new Response(402, [], $body))->post('payment_intents');
            self::fail('The decline was not reported.');
        } catch (StripeException $e) {
            self::assertSame([402, 'pi_1'], [$e->httpStatus, $e->paymentIntent['id'] ?? null]);
            self::assertCount(1, $this->history);
        }
    }

    private function client(Response|ConnectException ...$answers): StripeClient
    {
        $stack = HandlerStack::create(new MockHandler(array_values($answers)));
        $stack->push(Middleware::history($this->history));

        return new StripeClient(new Client(['handler' => $stack]), 'sk_test_1');
    }
}
