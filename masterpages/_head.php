<?php
declare(strict_types=1);
// Shared <head> for the master pages. The styles are put inside the page (not linked), so the
// pages look right wherever the website is served from, and no other site's files are loaded.
/* @var QuickDRY\Web\Web $this */

// before the page paints, so a collapsed side menu doesn't flash open
$collapsedScript = "try { if (localStorage.getItem('sidebar') === 'collapsed') document.documentElement.classList.add('sidebar-collapsed'); } catch (e) {}";
?>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= htmlspecialchars(($this->MetaTitle ? $this->MetaTitle . ' - ' : '') . 'localgit') ?></title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Crect width='24' height='24' rx='5' fill='%23172331'/%3E%3Cg fill='none' stroke='%23fff' stroke-width='2' stroke-linecap='round'%3E%3Ccircle cx='8' cy='6.5' r='2'/%3E%3Ccircle cx='8' cy='17.5' r='2'/%3E%3Ccircle cx='16' cy='9' r='2'/%3E%3Cpath d='M8 8.5v7M16 11c0 3.5-6 2.5-8 5'/%3E%3C/g%3E%3C/svg%3E">
    <script><?= $collapsedScript ?></script>
    <style><?php readfile(__DIR__ . '/theme.css'); ?></style>
</head>
