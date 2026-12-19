<?php

namespace App\Support;

use App\Models\ScreeningQuestion;
use App\Models\Visit;
use Illuminate\Support\Collection;

final readonly class CheckInResult
{
    /**
     * @param  Collection<int, ScreeningQuestion>  $failedQuestions
     */
    public function __construct(
        public Visit $visit,
        public Collection $failedQuestions,
    ) {}

    public function passed(): bool
    {
        return $this->failedQuestions->isEmpty();
    }

    public function failureMessage(): string
    {
        return $this->failedQuestions->pluck('failure_message')->filter()->first()
            ?? 'Based on your answers we are unable to check you in today. Please speak with a staff member.';
    }
}
