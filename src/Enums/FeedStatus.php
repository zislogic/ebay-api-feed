<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Enums;

enum FeedStatus: string
{
    case Queued             = 'QUEUED';
    case TaskCreated        = 'TASK_CREATED';
    case InProcess          = 'IN_PROCESS';
    case Completed          = 'COMPLETED';
    case CompletedWithError = 'COMPLETED_WITH_ERROR';
    case Failed             = 'FAILED';

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Completed, self::CompletedWithError, self::Failed => true,
            default => false,
        };
    }

    public function isPending(): bool
    {
        return match ($this) {
            self::Queued, self::TaskCreated, self::InProcess => true,
            default => false,
        };
    }

    public static function fromEbay(string $ebayStatus): self
    {
        return match ($ebayStatus) {
            'QUEUED'               => self::Queued,
            'IN_PROCESS'           => self::InProcess,
            'COMPLETED'            => self::Completed,
            'COMPLETED_WITH_ERROR' => self::CompletedWithError,
            'FAILED'               => self::Failed,
            default                => self::Failed,
        };
    }
}
