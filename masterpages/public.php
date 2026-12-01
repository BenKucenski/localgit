<?php
declare(strict_types=1);
// The layout for pages anyone can open (sign-in): no menu, a centred card.
/* @var QuickDRY\Web\Web $this */
?>
<!doctype html>
<html lang="en">
<?php require __DIR__ . '/_head.php'; ?>
<body>
<?= $this->HTML ?>
<script><?php readfile(__DIR__ . '/app.js'); ?></script>
</body>
</html>
