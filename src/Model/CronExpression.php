<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer\Model;

final readonly class CronExpression
{
    public const int STANDARD_FIELD_COUNT = 5;
    public const string VERSION = '1.0.0';

    public function __construct(
        public string $raw,
        public CronField $minute,
        public CronField $hour,
        public CronField $dayOfMonth,
        public CronField $month,
        public CronField $dayOfWeek,
        public ?string $macro = null,
    ) {
    }

    public function normalized(): string
    {
        return implode(' ', [
            $this->minute->raw,
            $this->hour->raw,
            $this->dayOfMonth->raw,
            $this->month->raw,
            $this->dayOfWeek->raw,
        ]);
    }
}
