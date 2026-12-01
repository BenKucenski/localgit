<?php
declare(strict_types=1);

namespace common\git;

use RuntimeException;

/**
 * Git could not be run, timed out, or a command failed.
 * Result is set when git ran; it holds the exit code and output.
 */
class GitException extends RuntimeException
{
    public function __construct(string $message, public readonly ?GitResult $Result = null)
    {
        parent::__construct($message, $Result->ExitCode ?? 0);
    }
}
