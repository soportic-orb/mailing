<?php
/** @var array{html: string, toc: array<int, array{id: string, text: string}>} $doc */
$md = url($mdPath ?? 'integration.md');
$home = url($htmlPath ?? 'integration');
$pageTitle = $pageTitle ?? 'Mailing integration guide';
$pageDesc = $pageDesc ?? 'How a platform integrates with Soportic Connecta (mailing): API key, contacts, lists, events for automations, consent rules, embedded signup forms and code. Written for developers and AI coding agents.';
$other = ($htmlPath ?? 'integration') === 'integration' ? ['integration/support', 'Support integration guide →'] : ['integration', 'Mailing integration guide →'];
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e($pageDesc) ?>">
<link rel="alternate" type="text/markdown" href="<?= e($md) ?>" title="Markdown version for AI agents">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<style>
:root { --accent: #ac1966; --bg: #f4f5f7; --surface: #fff; --text: #1f2430; --muted: #6b7280; --border: #e5e7eb; --code-bg: #f6f7f9; --note: #fbeef5; color-scheme: light; }
@media (prefers-color-scheme: dark) {
  :root { --accent: #f07ab3; --bg: #14161b; --surface: #1c1f26; --text: #e6e8ec; --muted: #9aa1ad; --border: #2c313b; --code-bg: #12141a; --note: #2a1c25; color-scheme: dark; }
}
* { box-sizing: border-box; }
html { scroll-padding-top: 16px; }
body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
a { color: var(--accent); }
.wrap { max-width: 1180px; margin: 0 auto; padding: 24px 16px 64px; display: grid; grid-template-columns: 250px minmax(0, 1fr); gap: 32px; align-items: start; }
nav { position: sticky; top: 16px; font-size: 14px; }
nav .brand { display: flex; align-items: center; gap: 10px; font-weight: 700; margin-bottom: 16px; color: var(--text); text-decoration: none; }
nav .brand img { width: 28px; height: 28px; }
nav ol { list-style: none; margin: 0; padding: 0; }
nav li a { display: block; padding: 5px 10px; border-radius: 8px; color: var(--muted); text-decoration: none; }
nav li a:hover { background: var(--surface); color: var(--text); }
nav .other { margin: 16px 0 0; padding: 0 10px; font-weight: 600; }
main { background: var(--surface); border: 1px solid var(--border); border-radius: 14px; padding: 32px 40px; min-width: 0; }
.agent { background: var(--note); border-radius: 10px; padding: 12px 16px; font-size: 14px; margin-bottom: 24px; }
h1 { font-size: 32px; line-height: 1.2; margin: 0 0 12px; }
h2 { font-size: 22px; margin: 40px 0 12px; padding-top: 16px; border-top: 1px solid var(--border); }
h3 { font-size: 17px; margin: 28px 0 8px; }
h3 code { font-size: 15px; }
.anchor { opacity: 0; text-decoration: none; margin-left: 4px; font-weight: 400; }
h2:hover .anchor, h3:hover .anchor { opacity: .6; }
code { font: 14px/1.5 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; background: var(--code-bg); padding: 1px 5px; border-radius: 5px; overflow-wrap: anywhere; }
pre { position: relative; background: var(--code-bg); border: 1px solid var(--border); border-radius: 10px; padding: 14px 16px; overflow-x: auto; }
pre code { background: none; padding: 0; overflow-wrap: normal; white-space: pre; }
pre button { position: absolute; top: 8px; right: 8px; font: 12px system-ui, sans-serif; padding: 4px 10px; border-radius: 6px; border: 1px solid var(--border); background: var(--surface); color: var(--muted); cursor: pointer; }
.table { overflow-x: auto; margin: 12px 0; }
table { border-collapse: collapse; width: 100%; font-size: 14px; }
th, td { text-align: left; vertical-align: top; padding: 8px 10px; border-bottom: 1px solid var(--border); }
th { color: var(--muted); font-weight: 600; }
li { margin: 4px 0; }
li.task { list-style: none; margin-left: -22px; }
footer { margin-top: 40px; font-size: 13px; color: var(--muted); }
@media (max-width: 860px) {
  .wrap { display: block; padding-top: 16px; }
  nav { position: static; margin-bottom: 16px; }
  nav ol { display: none; }
  main { padding: 20px 16px; border-radius: 12px; }
  h1 { font-size: 26px; }
}
</style>
</head>
<body>
<div class="wrap">
<nav aria-label="Contents">
  <a class="brand" href="<?= e($home) ?>"><img src="/icons/icon-192.png" alt="">Soportic Connecta</a>
  <ol><?php foreach ($doc['toc'] as $t): ?><li><a href="#<?= e($t['id']) ?>"><?= e($t['text']) ?></a></li><?php endforeach; ?></ol>
  <p class="other"><a href="<?= e(url($other[0])) ?>"><?= e($other[1]) ?></a></p>
</nav>
<main>
  <p class="agent"><strong>AI agents:</strong> the same guide as plain Markdown is at <a href="<?= e($md) ?>"><?= e($md) ?></a>. Fetch that one and read it whole before writing integration code.</p>
  <?= $doc['html'] ?>
  <footer>Soportic Connecta · This guide follows the API of the installed version (<?= e(trim((string) @file_get_contents(BASE_PATH . '/version.txt'))) ?>).</footer>
</main>
</div>
<script>
document.querySelectorAll('pre').forEach(function (pre) {
  if (!navigator.clipboard) return;
  var b = document.createElement('button');
  b.type = 'button'; b.textContent = 'Copy';
  b.addEventListener('click', function () {
    navigator.clipboard.writeText(pre.querySelector('code').textContent).then(function () { b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy'; }, 1500); });
  });
  pre.appendChild(b);
});
</script>
</body>
</html>
