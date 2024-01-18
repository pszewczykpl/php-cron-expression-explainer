<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer\Model;

use DateTimeZone;
use InvalidArgumentException;

final readonly class JobSchedule
{
    public const int MIN_DURATION_SECONDS = 1;

    public function __construct(
        public string $name,
        public CronExpression $expression,
        public int $durationSeconds,
        public DateTimeZone $timezone = new DateTimeZone('UTC'),
    ) {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Job name must not be empty.');
        }
        if ($durationSeconds < self::MIN_DURATION_SECONDS) {
            throw new InvalidArgumentException('Job duration must be at least 1 second.');
        }
    }
}
