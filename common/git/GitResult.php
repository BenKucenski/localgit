<?php
declare(strict_types=1);

namespace common\git;

/**
 * What one git command produced.
 */
final readonly class GitResult
{
    /**
     * @param string[] $Args the arguments after "git"
     */
    public function __construct(
        public array  $Args,
        public int    $ExitCode,
        public string $Output,
        public string $ErrorOutput
    )
    {
    }

    public function Succeeded(): bool
    {
        return $this->ExitCode === 0;
    }

    /** stdout without the trailing newline */
    public function Text(): string
    {
        return rtrim($this->Output, "\r\n");
    }

    /** @return string[] non-empty lines of stdout */
    public function Lines(): array
    {
        return array_values(array_filter(preg_split('/\r?\n/', $this->Output), static fn(string $l) => $l !== ''));
    }
}
