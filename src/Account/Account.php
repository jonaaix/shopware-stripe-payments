<?php declare(strict_types=1);

namespace Aaix\StripePayments\Account;

final readonly class Account
{
    /**
     * @param list<string> $availableMethods
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $accountRef,
        public bool $livemode,
        public string $publishableKey,
        public string $encryptedSecretKey,
        public string $secretKeyHint,
        public ?string $webhookRef,
        public ?string $encryptedWebhookSecret,
        public array $availableMethods,
        public ?\DateTimeImmutable $syncedAt,
    ) {
    }

    public function hasWebhook(): bool
    {
        return $this->webhookRef !== null && $this->encryptedWebhookSecret !== null;
    }

    public function offers(string $methodType): bool
    {
        return \in_array($methodType, $this->availableMethods, true);
    }

    public function dashboardUrl(string $path): string
    {
        return 'https://dashboard.stripe.com/' . ($this->accountRef === null ? '' : $this->accountRef . '/') . ($this->livemode ? '' : 'test/') . $path;
    }

    /**
     * @param array<string, mixed> $changes
     */
    public function with(array $changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}
