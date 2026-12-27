<?php declare(strict_types=1);

namespace Aaix\StripePayments\Account;

use Aaix\StripePayments\Api\StripeClient;
use Aaix\StripePayments\Api\StripeClientFactory;
use Aaix\StripePayments\Api\StripeException;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Uuid\Uuid;

final readonly class PaymentDomainRegistrar
{
    public function __construct(
        private Connection $connection,
        private StripeClientFactory $clients,
        private LoggerInterface $logger,
    ) {
    }

    public function register(Account $account): void
    {
        $domains = $this->domainsOf($account);
        if ($domains === []) {
            return;
        }

        $client = $this->clients->forAccount($account);
        foreach ($domains as $domain) {
            try {
                $this->registerDomain($domain, $client);
            } catch (StripeException $e) {
                $this->logger->warning('A shop domain could not be registered with Stripe.', ['accountId' => $account->id, 'domain' => $domain, 'reason' => $e->getMessage()]);
            }
        }
    }

    private function registerDomain(string $domain, StripeClient $client): void
    {
        $isKnown = ($client->get('payment_method_domains', ['domain_name' => $domain, 'limit' => 1])['data'] ?? []) !== [];
        if (!$isKnown) {
            $client->post('payment_method_domains', ['domain_name' => $domain]);
        }
    }

    /**
     * @return list<string>
     */
    private function domainsOf(Account $account): array
    {
        $urls = $this->connection->fetchFirstColumn(
            'SELECT domain.url FROM sales_channel_domain domain
             INNER JOIN aaix_stripe_sales_channel assignment ON assignment.sales_channel_id = domain.sales_channel_id
             WHERE assignment.account_id = ? AND domain.url LIKE \'https://%\'',
            [Uuid::fromHexToBytes($account->id)],
        );

        return array_values(array_unique(array_filter(array_map(static fn (string $url) => (string) parse_url($url, \PHP_URL_HOST), $urls))));
    }
}
