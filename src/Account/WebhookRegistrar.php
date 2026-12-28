<?php declare(strict_types=1);

namespace Aaix\StripePayments\Account;

use Aaix\StripePayments\Api\StripeClient;
use Aaix\StripePayments\Api\StripeException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class WebhookRegistrar
{
    public const EVENTS = [
        'payment_intent.succeeded',
        'payment_intent.processing',
        'payment_intent.requires_action',
        'payment_intent.partially_funded',
        'payment_intent.amount_capturable_updated',
        'payment_intent.payment_failed',
        'payment_intent.canceled',
        'charge.updated',
        'charge.refunded',
        'refund.updated',
        'refund.failed',
        'charge.dispute.created',
        'charge.dispute.updated',
        'charge.dispute.closed',
        'customer_cash_balance_transaction.created',
    ];

    public function __construct(
        private SecretCipher $cipher,
        private LoggerInterface $logger,
        #[Autowire('%env(APP_URL)%')]
        private string $appUrl,
    ) {
    }

    public function register(Account $account, StripeClient $client): Account
    {
        if ($account->hasWebhook() || !$this->isPubliclyReachable()) {
            return $account;
        }

        try {
            $endpoint = $client->post('webhook_endpoints', [
                'url' => $this->url($account->id),
                'enabled_events' => self::EVENTS,
                'api_version' => StripeClient::API_VERSION,
                'description' => 'Shopware',
            ]);
        } catch (StripeException $e) {
            $this->logger->warning('The Stripe webhook could not be registered.', ['accountId' => $account->id, 'reason' => $e->getMessage()]);

            return $account;
        }

        return $account->with([
            'webhookRef' => (string) $endpoint['id'],
            'encryptedWebhookSecret' => $this->cipher->encrypt((string) $endpoint['secret']),
        ]);
    }

    public function remove(Account $account, StripeClient $client): void
    {
        if ($account->webhookRef === null) {
            return;
        }

        try {
            $client->delete('webhook_endpoints/' . rawurlencode($account->webhookRef));
        } catch (StripeException $e) {
            $this->logger->warning('The Stripe webhook could not be removed.', ['accountId' => $account->id, 'reason' => $e->getMessage()]);
        }
    }

    private function url(string $accountId): string
    {
        return rtrim($this->appUrl, '/') . '/api/aaix-stripe/webhook/' . $accountId;
    }

    private function isPubliclyReachable(): bool
    {
        $host = (string) parse_url($this->appUrl, \PHP_URL_HOST);

        return str_starts_with($this->appUrl, 'https://') && str_contains($host, '.') && !preg_match('/\.(localhost|local|test)$/', $host);
    }
}
