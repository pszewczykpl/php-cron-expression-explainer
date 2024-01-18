<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer\Exception;

use InvalidArgumentException;

final class InvalidCronExpressionException extends InvalidArgumentException
{
    public const string DEFAULT_PREFIX = 'Invalid cron expression';

    public static function forExpression(string $expression, string $reason): self
    {
        return new self(sprintf('%s "%s": %s', self::DEFAULT_PREFIX, $expression, $reason));
    }
}
