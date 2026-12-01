<?php
declare(strict_types=1);

namespace common\ssh;

/**
 * SSH settings from env.php. All are optional; SSH is off until SSH_HOST is set.
 */
final class SshSettings
{
    /** The name or address people connect to; "" while SSH isn't set up */
    public static function Host(): string
    {
        return trim((string)self::Value('SSH_HOST', ''));
    }

    public static function Enabled(): bool
    {
        return self::Host() !== '';
    }

    /** the one Windows account every SSH connection uses */
    public static function User(): string
    {
        return (string)self::Value('SSH_USER', 'git');
    }

    public static function Port(): int
    {
        return (int)self::Value('SSH_PORT', 22);
    }

    /** holds authorized_keys and the launcher; only the SSH account may write to it */
    public static function Folder(): string
    {
        return rtrim(str_replace('/', '\\', (string)self::Value('SSH_FOLDER', 'C:\\ProgramData\\localgit-ssh')), '\\');
    }

    /** What to give "git clone" for a repository */
    public static function CloneUrl(string $repository): string
    {
        $at = self::User() . '@' . self::Host();
        return self::Port() === 22 ? $at . ':' . $repository : 'ssh://' . $at . ':' . self::Port() . '/' . $repository;
    }

    /** The ssh command that checks a key without doing anything */
    public static function TestCommand(): string
    {
        return 'ssh -T ' . (self::Port() === 22 ? '' : '-p ' . self::Port() . ' ') . self::User() . '@' . (self::Host() ?: 'localhost');
    }

    private static function Value(string $name, mixed $default): mixed
    {
        return defined($name) ? constant($name) : $default;
    }
}
