<?php
declare(strict_types=1);

namespace common\ssh;

/**
 * Looks at the ref updates at the start of a push (git's receive-pack protocol) so a push can be
 * refused before git sees it. A push opens with pkt-lines "<old> <new> <ref>", the first one
 * followed by a NUL and the client's capabilities, ended by a flush packet ("0000"); the pack
 * data follows. Each pkt-line starts with its length as four hex digits, counting those four.
 */
final class PushGuard
{
    /** a pkt-line is never longer than this */
    private const int MAX_PACKET = 65520;

    /**
     * Reads the update commands from a stream and returns every byte read, so the caller can
     * hand them on to git unchanged. Stops after the flush packet, or at the end of the stream.
     *
     * @param resource $stream
     */
    public static function ReadCommands($stream): string
    {
        $raw = '';
        while (true) {
            $length = self::ReadExactly($stream, 4);
            $raw .= $length;
            if (strlen($length) < 4 || !ctype_xdigit($length)) {
                return $raw; // not a pkt-line: let git deal with it
            }
            $size = (int)hexdec($length);
            if ($size === 0 || $size < 4 || $size > self::MAX_PACKET) {
                return $raw; // flush: the commands are over (or nonsense, which git will reject)
            }
            $body = self::ReadExactly($stream, $size - 4);
            $raw .= $body;
            if (strlen($body) < $size - 4) {
                return $raw;
            }
        }
    }

    /**
     * @return array<int,array{old:string,new:string,ref:string}>
     */
    public static function ParseCommands(string $bytes): array
    {
        $commands = [];
        $offset = 0;
        $total = strlen($bytes);
        while ($offset + 4 <= $total) {
            $length = substr($bytes, $offset, 4);
            if (!ctype_xdigit($length)) {
                break;
            }
            $size = (int)hexdec($length);
            if ($size < 4 || $offset + $size > $total) {
                break; // a flush (0), or a broken packet
            }
            $line = substr($bytes, $offset + 4, $size - 4);
            $offset += $size;

            $line = explode("\0", $line, 2)[0]; // the capabilities follow a NUL
            if (preg_match('/^([0-9a-f]{40}|[0-9a-f]{64}) ([0-9a-f]{40}|[0-9a-f]{64}) (\S.*?)\n?$/', $line, $match)) {
                $commands[] = ['old' => $match[1], 'new' => $match[2], 'ref' => $match[3]];
            }
        }
        return $commands;
    }

    /**
     * Branch names this push would create (not update or delete).
     *
     * @param array<int,array{old:string,new:string,ref:string}> $commands
     * @return string[]
     */
    public static function NewBranches(array $commands): array
    {
        $names = [];
        foreach ($commands as $command) {
            if (preg_match('/^0+$/', $command['old']) && !preg_match('/^0+$/', $command['new']) && str_starts_with($command['ref'], 'refs/heads/')) {
                $names[] = substr($command['ref'], strlen('refs/heads/'));
            }
        }
        return $names;
    }

    /**
     * The first new branch whose name differs from an existing branch, or from another new one,
     * only by capital letters. A branch that already exists with exactly the same name is not a
     * conflict (it isn't new).
     *
     * @param string[] $newBranches
     * @param string[] $existingBranches
     * @return string|null a message for the person pushing, or null when nothing conflicts
     */
    public static function CaseConflict(array $newBranches, array $existingBranches): ?string
    {
        $taken = [];
        foreach ($existingBranches as $name) {
            $taken[mb_strtolower($name)] ??= $name;
        }
        foreach ($newBranches as $name) {
            $key = mb_strtolower($name);
            if (isset($taken[$key]) && $taken[$key] !== $name) {
                return "Cannot create the branch '$name': '{$taken[$key]}' already exists. "
                    . 'Branch names that differ only by capital letters are not allowed; use that branch or choose another name.';
            }
            $taken[$key] ??= $name;
        }
        return null;
    }

    /** @param resource $stream */
    private static function ReadExactly($stream, int $length): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($stream, $length - strlen($data));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $data .= $chunk;
        }
        return $data;
    }
}
