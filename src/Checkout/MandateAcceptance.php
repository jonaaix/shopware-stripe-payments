<?php declare(strict_types=1);

namespace Aaix\StripePayments\Checkout;

use Symfony\Component\HttpFoundation\Request;

/**
 * The customer's consent to later charges, given by placing the order.
 */
final readonly class MandateAcceptance
{
    public function __construct(private string $ipAddress, private string $userAgent)
    {
    }

    public static function by(Request $request): self
    {
        return new self((string) $request->getClientIp(), (string) $request->headers->get('User-Agent'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toStripe(): array
    {
        return ['customer_acceptance' => [
            'type' => 'online',
            'online' => ['ip_address' => $this->ipAddress, 'user_agent' => $this->userAgent],
        ]];
    }
}
