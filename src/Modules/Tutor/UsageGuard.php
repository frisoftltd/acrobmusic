<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use App\Core\Config;
use DateTimeImmutable;

/**
 * The tutor's spend guard. Before every API call it checks two limits:
 *  - a monthly budget in US dollars for the whole app (TUTOR_MONTHLY_BUDGET_USD, default 20), against
 *    the estimated cost of every call this calendar month (UTC);
 *  - a daily token limit per user (TUTOR_DAILY_TOKEN_LIMIT, default 2,000,000 tokens, counting input,
 *    cache and output tokens).
 * The cost is an estimate from the token counts the API returns and the list prices below (per million
 * tokens, US dollars). The Anthropic Console's own spend limit is the hard stop; this guard stops the
 * app well before it.
 */
final class UsageGuard
{
    public const DEFAULT_BUDGET_USD = 20.0;
    public const DEFAULT_DAILY_TOKENS = 2_000_000;

    /** model => [input, output, cache read, cache write (5-minute)] in USD per million tokens. */
    private const PRICES = [
        'claude-opus-5-5' => [4.0, 20.0, 0.20, 5.0],
        'claude-opus-5' => [5.0, 25.0, 0.50, 6.25],
        'claude-opus-4-8' => [5.0, 25.0, 0.50, 6.25],
        'claude-sonnet-5-5' => [2.0, 10.0, 0.10, 2.50],
        'claude-sonnet-5' => [2.0, 10.0, 0.20, 2.50],
        'claude-haiku-5-5' => [0.10, 0.50, 0.01, 0.125],
    ];
    /** For a model not in the table: the most expensive Opus rates, so the guard errs on the safe side. */
    private const FALLBACK_PRICE = [5.0, 25.0, 0.50, 6.25];

    public function __construct(
        private readonly TutorRepository $repo,
        public readonly float $monthlyBudgetUsd = self::DEFAULT_BUDGET_USD,
        public readonly int $dailyTokenLimit = self::DEFAULT_DAILY_TOKENS,
    ) {
    }

    public static function fromConfig(TutorRepository $repo, Config $config): self
    {
        $budget = (string) $config->get('TUTOR_MONTHLY_BUDGET_USD', '');
        $daily = (string) $config->get('TUTOR_DAILY_TOKEN_LIMIT', '');
        return new self(
            $repo,
            is_numeric($budget) && (float) $budget >= 0 ? (float) $budget : self::DEFAULT_BUDGET_USD,
            ctype_digit($daily) ? (int) $daily : self::DEFAULT_DAILY_TOKENS,
        );
    }

    /** Estimated cost of one response, in millionths of a dollar. @param array<string,int> $usage */
    public static function costMicroUsd(string $model, array $usage): int
    {
        [$in, $out, $read, $write] = self::PRICES[$model] ?? self::FALLBACK_PRICE;
        return (int) ceil(
            ($usage['input_tokens'] ?? 0) * $in
            + ($usage['output_tokens'] ?? 0) * $out
            + ($usage['cache_read_input_tokens'] ?? 0) * $read
            + ($usage['cache_creation_input_tokens'] ?? 0) * $write
        );
    }

    /** @return array{0:string,1:string} first day of this month and of next month, UTC, Y-m-d */
    private static function month(DateTimeImmutable $nowUtc): array
    {
        $first = $nowUtc->modify('first day of this month')->setTime(0, 0);
        return [$first->format('Y-m-d'), $first->modify('+1 month')->format('Y-m-d')];
    }

    /** Estimated spend this month, in dollars. */
    public function monthSpendUsd(DateTimeImmutable $nowUtc): float
    {
        [$from, $to] = self::month($nowUtc);
        return $this->repo->costBetween($from, $to) / 1_000_000;
    }

    /** Null when a call may go ahead, otherwise the reason it may not (safe to show). */
    public function refusal(int $userId, DateTimeImmutable $nowUtc): ?string
    {
        $spent = $this->monthSpendUsd($nowUtc);
        if ($spent >= $this->monthlyBudgetUsd) {
            return sprintf(
                'The tutor has reached this month\'s budget (about $%.2f of $%.2f). It starts again on the 1st (UTC). To raise the budget, change TUTOR_MONTHLY_BUDGET_USD in the server\'s .env file.',
                $spent,
                $this->monthlyBudgetUsd
            );
        }
        if ($this->dailyTokenLimit > 0 && $this->repo->tokensOn($userId, $nowUtc->format('Y-m-d')) >= $this->dailyTokenLimit) {
            return 'You have used today\'s tutor allowance (TUTOR_DAILY_TOKEN_LIMIT). It resets at midnight UTC.';
        }
        return null;
    }

    /** @param array<string,int> $usage */
    public function record(int $userId, string $model, array $usage, DateTimeImmutable $nowUtc): void
    {
        $this->repo->addUsage(
            $userId,
            $nowUtc->format('Y-m-d'),
            $usage['input_tokens'] ?? 0,
            $usage['output_tokens'] ?? 0,
            $usage['cache_read_input_tokens'] ?? 0,
            $usage['cache_creation_input_tokens'] ?? 0,
            self::costMicroUsd($model, $usage)
        );
    }

    /** @return array{spent:float,budget:float,percent:int} for the page */
    public function summary(DateTimeImmutable $nowUtc): array
    {
        $spent = $this->monthSpendUsd($nowUtc);
        return [
            'spent' => $spent,
            'budget' => $this->monthlyBudgetUsd,
            'percent' => $this->monthlyBudgetUsd > 0 ? (int) min(100, round($spent / $this->monthlyBudgetUsd * 100)) : 100,
        ];
    }
}
