<?php
declare(strict_types=1);

use models\CurrentUser;
use QuickDRY\Web\Csrf;

/* @var QuickDRY\Web\Web $this */
?>
<!doctype html>
<html lang="en">
<?php require __DIR__ . '/_head.php'; ?>
<body>
<header>
    <nav>
        <strong>localgit</strong>
        <a href="/dashboard">Dashboard</a>
        <a href="/keys">SSH keys</a>
        <a href="/help">Help</a>
    </nav>
    <form method="post" action="/signout">
        <?= Csrf::HiddenInput() ?>
        <span><?= htmlspecialchars((string)CurrentUser::ID()) ?></span>
        <button type="submit">Sign out</button>
    </form>
</header>
<main>
    <?= $this->HTML ?>
</main>
</body>
</html>
