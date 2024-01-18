<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer\Model;

use DateTimeImmutable;

final readonly class ScheduleCollision
{
    public function __construct(
        public string $firstJob,
        public string $secondJob,
        public DateTimeImmutable $overlapStart,
        public DateTimeImmutable $overlapEnd,
        public int $overlapSeconds,
    ) {
    }
}
