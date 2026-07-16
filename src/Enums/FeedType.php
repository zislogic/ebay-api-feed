<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Enums;

enum FeedType: string
{
    case LmsReviseFixedPriceItem  = 'LMS_REVISE_FIXED_PRICE_ITEM';
    case LmsActiveInventoryReport = 'LMS_ACTIVE_INVENTORY_REPORT';

    public function isUploadType(): bool
    {
        return match ($this) {
            self::LmsReviseFixedPriceItem => true,
            default                       => false,
        };
    }

    /** @return list<self> */
    public static function uploadTypes(): array
    {
        return array_values(array_filter(self::cases(), fn (self $t): bool => $t->isUploadType()));
    }
}
