<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer\Model;

use Pszewczyk\CronExplainer\Enum\FieldType;

final readonly class CronField
{
    public const string WILDCARD = '*';

    /**
     * @param list<int> $values
     */
    public function __construct(
        public FieldType $type,
        public string $raw,
        public array $values,
        public bool $isWildcard = false,
        public ?int $step = null,
        public bool $isLastDayOfMonth = false,
        public ?int $lastDayOffset = null,
        public ?int $nearestWeekday = null,
        public ?int $lastWeekday = null,
        public ?int $nthWeekday = null,
        public ?int $nthOccurrence = null,
    ) {
    }

    public function hasExtendedModifier(): bool
    {
        return $this->isLastDayOfMonth
            || $this->nearestWeekday !== null
            || $this->lastWeekday !== null
            || ($this->nthWeekday !== null && $this->nthOccurrence !== null);
    }
}
