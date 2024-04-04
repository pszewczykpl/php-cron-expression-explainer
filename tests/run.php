<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Autoloader.php';

use Pszewczyk\CronExplainer\Autoloader;
use Pszewczyk\CronExplainer\Exception\InvalidCronExpressionException;
use Pszewczyk\CronExplainer\Explainer\EnglishExplainer;
use Pszewczyk\CronExplainer\Model\JobSchedule;
use Pszewczyk\CronExplainer\Parser\CronParser;
use Pszewczyk\CronExplainer\Schedule\CollisionDetector;
use Pszewczyk\CronExplainer\Schedule\NextRunsCalculator;

Autoloader::register();

$passed = 0;
$failed = 0;

function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "[PASS] {$name}" . PHP_EOL;
    } catch (Throwable $e) {
        $failed++;
        echo "[FAIL] {$name}: {$e->getMessage()}" . PHP_EOL;
    }
}

function assertSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $exp = var_export($expected, true);
        $act = var_export($actual, true);
        throw new RuntimeException(($message !== '' ? $message . ' ' : '') . "Expected {$exp}, got {$act}");
    }
}

function assertThrows(string $exceptionClass, callable $fn): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $exceptionClass) {
            return;
        }
        throw new RuntimeException("Expected {$exceptionClass}, got " . $e::class . ": {$e->getMessage()}");
    }
    throw new RuntimeException("Expected {$exceptionClass}, but no exception was thrown");
}

$parser = new CronParser();
$explainer = new EnglishExplainer();
$calculator = new NextRunsCalculator();
$detector = new CollisionDetector($calculator);

test('parses standard 5-field expression with ranges and steps', function () use ($parser): void {
    $expr = $parser->parse('*/15 9-17 * * MON-FRI');
    assertSame([0, 15, 30, 45], $expr->minute->values);
    assertSame([9, 10, 11, 12, 13, 14, 15, 16, 17], $expr->hour->values);
    assertSame([1, 2, 3, 4, 5], $expr->dayOfWeek->values);
});

test('parses named months, sunday as 7, and @macros', function () use ($parser): void {
    $expr = $parser->parse('0 8 1 JAN,DEC 7');
    assertSame([1, 12], $expr->month->values);
    assertSame([0], $expr->dayOfWeek->values);

    $daily = $parser->parse('@daily');
    assertSame('@daily', $daily->macro);
    assertSame('0 0 * * *', $daily->normalized());
});

test('parses extended modifiers L, L-n, W, nL, and n#k', function () use ($parser): void {
    $lastDom = $parser->parse('0 0 L * *');
    assertSame(true, $lastDom->dayOfMonth->isLastDayOfMonth);

    $offsetDom = $parser->parse('0 0 L-2 * *');
    assertSame(2, $offsetDom->dayOfMonth->lastDayOffset);

    $weekday = $parser->parse('30 2 15W * *');
    assertSame(15, $weekday->dayOfMonth->nearestWeekday);

    $lastFri = $parser->parse('0 18 * * 5L');
    assertSame(5, $lastFri->dayOfWeek->lastWeekday);

    $thirdFri = $parser->parse('0 10 * * FRI#3');
    assertSame(5, $thirdFri->dayOfWeek->nthWeekday);
    assertSame(3, $thirdFri->dayOfWeek->nthOccurrence);
});

test('rejects invalid expressions', function () use ($parser): void {
    assertThrows(InvalidCronExpressionException::class, fn () => $parser->parse(''));
    assertThrows(InvalidCronExpressionException::class, fn () => $parser->parse('* * *'));
    assertThrows(InvalidCronExpressionException::class, fn () => $parser->parse('60 * * * *'));
    assertThrows(InvalidCronExpressionException::class, fn () => $parser->parse('*/0 * * * *'));
    assertThrows(InvalidCronExpressionException::class, fn () => $parser->parse('0 15-10 * * *'));
    assertThrows(InvalidCronExpressionException::class, fn () => $parser->parse('0 0 * * 5#6'));
    assertThrows(InvalidCronExpressionException::class, fn () => $parser->parse('@unknown'));
});

test('explains expressions in crisp natural english', function () use ($parser, $explainer): void {
    assertSame('Every 15 minutes', $explainer->explain($parser->parse('*/15 * * * *')));
    assertSame('At 09:00, Monday through Friday', $explainer->explain($parser->parse('0 9 * * MON-FRI')));
    assertSame('At 00:00, on the last day of the month', $explainer->explain($parser->parse('0 0 L * *')));
    assertSame('At 02:30, on the nearest weekday to day 15 of the month', $explainer->explain($parser->parse('30 2 15W * *')));
    assertSame('At 18:00, on the last Friday of the month', $explainer->explain($parser->parse('0 18 * * 5L')));
    assertSame('At 10:00, on the 3rd Friday of the month', $explainer->explain($parser->parse('0 10 * * 5#3')));
    assertSame('At 00:00, every day', $explainer->explain($parser->parse('@daily')));
});

