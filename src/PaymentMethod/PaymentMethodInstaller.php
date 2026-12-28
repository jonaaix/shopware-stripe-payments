<?php declare(strict_types=1);

namespace Aaix\StripePayments\PaymentMethod;

use Aaix\StripePayments\AaixStripePayments;
use Aaix\StripePayments\Account\AccountRepository;
use Aaix\StripePayments\Checkout\StripePaymentHandler;
use Doctrine\DBAL\Connection;
use Shopware\Core\Checkout\Payment\PaymentMethodCollection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Plugin\Util\PluginIdProvider;

final readonly class PaymentMethodInstaller
{
    /**
     * @param EntityRepository<PaymentMethodCollection> $paymentMethodRepository
     */
    public function __construct(
        private EntityRepository $paymentMethodRepository,
        private PluginIdProvider $pluginIdProvider,
        private AccountRepository $accounts,
        private StripeMethodCatalog $catalog,
        private Connection $connection,
    ) {
    }

    public function enable(StripeMethod $method, Context $context): void
    {
        $id = $method->paymentMethodId();
        $exists = $this->paymentMethodRepository->searchIds(new Criteria([$id]), $context)->firstId() !== null;
        $payload = [
            'id' => $id,
            'active' => true,
            'salesChannels' => array_map(static fn (string $salesChannelId) => ['id' => $salesChannelId], array_keys($this->accounts->assignments())),
        ];

        $this->paymentMethodRepository->upsert([$exists ? $payload : [...$payload, ...$this->definition($method, $context)]], $context);
    }

    public function disable(StripeMethod $method, Context $context): void
    {
        $this->paymentMethodRepository->update([['id' => $method->paymentMethodId(), 'active' => false]], $context);
    }

    /**
     * @return list<string> Stripe types that are switched on
     */
    public function enabledTypes(Context $context): array
    {
        return array_values(array_map(
            static fn ($paymentMethod) => substr($paymentMethod->getTechnicalName(), \strlen(StripeMethod::TECHNICAL_NAME_PREFIX)),
            $this->active($context)->getElements(),
        ));
    }

    public function offerIn(string $salesChannelId, Context $context): void
    {
        $payload = array_values(array_map(
            static fn ($paymentMethod) => ['id' => $paymentMethod->getId(), 'salesChannels' => [['id' => $salesChannelId]]],
            $this->active($context)->getElements(),
        ));
        if ($payload !== []) {
            $this->paymentMethodRepository->update($payload, $context);
        }
    }

    public function addMissingNames(Context $context): void
    {
        $named = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT payment_method.technical_name AS technicalName, LOWER(HEX(translation.language_id)) AS languageId
             FROM payment_method
             INNER JOIN payment_method_translation translation ON translation.payment_method_id = payment_method.id AND translation.name IS NOT NULL
             WHERE payment_method.handler_identifier = ?',
            [StripePaymentHandler::class],
        );
        foreach ($rows as $row) {
            $named[$row['technicalName']][$row['languageId']] = true;
        }

        $payload = [];
        foreach ($named as $technicalName => $languages) {
            $method = $this->catalog->findByTechnicalName($technicalName);
            $missing = $method === null ? [] : array_diff_key($this->translations($method), $languages);
            if ($method !== null && $missing !== []) {
                $payload[] = ['id' => $method->paymentMethodId(), 'translations' => $missing];
            }
        }
        if ($payload !== []) {
            $this->paymentMethodRepository->update($payload, $context);
        }
    }

    private function active(Context $context): PaymentMethodCollection
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('handlerIdentifier', StripePaymentHandler::class))
            ->addFilter(new EqualsFilter('active', true));

        return $this->paymentMethodRepository->search($criteria, $context)->getEntities();
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(StripeMethod $method, Context $context): array
    {
        return [
            'technicalName' => $method->technicalName(),
            'handlerIdentifier' => StripePaymentHandler::class,
            'pluginId' => $this->pluginIdProvider->getPluginIdByBaseClass(AaixStripePayments::class, $context),
            'afterOrderEnabled' => true,
            'position' => (int) array_search($method->type, array_keys($this->catalog->all()), true) + 1,
            'translations' => $this->translations($method),
        ];
    }

    /**
     * @return array<string, array{name: string}> by language id
     */
    private function translations(StripeMethod $method): array
    {
        $locales = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(language.id)), locale.code FROM language INNER JOIN locale ON locale.id = language.locale_id',
        );
        $translations = [];
        foreach ($locales as $languageId => $localeCode) {
            $hasOwnName = isset($method->names[strtolower(substr($localeCode, 0, 2))]);
            if ($hasOwnName || $languageId === Defaults::LANGUAGE_SYSTEM) {
                $translations[$languageId] = ['name' => $method->nameFor($localeCode)];
            }
        }

        return $translations;
    }
}
