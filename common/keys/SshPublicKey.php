<?php
declare(strict_types=1);

namespace common\keys;

use InvalidArgumentException;

/**
 * A checked SSH public key. The key data is taken apart and verified, not just pattern matched.
 *
 * Line() is rebuilt from the checked parts and never contains the comment, so nothing the
 * user typed (authorized_keys options such as command="...", extra lines) survives in it.
 */
final readonly class SshPublicKey
{
    public const int MAX_INPUT_BYTES = 16384;
    public const int RSA_MIN_BITS = 2048;
    public const int RSA_MAX_BITS = 16384;

    private const array ECDSA_POINT_BYTES = ['nistp256' => 65, 'nistp384' => 97, 'nistp521' => 133];

    private function __construct(
        public string $Type,
        /** the binary key, as base64 */
        public string $Data,
        public string $Comment
    )
    {
    }

    /**
     * @param string $input the contents of a .pub file: "<type> <base64> [comment]"
     * @throws InvalidArgumentException with a message that can be shown to the user
     */
    public static function Parse(string $input): self
    {
        if (strlen($input) > self::MAX_INPUT_BYTES) {
            throw new InvalidArgumentException('That is too long to be a public key.');
        }
        if (self::LooksPrivate($input)) {
            throw new InvalidArgumentException('That is a PRIVATE key. Never share it. Paste the public key: the file ending in .pub, '
                . 'or in PuTTYgen the box labelled "Public key for pasting into OpenSSH authorized_keys file". '
                . 'If this private key may have been seen by anyone else, make a new key pair.');
        }
        if (str_contains($input, 'BEGIN SSH2 PUBLIC KEY')) {
            throw new InvalidArgumentException('That is PuTTY\'s saved public key format, which isn\'t accepted. Open the private key (.ppk) in PuTTYgen '
                . 'and copy the box labelled "Public key for pasting into OpenSSH authorized_keys file".');
        }

        $input = trim($input);
        if ($input === '') {
            throw new InvalidArgumentException('Paste your public key.');
        }
        if (preg_match('/[\r\n]/', $input)) {
            throw new InvalidArgumentException('A public key is a single line. Add one key at a time.');
        }

        $parts = preg_split('/[ \t]+/', $input, 3);
        [$type, $data] = [$parts[0], $parts[1] ?? ''];
        $comment = $parts[2] ?? '';

        if ($type === 'ssh-dss') {
            throw new InvalidArgumentException('DSA keys are no longer secure. Make an Ed25519 key instead.');
        }
        if (!self::IsSupportedType($type)) {
            throw new InvalidArgumentException('That doesn\'t look like a supported public key. It should start with "ssh-ed25519", "ecdsa-sha2-" or "ssh-rsa".');
        }

        $blob = preg_match('#^[A-Za-z0-9+/]+={0,2}\z#', $data) ? base64_decode($data, true) : false;
        if ($blob === false || !self::IsValidBlob($type, $blob)) {
            throw new InvalidArgumentException('The key is damaged or incomplete. Copy the whole line from the .pub file.');
        }

        if ($type === 'ssh-rsa' && ($bits = self::RsaBits($blob)) < self::RSA_MIN_BITS) {
            throw new InvalidArgumentException('That RSA key has ' . $bits . ' bits. Use at least ' . self::RSA_MIN_BITS . ', or better, an Ed25519 key.');
        }

        return new self($type, base64_encode($blob), $comment);
    }

    /**
     * Whether text is, or includes part of, a private key. Such text must not be kept or shown
     * again. Covers OpenSSH and PEM files ("... PRIVATE KEY") and PuTTY's .ppk files.
     */
    public static function LooksPrivate(string $text): bool
    {
        foreach (['PRIVATE KEY', 'PuTTY-User-Key-File', 'Private-Lines:', 'Private-MAC:'] as $marker) {
            if (stripos($text, $marker) !== false) {
                return true;
            }
        }
        return false;
    }

    /** "<type> <base64>", safe to write to a file one per line */
    public function Line(): string
    {
        return $this->Type . ' ' . $this->Data;
    }

    /** The same as "ssh-keygen -l" prints */
    public function Fingerprint(): string
    {
        return 'SHA256:' . rtrim(base64_encode(hash('sha256', base64_decode($this->Data), true)), '=');
    }

    private static function IsSupportedType(string $type): bool
    {
        return in_array($type, [
            'ssh-ed25519', 'ssh-rsa',
            'ecdsa-sha2-nistp256', 'ecdsa-sha2-nistp384', 'ecdsa-sha2-nistp521',
            // keys held on a hardware security key
            'sk-ssh-ed25519@openssh.com', 'sk-ecdsa-sha2-nistp256@openssh.com',
        ], true);
    }

    /**
     * A key is a list of length-prefixed fields (RFC 4253). Each type has a fixed set, and
     * nothing may be left over.
     */
    private static function IsValidBlob(string $type, string $blob): bool
    {
        $fields = self::Fields($blob);
        if ($fields === null || ($fields[0] ?? null) !== $type) {
            return false;
        }

        switch ($type) {
            case 'ssh-ed25519':
                return count($fields) === 2 && strlen($fields[1]) === 32;
            case 'sk-ssh-ed25519@openssh.com':
                return count($fields) === 3 && strlen($fields[1]) === 32 && $fields[2] !== '';
            case 'ssh-rsa': // type, exponent, modulus
                return count($fields) === 3 && self::IsPositiveNumber($fields[1]) && self::IsPositiveNumber($fields[2])
                    && self::RsaBits($blob) <= self::RSA_MAX_BITS;
            default: // ECDSA: type, curve, point; the sk- form adds the application
                $sk = str_starts_with($type, 'sk-');
                $curve = $sk ? 'nistp256' : substr($type, strlen('ecdsa-sha2-'));
                return count($fields) === ($sk ? 4 : 3)
                    && $fields[1] === $curve
                    && strlen($fields[2]) === self::ECDSA_POINT_BYTES[$curve]
                    && $fields[2][0] === "\x04"
                    && (!$sk || $fields[3] !== '');
        }
    }

    /** @return string[]|null null when the lengths don't add up */
    private static function Fields(string $blob): ?array
    {
        $fields = [];
        for ($at = 0, $end = strlen($blob); $at < $end; $at += $length) {
            if ($at + 4 > $end) {
                return null;
            }
            $length = unpack('N', $blob, $at)[1];
            $at += 4;
            if ($length > $end - $at) {
                return null;
            }
            $fields[] = substr($blob, $at, $length);
        }
        return $fields;
    }

    /** SSH numbers are big-endian, with a zero byte first when the top bit is set, and no other padding */
    private static function IsPositiveNumber(string $bytes): bool
    {
        if ($bytes === '' || (ord($bytes[0]) & 0x80)) {
            return false;
        }
        return $bytes[0] !== "\0" || (strlen($bytes) > 1 && (ord($bytes[1]) & 0x80));
    }

    private static function RsaBits(string $blob): int
    {
        $modulus = ltrim(self::Fields($blob)[2], "\0");
        return $modulus === '' ? 0 : (strlen($modulus) - 1) * 8 + strlen(decbin(ord($modulus[0])));
    }
}