test('calculates leap year Feb 29 2024 run accurately', function () use ($parser, $calculator): void {
    $tz = new DateTimeZone('UTC');
    $from = new DateTimeImmutable('2024-02-01 00:00:00', $tz);
    $runs = $calculator->calculate($parser->parse('0 12 29 2 *'), 2, $from, $tz);

    assertSame(2, count($runs));
    assertSame('2024-02-29T12:00:00+00:00', $runs[0]->format(DateTimeInterface::ATOM));
    assertSame('2028-02-29T12:00:00+00:00', $runs[1]->format(DateTimeInterface::ATOM));
});

test('handles Europe/Warsaw DST spring-forward cleanly', function () use ($parser, $calculator): void {
    // In Europe/Warsaw, 2024-03-31 jumps 02:00 -> 03:00 (+01:00 -> +02:00)
    $tz = new DateTimeZone('Europe/Warsaw');
    $from = new DateTimeImmutable('2024-03-30 23:00:00', $tz);
    $runs = $calculator->calculate($parser->parse('30 2 * * *'), 2, $from, $tz);

    assertSame(2, count($runs));
    // 2024-03-31 02:30 does not exist in Europe/Warsaw, so next valid 02:30 is April 1 (+02:00)
    assertSame('2024-04-01T02:30:00+02:00', $runs[0]->format(DateTimeInterface::ATOM));
    assertSame('2024-04-02T02:30:00+02:00', $runs[1]->format(DateTimeInterface::ATOM));
});

test('calculates extended modifiers L, W, and nth weekday runs', function () use ($parser, $calculator): void {
    $tz = new DateTimeZone('UTC');
    $from = new DateTimeImmutable('2024-01-01 00:00:00', $tz);

    // 2024-06-15 is Saturday -> nearest weekday is Friday 2024-06-14
    $wRuns = $calculator->calculate($parser->parse('0 9 15W 6 *'), 1, $from, $tz);
    assertSame('2024-06-14T09:00:00+00:00', $wRuns[0]->format(DateTimeInterface::ATOM));

    // 3rd Friday of March 2024 is 2024-03-15
    $nthRuns = $calculator->calculate($parser->parse('0 10 * 3 5#3'), 1, $from, $tz);
    assertSame('2024-03-15T10:00:00+00:00', $nthRuns[0]->format(DateTimeInterface::ATOM));

    // Last Friday of April 2024 is 2024-04-26
    $lastFriRuns = $calculator->calculate($parser->parse('0 18 * 4 5L'), 1, $from, $tz);
    assertSame('2024-04-26T18:00:00+00:00', $lastFriRuns[0]->format(DateTimeInterface::ATOM));
});

test('detects multi-job schedule collisions accurately', function () use ($parser, $detector): void {
    $tz = new DateTimeZone('UTC');
    $jobs = [
        new JobSchedule('db-backup', $parser->parse('0 2 * * *'), 1800, $tz),     // 02:00..02:30
        new JobSchedule('etl-sync', $parser->parse('15 2 * * *'), 1200, $tz),     // 02:15..02:35
        new JobSchedule('healthcheck', $parser->parse('0 4 * * *'), 60, $tz),     // 04:00..04:01
    ];

    $start = new DateTimeImmutable('2024-03-10 00:00:00', $tz);
    $collisions = $detector->detect($jobs, $start, 24 * 3600);

    assertSame(1, count($collisions));
    assertSame('db-backup', $collisions[0]->firstJob);
    assertSame('etl-sync', $collisions[0]->secondJob);
    assertSame(900, $collisions[0]->overlapSeconds);
    assertSame('2024-03-10T02:15:00+00:00', $collisions[0]->overlapStart->format(DateTimeInterface::ATOM));
});

test('cli smoke tests for explain, next, and collisions', function (): void {
    $bin = escapeshellarg(dirname(__DIR__) . '/bin/cron-explain');

    $explainOut = trim((string) shell_exec("php {$bin} explain '0 9 * * MON-FRI'"));
    assertSame('At 09:00, Monday through Friday', $explainOut);

    $nextOut = trim((string) shell_exec("php {$bin} next '0 0 L 2 *' --count=1 --tz=UTC --from='2024-01-01 00:00:00'"));
    assertSame('2024-02-29T00:00:00+00:00', $nextOut);

    $colOut = trim((string) shell_exec(
        "php {$bin} collisions --job='a|0 1 * * *|600' --job='b|5 1 * * *|600' --horizon-hours=12 --tz=UTC --from='2024-03-01 00:00:00'"
    ));
    if (!str_contains($colOut, 'a <-> b') || !str_contains($colOut, '(300s)')) {
        throw new RuntimeException("Unexpected collision CLI output: {$colOut}");
    }
});

echo PHP_EOL . "Summary: {$passed} passed, {$failed} failed" . PHP_EOL;
exit($failed > 0 ? 1 : 0);
