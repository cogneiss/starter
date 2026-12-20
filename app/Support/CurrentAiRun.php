<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The id of the agent run being executed, so a proposal made by one of its
 * tools can name the run. Bound as a scoped instance: a queue job or an Octane
 * request starts with none.
 */
final class CurrentAiRun
{
    private ?string $id = null;

    public function id(): ?string
    {
        return $this->id;
    }

    public function set(string $id): void
    {
        $this->id = $id;
    }

    public function forget(): void
    {
        $this->id = null;
    }
}
