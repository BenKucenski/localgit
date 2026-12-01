<?php
declare(strict_types=1);

namespace common\git;

/**
 * URLs are as configured, so they can contain credentials. Use
 * GitClient::HideCredentials() before showing or logging them.
 */
final readonly class GitRemote
{
    public function __construct(
        public string $Name,
        public string $FetchUrl,
        public string $PushUrl
    )
    {
    }
}
