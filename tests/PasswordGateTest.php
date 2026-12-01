<?php
declare(strict_types=1);

namespace tests;

use common\web\Form;
use common\web\Icon;
use common\web\PasswordGate;
use PHPUnit\Framework\TestCase;

final class PasswordGateTest extends TestCase
{
    public function testNothingIsBlockedWhenNoChangeIsNeeded(): void
    {
        foreach (['/dashboard', '/repo', '/keys', '/help', '/password', '/home', '/', '/anything'] as $page) {
            self::assertFalse(PasswordGate::MustRedirect($page, false), $page);
        }
    }

    public function testOnlyThePasswordPageAndSignOutAreOpen(): void
    {
        foreach (['/password', '/signout', '/Password', '/PASSWORD/', '/password/', '/signout/'] as $page) {
            self::assertFalse(PasswordGate::MustRedirect($page, true), $page);
        }
        foreach (['/dashboard', '/repo', '/repo/history', '/keys', '/help', '/home', '/', '', '/password/x', '/passwords', '/password.json', '/signout2', '/PASSWORD/../keys'] as $page) {
            self::assertTrue(PasswordGate::MustRedirect($page, true), $page);
        }
    }

    public function testThePasswordFieldHasAShowButtonThatIsHiddenWithoutJavaScript(): void
    {
        $html = Form::PasswordField('new_password', 'new_password', 'New <password>', 'new-password', 'A "hint" & more');

        self::assertStringContainsString('type="password"', $html);
        self::assertStringContainsString('autocomplete="new-password"', $html);
        self::assertStringContainsString('class="btn btn-secondary toggle-password" data-target="new_password" aria-pressed="false" aria-label="Show password" title="Show password" hidden', $html);
        self::assertStringContainsString('New &lt;password&gt;', $html);
        self::assertStringContainsString('A &quot;hint&quot; &amp; more', $html);
        self::assertStringContainsString('aria-describedby="new_password-hint"', $html);
        self::assertStringNotContainsString('value=', $html, 'a password box never has a value filled in');
    }

    public function testIcons(): void
    {
        foreach (['menu', 'grid', 'key', 'lock', 'help', 'user', 'chevron', 'eye', 'eye-off', 'branch', 'folder', 'logout'] as $name) {
            self::assertStringContainsString('class="icon icon-' . $name . '"', Icon::Svg($name));
            self::assertStringContainsString('aria-hidden="true"', Icon::Svg($name));
        }
        self::assertStringContainsString('icon-eye when-shown', Icon::Svg('eye', 'when-shown'));
        // an unknown name draws nothing, rather than failing
        self::assertStringNotContainsString('<path', Icon::Svg('nothing'));
    }
}
