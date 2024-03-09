<?php

declare(strict_types=1);

namespace Pszewczyk\CronExplainer\Schedule;

use DateTimeImmutable;
use InvalidArgumentException;
use Pszewczyk\CronExplainer\Model\JobSchedule;
use Pszewczyk\CronExplainer\Model\ScheduleCollision;

final class CollisionDetector
{
    public const int MAX_RUNS_PER_JOB = 2000;

    public function __construct(
        private readonly NextRunsCalculator $calculator = new NextRunsCalculator(),
    ) {
    }

    /**
     * @param list<JobSchedule> $jobs
     * @return list<ScheduleCollision>
     */
    public function detect(
        array $jobs,
        DateTimeImmutable $windowStart,
        int $horizonSeconds,
    ): array {
        if ($horizonSeconds < 60) {
            throw new InvalidArgumentException('Horizon must be at least 60 seconds.');
        }

        $windowEndTs = $windowStart->getTimestamp() + $horizonSeconds;
        $windowStartTs = $windowStart->getTimestamp();

        /** @var list<array{job: string, start: int, end: int}> $intervals */
        $intervals = [];

        foreach ($jobs as $job) {
            $probeFrom = (new DateTimeImmutable('@' . ($windowStartTs - 60)))->setTimezone($job->timezone);
            $runs = $this->calculator->calculate($job->expression, self::MAX_RUNS_PER_JOB, $probeFrom, $job->timezone);

            foreach ($runs as $run) {
                $startTs = $run->getTimestamp();
                if ($startTs >= $windowEndTs) {
                    break;
                }
                if ($startTs < $windowStartTs) {
                    continue;
                }
                $intervals[] = [
                    'job' => $job->name,
                    'start' => $startTs,
                    'end' => $startTs + $job->durationSeconds,
                ];
            }
        }

        usort($intervals, static fn (array $a, array $b): int => $a['start'] <=> $b['start'] ?: strcmp($a['job'], $b['job']));

        $collisions = [];
        $count = count($intervals);

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                if ($intervals[$j]['start'] >= $intervals[$i]['end']) {
                    break;
                }
                if ($intervals[$i]['job'] === $intervals[$j]['job']) {
                    continue;
                }

                $overlapStart = max($intervals[$i]['start'], $intervals[$j]['start']);
                $overlapEnd = min($intervals[$i]['end'], $intervals[$j]['end']);
                $overlapSeconds = $overlapEnd - $overlapStart;

                if ($overlapSeconds > 0) {
                    $tz = $windowStart->getTimezone();
                    $collisions[] = new ScheduleCollision(
                        firstJob: $intervals[$i]['job'],
                        secondJob: $intervals[$j]['job'],
                        overlapStart: (new DateTimeImmutable('@' . $overlapStart))->setTimezone($tz),
                        overlapEnd: (new DateTimeImmutable('@' . $overlapEnd))->setTimezone($tz),
                        overlapSeconds: $overlapSeconds,
                    );
                }
            }
        }

        return $collisions;
    }
}
