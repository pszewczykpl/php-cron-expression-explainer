<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer\Enum;

enum Month: int
{
    case January = 1;
    case February = 2;
    case March = 3;
    case April = 4;
    case May = 5;
    case June = 6;
    case July = 7;
    case August = 8;
    case September = 9;
    case October = 10;
    case November = 11;
    case December = 12;

    public function label(): string
    {
        return $this->name;
    }

    public static function fromAlias(string $alias): ?self
    {
        return match (strtoupper($alias)) {
            'JAN', 'JANUARY' => self::January,
            'FEB', 'FEBRUARY' => self::February,
            'MAR', 'MARCH' => self::March,
            'APR', 'APRIL' => self::April,
            'MAY' => self::May,
            'JUN', 'JUNE' => self::June,
            'JUL', 'JULY' => self::July,
            'AUG', 'AUGUST' => self::August,
            'SEP', 'SEPTEMBER' => self::September,
            'OCT', 'OCTOBER' => self::October,
            'NOV', 'NOVEMBER' => self::November,
            'DEC', 'DECEMBER' => self::December,
            default => null,
        };
    }
}
