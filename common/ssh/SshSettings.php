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

    /**
     * Whether SSH is reached through a Cloudflare Tunnel (SSH_CLOUDFLARE). Then everyone
     * connecting needs Cloudflare's cloudflared tool and an SSH config entry (ClientConfig()),
     * and SSH_PORT doesn't matter to them: the tunnel is always reached on the usual port.
     */
    public static function ViaCloudflare(): bool
    {
        return self::Value('SSH_CLOUDFLARE', false) === true;
    }

    /** The port people connect to */
    public static function ClientPort(): int
    {
        return self::ViaCloudflare() ? 22 : self::Port();
    }

    /** What to give "git clone" for a repository */
    public static function CloneUrl(string $repository): string
    {
        $at = self::User() . '@' . self::Host();
        return self::ClientPort() === 22 ? $at . ':' . $repository : 'ssh://' . $at . ':' . self::ClientPort() . '/' . $repository;
    }

    /** The ssh command that checks a key without doing anything */
    public static function TestCommand(): string
    {
        return 'ssh -T ' . (self::ClientPort() === 22 ? '' : '-p ' . self::ClientPort() . ' ') . self::User() . '@' . (self::Host() ?: 'localhost');
    }

    /** The entry for each user's ~/.ssh/config that sends SSH through cloudflared */
    public static function ClientConfig(string $host): string
    {
        return "Host " . $host . "\n    ProxyCommand cloudflared access ssh --hostname %h\n";
    }

    /**
     * A name to suggest for the SSH address, from the address the website is opened at:
     * git.example.com becomes ssh.example.com. A placeholder when that address is no help
     * (localhost, an IP address, or anything that isn't a plain domain name).
     */
    public static function SuggestedPublicHost(string $httpHost): string
    {
        $placeholder = 'ssh.example.com';
        $host = strtolower(trim(preg_replace('/:\d+\z/', '', $httpHost) ?? ''));
        if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}\z/', $host)
            || preg_match('/(?:^|\.)(?:localhost|local|test|invalid|example)\z/', $host)) {
            return $placeholder;
        }
        $labels = explode('.', $host);
        if (count($labels) >= 3) {
            $labels[0] = 'ssh';
            return implode('.', $labels);
        }

        return 'ssh.' . $host;
    }

    private static function Value(string $name, mixed $default): mixed
    {
        return defined($name) ? constant($name) : $default;
    }
}
