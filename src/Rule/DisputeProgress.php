<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule;

enum DisputeProgress: string
{
    case NeedsResponse = 'needs_response';
    case UnderReview = 'under_review';
    case Won = 'won';
    case Lost = 'lost';

    public static function of(?string $disputeStatus): ?self
    {
        return match ($disputeStatus) {
            'needs_response' => self::NeedsResponse,
            'under_review' => self::UnderReview,
            'won', 'prevented' => self::Won,
            'lost' => self::Lost,
            default => null,
        };
    }
}
