<?php
declare(strict_types=1);

namespace common\web;

/** Form pieces shared by pages */
final class Form
{
    /**
     * A password box with a button that shows what's typed. The button is hidden until
     * JavaScript is running (masterpages/app.js), so it's never a button that does nothing.
     * Pressing it again hides the password, and leaving the page does too.
     *
     * @param string $id the box's id, and its label's target; fixed names only
     * @param string $autocomplete "current-password" or "new-password", for password managers
     * @param string|null $hint a line of help under the box
     */
    public static function PasswordField(string $id, string $name, string $label, string $autocomplete, ?string $hint = null, bool $autofocus = false): string
    {
        $e = static fn(string $v) => Html::E($v);

        return '<div class="mb-3">'
            . '<label for="' . $e($id) . '" class="form-label">' . $e($label) . '</label>'
            . '<div class="input-group">'
            . '<input type="password" class="form-control" id="' . $e($id) . '" name="' . $e($name) . '" autocomplete="' . $e($autocomplete) . '"'
            . ' required autocapitalize="off" spellcheck="false"' . ($autofocus ? ' autofocus' : '') . ($hint !== null ? ' aria-describedby="' . $e($id) . '-hint"' : '') . '>'
            . '<button type="button" class="btn btn-secondary toggle-password" data-target="' . $e($id) . '" aria-pressed="false" aria-label="Show password" title="Show password" hidden>'
            . Icon::Svg('eye', 'when-hidden') . Icon::Svg('eye-off', 'when-shown')
            . '</button></div>'
            . ($hint !== null ? '<div class="form-text" id="' . $e($id) . '-hint">' . $e($hint) . '</div>' : '')
            . '</div>';
    }
}
