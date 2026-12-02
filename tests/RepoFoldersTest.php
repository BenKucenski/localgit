<?php
declare(strict_types=1);

namespace tests;

use common\repos\RepoFolders;
use common\users\UserAccount;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RepoFoldersTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!defined('DATA_FOLDER')) {
            $folder = sys_get_temp_dir() . '/localgit-data-' . bin2hex(random_bytes(6));
            mkdir($folder);
            define('DATA_FOLDER', $folder);
        }
    }

    private static function store(): RepoFolders
    {
        $id = bin2hex(random_bytes(6));
        return new RepoFolders(UserAccount::Create("folders-$id@example.test", $id . $id));
    }

    public function testGroupsRepositoriesIntoFoldersAndLeavesTheRestLoose(): void
    {
        $store = self::store();
        $store->Create('Books');
        $store->Create('Apps');
        $store->Assign('one', 'Books');
        $store->Assign('two', 'apps'); // folder names ignore case

        $group = $store->Group(['one', 'two', 'three']);
        self::assertSame(['Apps', 'Books'], array_keys($group['folders']));
        self::assertSame(['two'], $group['folders']['Apps']);
        self::assertSame(['one'], $group['folders']['Books']);
        self::assertSame(['three'], $group['loose']);

        $store->Assign('one', null);
        self::assertSame(['one', 'three'], $store->Group(['one', 'two', 'three'])['loose']);
    }

    public function testRepositoriesThatNoLongerExistAreIgnored(): void
    {
        $store = self::store();
        $store->Create('Books');
        $store->Assign('gone', 'Books');
        self::assertSame([], $store->Group(['other'])['folders']['Books']);
    }

    public function testRenameAndDeleteMoveTheirRepositories(): void
    {
        $store = self::store();
        $store->Create('Books');
        $store->Assign('one', 'Books');

        $store->Rename('Books', 'Writing');
        self::assertSame(['one'], $store->Group(['one'])['folders']['Writing']);

        $store->Delete('Writing');
        $group = $store->Group(['one']);
        self::assertSame([], $group['folders']);
        self::assertSame(['one'], $group['loose']);
    }

    public function testBadRequestsAreRefused(): void
    {
        $store = self::store();
        $store->Create('Books');

        foreach ([
                     fn() => $store->Create('books'),
                     fn() => $store->Create('   '),
                     fn() => $store->Create(str_repeat('x', RepoFolders::NAME_MAX_LENGTH + 1)),
                     fn() => $store->Create("bad\nname"),
                     fn() => $store->Assign('one', 'Nope'),
                     fn() => $store->Assign('../one', 'Books'),
                     fn() => $store->Rename('Nope', 'Other'),
                     fn() => $store->Delete('Nope'),
                 ] as $request) {
            try {
                $request();
                self::fail('Expected the request to be refused');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
