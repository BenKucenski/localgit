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
        h2 { margin: 0 0 12px; font-size: 1.1rem; }
        .card + .card { margin-top: 16px; }
        .row { display: flex; flex-wrap: wrap; gap: 8px; }
        .row input { flex: 1 1 200px; width: auto; }
        .hint { margin: 8px 0 0; opacity: .75; font-size: .9rem; }
        .list { margin: 0; padding: 0; list-style: none; }
        .list li { padding: 8px 0; border-top: 1px solid var(--line); overflow-wrap: anywhere; }
        .notice, .error { margin-bottom: 16px; }
        .notice { margin-top: 0; padding: 10px 12px; background: var(--card); border: 1px solid var(--accent); border-radius: 6px; }
        input[type=text], input[type=email], input[type=password] { width: 100%; padding: 8px 10px; font: inherit; color: inherit; background: var(--bg); border: 1px solid var(--line); border-radius: 6px; }
        button { padding: 8px 16px; font: inherit; font-weight: 600; color: #fff; background: var(--accent); border: 0; border-radius: 6px; cursor: pointer; }
        .narrow button { width: 100%; margin-top: 20px; }
        .error { margin: 0; padding: 10px 12px; color: var(--error); background: var(--error-bg); border-radius: 6px; }

        header nav { display: flex; flex-wrap: wrap; gap: 16px; align-items: center; }
        textarea { display: block; width: 100%; padding: 8px 10px; font: 13px/1.45 ui-monospace, Consolas, monospace; color: inherit; background: var(--bg); border: 1px solid var(--line); border-radius: 6px; resize: vertical; }
        .panel + .card { margin-top: 0; }
        main > .hint { margin-bottom: 16px; }
        .card + .guide { margin-top: 16px; }
        .guide h3 { margin: 20px 0 4px; font-size: 1rem; }
        .guide pre { margin: 8px 0; padding: 10px 12px; overflow-x: auto; font-size: 13px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px; user-select: all; }
        .guide code { overflow-wrap: anywhere; }
        .confirm { margin-top: 6px; }
        .confirm summary { width: fit-content; cursor: pointer; color: var(--accent); }
        .confirm form { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-top: 8px; }
        button.danger { background: #b62324; }
        .card + .clone { margin-top: 16px; }
        .clone summary { padding: 10px 16px; font-weight: 600; cursor: pointer; }
        .clone[open] summary { border-bottom: 1px solid var(--line); }
        .clone .guide h3:first-of-type { margin-top: 8px; }
        .clone pre { white-space: pre-wrap; overflow-wrap: anywhere; }

        /* repository browser */
        a { color: var(--accent); text-decoration: none; }
        a:hover { text-decoration: underline; }
        a.quiet { color: inherit; }
        .muted { opacity: .7; font-size: .9rem; }
        .mono, .code, pre { font-family: ui-monospace, Consolas, monospace; }
        .wrap { overflow-wrap: anywhere; }
        .nowrap { white-space: nowrap; }
        .crumbs { margin: 0 0 8px; overflow-wrap: anywhere; }
        .tabs { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 16px; border-bottom: 1px solid var(--line); }
        .tabs a { padding: 8px 12px; color: inherit; border-bottom: 2px solid transparent; }
        .tabs a.active { border-color: var(--accent); font-weight: 600; }
        .picker { align-items: center; margin-bottom: 16px; }
        .picker label { margin: 0; }
        select { max-width: 100%; padding: 8px 10px; font: inherit; color: inherit; background: var(--card); border: 1px solid var(--line); border-radius: 6px; }
        .panel { margin-bottom: 16px; background: var(--card); border: 1px solid var(--line); border-radius: 8px; overflow: hidden; }
        .panel-head { display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; padding: 10px 16px; border-bottom: 1px solid var(--line); overflow-wrap: anywhere; }
        .pad { padding: 12px 16px; margin: 0; }
        .scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 8px 16px; text-align: left; vertical-align: top; border-top: 1px solid var(--line); }
        th { border-top: 0; font-size: .85rem; }
        .name { min-width: 180px; }
        .code { font-size: 13px; line-height: 1.45; tab-size: 4; }
        .code td { padding: 0 12px; border: 0; }
        .code .num { width: 1%; text-align: right; user-select: none; border-right: 1px solid var(--line); }
        .code .num a { color: inherit; opacity: .55; }
        .code .line { white-space: pre; }
        .code tr:target { background: rgba(210, 153, 34, .25); }
        .diff .add { background: rgba(46, 160, 67, .2); }
        .diff .remove { background: rgba(248, 81, 73, .2); }
        .diff .hunk { background: rgba(56, 139, 253, .15); }
        .diff .note { opacity: .65; }
        pre.readme, pre.message { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; font-size: 13px; }
        pre.readme { padding: 16px; }
        pre.message { margin-bottom: 12px; }
        .commits { margin: 0; padding: 0; list-style: none; }
        .commits li { padding: 10px 16px; border-top: 1px solid var(--line); }
        .commits li:first-child { border-top: 0; }
        .subject { font-weight: 600; overflow-wrap: anywhere; }
        .badge { display: inline-block; padding: 0 8px; font-size: .75rem; border: 1px solid var(--line); border-radius: 999px; }
        .pager { display: flex; gap: 16px; justify-content: center; }
    </style>
</head>
