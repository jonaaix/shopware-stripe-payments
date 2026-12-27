<?php declare(strict_types=1);

namespace Aaix\StripePayments\Api;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Pool;
use Psr\Http\Message\ResponseInterface;

final readonly class StripeClient
{
    public const API_VERSION = '2026-09-30.endive';

    private const BASE_URL = 'https://api.stripe.com/v1/';
    private const MAX_ATTEMPTS = 3;
    private const CONNECT_TIMEOUT_SECONDS = 5;
    private const TIMEOUT_SECONDS = 40;
    private const PARALLEL_REQUESTS = 6;
    private const NOT_SENT = [\CURLE_COULDNT_RESOLVE_HOST, \CURLE_COULDNT_CONNECT];

    public function __construct(
        private ClientInterface $http,
        #[\SensitiveParameter]
        private string $secretKey,
    ) {
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        return $this->send('GET', $path, ['query' => self::encode($query)]);
    }

    /**
     * @template TKey of array-key
     *
     * @param array<TKey, array<string, mixed>> $queries
     *
     * @return array<TKey, array<string, mixed>>
     */
    public function getMany(string $path, array $queries): array
    {
        $requests = array_map(
            fn (array $query) => fn () => $this->http->requestAsync('GET', self::BASE_URL . $path, $this->options(['query' => self::encode($query)])),
            $queries,
        );
        $responses = Pool::batch($this->http, $requests, ['concurrency' => self::PARALLEL_REQUESTS]);

        $answers = [];
        foreach ($queries as $key => $query) {
            $response = $responses[$key];
            $answers[$key] = $response instanceof ResponseInterface && $response->getStatusCode() === 200
                ? $this->decode($response, false)
                : $this->get($path, $query);
        }

        return $answers;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function post(string $path, array $params = [], ?string $idempotencyKey = null): array
    {
        return $this->send('POST', $path, [
            'body' => self::encode($params),
            'headers' => [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Idempotency-Key' => $idempotencyKey ?? bin2hex(random_bytes(16)),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function delete(string $path): array
    {
        return $this->send('DELETE', $path);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $options = []): array
    {
        $options = $this->options($options);

        $isOutcomeUnknown = false;
        for ($attempt = 1; ; ++$attempt) {
            $isLastAttempt = $attempt === self::MAX_ATTEMPTS;

            try {
                $response = $this->http->request($method, self::BASE_URL . ltrim($path, '/'), $options);
            } catch (ConnectException $e) {
                $isOutcomeUnknown = $isOutcomeUnknown || !\in_array($e->getHandlerContext()['errno'] ?? null, self::NOT_SENT, true);
                if ($isLastAttempt) {
                    throw new StripeException('Stripe could not be reached.', isOutcomeUnknown: $isOutcomeUnknown, previous: $e);
                }
                $this->pause($attempt);

                continue;
            } catch (GuzzleException $e) {
                throw new StripeException('The request to Stripe failed.', isOutcomeUnknown: true, previous: $e);
            }

            $isOutcomeUnknown = $isOutcomeUnknown || $response->getStatusCode() === 409 || $response->getStatusCode() >= 500;
            if (!$isLastAttempt && $this->shouldRetry($response)) {
                $this->pause($attempt);

                continue;
            }

            return $this->decode($response, $isOutcomeUnknown);
        }
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function options(array $options): array
    {
        return [
            ...$options,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->secretKey,
                'Stripe-Version' => self::API_VERSION,
                'Accept' => 'application/json',
                ...($options['headers'] ?? []),
            ],
            'http_errors' => false,
            'allow_redirects' => false,
            'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS,
            'timeout' => self::TIMEOUT_SECONDS,
        ];
    }

    private function shouldRetry(ResponseInterface $response): bool
    {
        return match ($response->getHeaderLine('Stripe-Should-Retry')) {
            'true' => true,
            'false' => false,
            default => \in_array($response->getStatusCode(), [409, 429], true) || $response->getStatusCode() >= 500,
        };
    }

    private function pause(int $attempt): void
    {
        usleep(250_000 * 2 ** ($attempt - 1));
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response, bool $isOutcomeUnknown): array
    {
        $status = $response->getStatusCode();
        $data = json_decode((string) $response->getBody(), true);

        if ($status >= 200 && $status < 300 && \is_array($data)) {
            return $data;
        }

        $error = \is_array($data) && \is_array($data['error'] ?? null) ? $data['error'] : [];

        throw new StripeException(
            (string) ($error['message'] ?? 'Stripe answered with an unexpected response.'),
            $status,
            $error['code'] ?? null,
            $error['decline_code'] ?? null,
            \is_array($error['payment_intent'] ?? null) ? $error['payment_intent'] : null,
            $response->getHeaderLine('Request-Id') ?: null,
            $isOutcomeUnknown,
        );
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function encode(array $params): string
    {
        array_walk_recursive($params, static function (mixed &$value): void {
            if (\is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
        });

        return http_build_query($params);
    }
}
