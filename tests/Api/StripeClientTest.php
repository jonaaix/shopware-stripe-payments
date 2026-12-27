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
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @param list<Response|ConnectException> $answers
     */
    #[DataProvider('failures')]
    public function testKnowsWhetherTheRequestMayHaveSucceeded(bool $expected, array $answers): void
    {
        try {
            $this->client(...$answers)->post('payment_intents');
            self::fail('The failure was not reported.');
        } catch (StripeException $e) {
            self::assertSame($expected, $e->isOutcomeUnknown);
        }
    }

    /**
     * @return iterable<string, array{bool, list<Response|ConnectException>}>
     */
    public static function failures(): iterable
    {
        $timeout = new ConnectException('timeout', new Request('POST', 'payment_intents'), null, ['errno' => \CURLE_OPERATION_TIMEDOUT]);
        $unreachable = new ConnectException('refused', new Request('POST', 'payment_intents'), null, ['errno' => \CURLE_COULDNT_CONNECT]);

        yield 'rejected' => [false, [new Response(400)]];
        yield 'too many requests' => [false, [new Response(429), new Response(429), new Response(429)]];
        yield 'never sent' => [false, [$unreachable, $unreachable, $unreachable]];
        yield 'no answer' => [true, [$timeout, $timeout, $timeout]];
        yield 'no answer, then still in progress' => [true, [$timeout, new Response(409), new Response(409)]];
        yield 'no answer, then rejected' => [true, [$timeout, new Response(429), new Response(400)]];
        yield 'server error' => [true, [new Response(500), new Response(500), new Response(500)]];
    }

    private function client(Response|ConnectException ...$answers): StripeClient
    {
        $stack = HandlerStack::create(new MockHandler(array_values($answers)));
        $stack->push(Middleware::history($this->history));

        return new StripeClient(new Client(['handler' => $stack]), 'sk_test_1');
    }
}
