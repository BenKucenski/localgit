<?php
declare(strict_types=1);

namespace pages\keys;

use common\keys\SshKeyStore;
use common\keys\SshPublicKey;
use InvalidArgumentException;
use models\CurrentUser;
use QuickDRY\Utilities\HTTP;
use QuickDRY\Web\BasePage;
use QuickDRY\Web\Session;
use RuntimeException;

/**
 * The signed-in user's SSH public keys, and how to make one. Signed-in users only.
 */
class keys extends BasePage
{
    private const string FAILED = 'Your keys couldn\'t be read or saved.';

    /** SshKeyStore::All(), or null when they can't be read */
    public static ?array $Keys = null;
    /** what was typed, to refill the form after a failed attempt */
    public static string $Title = '';
    public static string $PublicKey = '';
    /** shown in the ssh-keygen command */
    public static string $CommentEmail = 'you@example.com';

    public static function Init(): void
    {
        parent::Init();
        self::setMasterPage(MASTERPAGE_USER);
        self::setMetaTitle('SSH keys');
    }

    public static function Get(): void
    {
        try {
            self::$Keys = self::Store()->All();
        } catch (RuntimeException $e) {
            error_log($e->getMessage());
            self::$Error = self::FAILED;
        }

        // only plain addresses go into a command people will copy: others could mean something to a shell
        $email = (string)CurrentUser::ID();
        if (preg_match('/^[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+\z/', $email)) {
            self::$CommentEmail = $email;
        }

        self::$Title = (string)Session::Get('key_title');
        self::$PublicKey = (string)Session::Get('key_text');
        Session::Set('key_title', null);
        Session::Set('key_text', null);
    }

    /** action=add or action=delete */
    public static function Post(): void
    {
        $field = static fn(string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';

        try {
            if ($field('action') === 'delete') {
                if (!self::Store()->Delete($field('id'))) {
                    self::Fail('That key no longer exists.');
                }
                HTTP::RedirectNotice('The key was deleted.', '/keys');
            } elseif ($field('action') === 'add') {
                $added = self::Store()->Add($field('title'), $field('public_key'));
                HTTP::RedirectNotice('Added the key "' . $added['title'] . '".', '/keys');
            }
        } catch (InvalidArgumentException $e) {
            // a pasted private key must not be kept, not even to refill the form
            $text = $field('public_key');
            $title = $field('title');
            Session::Set('key_title', SshPublicKey::LooksPrivate($title) ? '' : mb_substr($title, 0, SshKeyStore::TITLE_MAX_LENGTH));
            Session::Set('key_text', SshPublicKey::LooksPrivate($text) || strlen($text) > SshPublicKey::MAX_INPUT_BYTES ? '' : $text);
            self::Fail($e->getMessage());
        } catch (RuntimeException $e) {
            error_log($e->getMessage());
            self::Fail(self::FAILED);
        }

        HTTP::Redirect('/keys');
    }

    private static function Store(): SshKeyStore
    {
        return new SshKeyStore(CurrentUser::Account());
    }

    private static function Fail(string $message): never
    {
        HTTP::RedirectError($message, '/keys');
        exit; // RedirectError only returns on the command line
    }
}
