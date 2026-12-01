<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Coach\Review\PlanReview;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Every plan the coach wrote beside what was logged after it, with the checks it failed (read-only, no AI)')]
#[Signature('coach:review {email} {--since=14d : A span like 14d, or a date} {--json : One JSON object per plan}')]
final class CoachReview extends Command
{
    public function handle(): int
    {
        $user = User::query()->where('email', (string) $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        $rows = PlanReview::since($user, self::sinceFrom((string) $this->option('since')));

        if ($this->option('json')) {
            array_walk($rows, fn (array $row) => $this->line((string) json_encode($row, JSON_UNESCAPED_UNICODE)));

            return self::SUCCESS;
        }

        array_walk($rows, $this->printRow(...));
        $this->printTally($rows);

        return self::SUCCESS;
    }

    /**
     * @param  array{turn: int, at: string, kind: string, plan: list<string>, done: list<string>, findings: array<string, string>}  $row
     */
    private function printRow(array $row): void
    {
        $this->info(sprintf('#%d %s %s', $row['turn'], $row['at'], $row['kind']));

        foreach ($row['plan'] as $i => $line) {
            $this->line(sprintf('  %s  ->  %s', $line, $row['done'][$i]));
        }

        foreach ($row['findings'] as $check => $finding) {
            $this->warn(sprintf('  x %s: %s', $check, $finding));
        }
    }

    /**
     * @param  list<array{findings: array<string, string>}>  $rows
     */
    private function printTally(array $rows): void
    {
        $this->newLine();
        $this->table(['Check', 'Plans that failed it'], array_map(
            static fn (string $check): array => [$check, sprintf('%d of %d', count(array_filter($rows, static fn (array $row): bool => isset($row['findings'][$check]))), count($rows))],
            array_map(static fn ($check): string => $check->name(), PlanReview::checks()),
        ));
    }

    private static function sinceFrom(string $since): CarbonImmutable
    {
        return preg_match('/^(\d+)d$/', $since, $m) ? CarbonImmutable::now()->subDays((int) $m[1]) : CarbonImmutable::parse($since);
    }
}
