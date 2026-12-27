<?php
use Mailing\Services\Support;
$l = $lang;
$tok = $t ? Support::publicToken($t) : '';
$messages = $t ? Support::messages($t, false) : [];
?><!DOCTYPE html>
<html lang="<?= e($l) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title) ?></title>
<?= favicon_tag() ?>
<link rel="stylesheet" href="/assets/app.css?v=<?= e(app_version()) ?>">
<style>:root { --accent: <?= e($accent) ?>; --accent-dark: color-mix(in srgb, <?= e($accent) ?> 82%, #000); --accent-soft: color-mix(in srgb, <?= e($accent) ?> 12%, #fff); }</style>
</head>
<body>
<div class="bare">
<div class="bare-card wide">
    <?php if ($logo): ?><img class="bare-logo" src="<?= e($logo) ?>" alt="<?= e($p['name'] ?? '') ?>"><?php elseif ($p): ?><p style="font-weight:800;font-size:18px;margin:0 0 16px"><?= e($p['name']) ?></p><?php endif; ?>
    <?= $html ?>
    <?php if ($t): ?>
    <p class="small muted" style="margin:0"><?= e(Support::reference($t)) ?> · <?= e(Support::t($l, 'status')) ?>: <b><?= e(Support::statusFor($l, (string) $t['status'])) ?></b></p>
    <h1 style="margin-top:4px"><?= e($t['subject']) ?></h1>
    <?php if (isset($_GET['enviat'])): ?><div class="alert ok"><?= e(Support::t($l, 'sent')) ?></div><?php endif; ?>
    <div class="thread">
    <?php foreach ($messages as $m): if ($m['author'] === 'system') { continue; } $agent = $m['author'] === 'agent'; ?>
        <article class="msg <?= $agent ? 'agent' : 'req' ?>">
            <header><b><?= e($agent ? ($m['author_name'] ?: ($p['name'] ?? '')) : Support::t($l, 'you')) ?></b> <span class="muted"><?= e(fmt_short($m['created_at'])) ?></span></header>
            <div class="msg-body"><?= nl2br(e($m['body'])) ?></div>
            <?php if ($m['files']): ?><div class="msg-files"><?php foreach ($m['files'] as $f): ?>
                <a href="/s/<?= e($tok) ?>/adjunt/<?= e($f['uuid']) ?>" target="_blank" rel="noopener"><span><?= e($f['name']) ?> · <?= e(fmt_mb((int) $f['bytes'])) ?></span></a>
            <?php endforeach; ?></div><?php endif; ?>
        </article>
    <?php endforeach; ?>
    </div>
    <form method="post" action="/s/<?= e($tok) ?>" enctype="multipart/form-data" id="fi">
        <?php if (in_array($t['status'], ['resolved', 'closed'], true)): ?><p class="small muted"><?= e(Support::t($l, 'closed_note')) ?></p><?php endif; ?>
        <label class="field"><span><?= e(Support::t($l, 'your_reply')) ?></span><textarea class="input" name="message" rows="5" required maxlength="<?= Support::MAX_BODY ?>"></textarea></label>
        <label class="field"><span><?= e(Support::t($l, 'files')) ?></span><input class="input" type="file" name="files[]" multiple accept="image/*,.pdf,.txt,.csv"></label>
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">
        <button class="btn" type="submit"><?= e(Support::t($l, 'send')) ?></button>
    </form>
    <?php endif; ?>
</div>
</div>
</body>
</html>
