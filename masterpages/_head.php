<?php
declare(strict_types=1);
// shared <head> for the master pages; styles are inline so no static file has to be served
/* @var QuickDRY\Web\Web $this */
?>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars(($this->MetaTitle ? $this->MetaTitle . ' - ' : '') . 'localgit') ?></title>
    <style>
        :root { --bg: #f4f5f7; --card: #fff; --text: #1c2128; --line: #d0d7de; --accent: #1f6feb; --error-bg: #ffebe9; --error: #a40e26; }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #0d1117; --card: #161b22; --text: #e6edf3; --line: #30363d; --accent: #388bfd; --error-bg: #3d1418; --error: #ffb3b8; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.5 system-ui, "Segoe UI", sans-serif; }
        header { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; padding: 12px 16px; background: var(--card); border-bottom: 1px solid var(--line); }
        header form { display: flex; gap: 12px; align-items: center; margin: 0; }
        main { max-width: 960px; margin: 0 auto; padding: 24px 16px; }
        h1 { margin: 0 0 16px; font-size: 1.5rem; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 8px; padding: 24px; }
        .narrow { max-width: 360px; margin: 8vh auto 0; }
        label { display: block; margin: 12px 0 4px; font-weight: 600; }
        input[type=email], input[type=password] { width: 100%; padding: 8px 10px; font: inherit; color: inherit; background: var(--bg); border: 1px solid var(--line); border-radius: 6px; }
        button { padding: 8px 16px; font: inherit; font-weight: 600; color: #fff; background: var(--accent); border: 0; border-radius: 6px; cursor: pointer; }
        .narrow button { width: 100%; margin-top: 20px; }
        .error { margin: 0; padding: 10px 12px; color: var(--error); background: var(--error-bg); border-radius: 6px; }
    </style>
</head>
