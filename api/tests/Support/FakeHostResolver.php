<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Replay\Security\HostResolver;

/** Answers from a script, one answer per call (the last one repeats); counts calls. */
final class FakeHostResolver implements HostResolver
{
    public int $calls = 0;

    /**
     * @param  list<list<string>>  $answers
     */
    public function __construct(private array $answers) {}

    public function resolve(string $host): array
    {
        $answer = $this->answers[min($this->calls, count($this->answers) - 1)] ?? [];
        $this->calls++;

        return $answer;
    }
}
