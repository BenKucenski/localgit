<?php
declare(strict_types=1);

namespace common\repos;

use QuickDRY\Utilities\DataFolder;
use RuntimeException;

/**
 * JSON files in DATA_FOLDER/cache/<scope> for results that are slow to work out.
 *
 * Only cache things that can never change, which in git means anything worked out from a
 * commit hash. Nothing expires or is invalidated. Deleting the cache folder is always safe.
 * If the cache can't be read or written, the value is just worked out again.
 */
final class JsonCache
{
    /** change this when the shape of cached data changes, so old files are ignored */
    private const int VERSION = 1;

    /**
     * @param string $scope sub-folder, e.g. "<user hash>/<repository>". It must come from checked values.
     */
    public function __construct(private readonly string $scope)
    {
    }

    /**
     * @param string[] $key everything the value depends on
     * @param callable $compute returns a value that survives JSON: arrays, strings, numbers, bools.
     *                          null isn't stored, so looking up things that don't exist adds no files.
     */
    public function Remember(array $key, callable $compute): mixed
    {
        $file = null;
        try {
            $name = hash('sha256', serialize([self::VERSION, ...$key])) . '.json';
            $file = DataFolder::Folder('cache/' . $this->scope) . '/' . $name;
        } catch (RuntimeException $e) {
            error_log('Cache unavailable: ' . $e->getMessage());
        }

        if ($file !== null && is_file($file)) {
            $stored = json_decode((string)@file_get_contents($file), true);
            if (is_array($stored) && array_key_exists('value', $stored)) {
                return $stored['value'];
            }
        }

        $value = $compute();

        if ($file !== null && $value !== null) {
            // text that isn't UTF-8 (old commit messages) is stored with replacement characters
            $json = json_encode(['value' => $value], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            // written aside and renamed, so another request never reads half a file
            $temp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
            if ($json === false || @file_put_contents($temp, $json) !== strlen($json) || !@rename($temp, $file)) {
                @unlink($temp);
            }
        }

        return $value;
    }
}
