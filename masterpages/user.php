<?php
declare(strict_types=1);
// The signed-in layout: a navy top bar, a collapsible side menu and the page. Someone who still
// has to choose a password gets the bar without the menu (see common\web\PasswordGate).
/* @var QuickDRY\Web\Web $this */

use common\web\Html;
use common\web\Icon;
use models\CurrentUser;
use QuickDRY\Web\Csrf;

$email = (string)CurrentUser::ID();
$forced = CurrentUser::MustChangePassword();
$path = strtolower(rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/')) ?: '/';

// heading => [label, icon, address, other addresses that belong to it]
$menu = [
    'Workspace' => [['Dashboard', 'grid', '/dashboard', ['/repo']], ['Contributions', 'activity', '/contributions', []]],
    'Account' => [['SSH keys', 'key', '/keys', []], ['Change password', 'lock', '/password', []]],
    'More' => [['Help', 'help', '/help', []]],
];
$isHere = static fn(string $address) => $path === $address || str_starts_with($path, $address . '/');
?>
<!doctype html>
<html lang="en">
<?php require __DIR__ . '/_head.php'; ?>
<body class="<?= $forced ? 'no-sidebar' : '' ?>">
<header class="app-topbar">
    <?php if (!$forced) { ?>
        <button type="button" class="app-topbar-btn" id="sidebarToggle" aria-controls="appSidebar" aria-label="Show or hide the menu" title="Show or hide the menu"><?= Icon::Svg('menu') ?></button>
    <?php } ?>
    <?php if ($forced) { ?>
        <span class="app-brand"><?= Icon::Svg('branch') ?> <span class="app-brand-name">localgit</span></span>
    <?php } else { ?>
        <a class="app-brand" href="/dashboard"><?= Icon::Svg('branch') ?> <span class="app-brand-name">localgit</span><span class="app-brand-sub">Repositories</span></a>
    <?php } ?>
    <div class="app-topbar-right">
        <details class="app-menu">
            <summary class="app-topbar-btn" aria-label="Your account" title="<?= Html::E($email) ?>"><?= Icon::Svg('user', 'icon-lg') ?><span class="app-menu-name"><?= Html::E($email) ?></span><?= Icon::Svg('chevron') ?></summary>
            <div class="app-menu-list">
                <span class="app-menu-email"><?= Html::E($email) ?></span>
                <?php if (!$forced) { ?>
                    <a class="app-menu-item" href="/password"><?= Icon::Svg('lock') ?> Change password</a>
                    <a class="app-menu-item" href="/keys"><?= Icon::Svg('key') ?> SSH keys</a>
                    <hr>
                <?php } ?>
                <form method="post" action="/signout">
                    <?= Csrf::HiddenInput() ?>
                    <button type="submit" class="app-menu-item"><?= Icon::Svg('logout') ?> Sign out</button>
                </form>
            </div>
        </details>
    </div>
</header>

<div class="app-body">
    <?php if (!$forced) { ?>
        <nav class="app-sidebar" id="appSidebar" aria-label="Main">
            <?php foreach ($menu as $heading => $items) { ?>
                <div class="app-nav-group">
                    <div class="app-nav-heading"><?= Html::E($heading) ?></div>
                    <?php foreach ($items as [$label, $icon, $address, $also]) {
                        $active = $isHere($address) || array_filter($also, $isHere); ?>
                        <a class="app-nav-link <?= $active ? 'active' : '' ?>" href="<?= Html::E($address) ?>" title="<?= Html::E($label) ?>"
                            <?= $active ? 'aria-current="page"' : '' ?>><?= Icon::Svg($icon) ?><span><?= Html::E($label) ?></span></a>
                    <?php } ?>
                </div>
            <?php } ?>
        </nav>
        <div class="app-sidebar-shade" id="sidebarShade"></div>
    <?php } ?>
    <main class="app-main">
        <div class="app-page">
            <?= $this->HTML ?>
        </div>
    </main>
</div>
<script><?php readfile(__DIR__ . '/app.js'); ?></script>
</body>
</html>
