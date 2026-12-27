<?php
use Mailing\Core\Auth;
use Mailing\Services\Support;
$q = static fn (array $over): string => '?' . http_build_query(array_filter(array_merge($f, $over, ['pagina' => null]), static fn ($v) => $v !== '' && $v !== 0 && $v !== null));
?>
<div class="page-head">
    <div><h1 class="page-title">Suport</h1><p class="page-sub">Safata única dels tiquets de totes les plataformes connectades.</p></div>
    <div class="btns">
        <a class="btn secondary" href="/suport/configuracio">Configuració</a>
        <?php if (Auth::canEdit()): ?><a class="btn" href="/suport/nou">+ Tiquet</a><?php endif; ?>
    </div>
</div>
<?php if (!$connected && !$page['total'] && $f['vista'] === 'pendents'): ?>
<div class="card"><div class="card-body support-start">
    <h2 style="margin-top:0">Connecta la primera plataforma</h2>
    <ol>
        <li>Tria el projecte de la plataforma (a dalt) i ves a <a href="/sincronitzacio/nou?tipus=api&amp;suport=1">Sincronització › + API</a>.</li>
        <li>Marca <b>Suport</b> a «Què pot fer aquesta clau» i copia la clau <code>mlg_…</code>.</li>
        <li>Dona la clau i la guia <a href="<?= e(url('integration/support')) ?>" target="_blank" rel="noopener"><?= e(url('integration/support')) ?></a> a qui programa la plataforma (o a Claude Code).</li>
    </ol>
    <p class="small muted" style="margin-bottom:0">Els usuaris continuen fent servir el suport de la seva app com sempre (no hi canvia res); la plataforma reenvia els tiquets aquí i rep les respostes que hi escrius.</p>
</div></div>
<?php endif; ?>
<div class="support-layout">
<aside class="card support-side">
    <nav class="support-views">
        <?php foreach ($views as $k => $v): ?><a href="<?= e($q(['vista' => $k])) ?>"<?= $f['vista'] === $k ? ' class="active"' : '' ?>><?= e($v) ?></a><?php endforeach; ?>
    </nav>
    <?php if (count($projects) > 1 || $counts): ?>
    <p class="support-side-h">Plataformes</p>
    <nav class="support-views">
        <a href="<?= e($q(['projecte' => 0])) ?>"<?= !$f['projecte'] ? ' class="active"' : '' ?>>Totes</a>
        <?php foreach ($projects as $pid => $pr): $n = $counts[$pid] ?? null; ?>
            <a href="<?= e($q(['projecte' => $pid])) ?>"<?= $f['projecte'] === $pid ? ' class="active"' : '' ?>><span class="dot" style="background:<?= e($pr['color']) ?>"></span><?= e($pr['name']) ?><?php if ($n): ?><em class="<?= $n['unread'] ? 'hot' : '' ?>" title="<?= $n['n'] ?> pendents<?= $n['unread'] ? ', ' . $n['unread'] . ' sense llegir' : '' ?>"><?= $n['n'] ?></em><?php endif; ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
</aside>
<div class="card support-main">
    <form class="toolbar" method="get">
        <input type="hidden" name="vista" value="<?= e($f['vista']) ?>"><?php if ($f['projecte']): ?><input type="hidden" name="projecte" value="<?= (int) $f['projecte'] ?>"><?php endif; ?>
        <input class="input grow" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Referència, assumpte, nom o correu">
        <select class="input" name="estat" onchange="this.form.submit()"><option value="">Tots els estats</option><?php foreach (Support::STATUSES as $k => $v): ?><option value="<?= e($k) ?>" <?= $f['estat'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
        <select class="input" name="prioritat" onchange="this.form.submit()"><option value="">Qualsevol prioritat</option><?php foreach (Support::PRIORITIES as $k => $v): ?><option value="<?= e($k) ?>" <?= $f['prioritat'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
        <button class="btn secondary" type="submit">Cerca</button>
    </form>
    <?php if ($page['rows']): ?>
    <ul class="tickets">
    <?php foreach ($page['rows'] as $t): $pr = $projects[(int) $t['project_id']] ?? null; $unread = Support::unreadByAgent($t); ?>
        <li class="<?= $unread ? 'unread' : '' ?>">
            <a href="/suport/<?= (int) $t['id'] ?>">
                <span class="tk-top">
                    <span class="tk-ref"><?= e(Support::reference($t)) ?></span>
                    <?php if ($pr): ?><span class="tk-proj"><span class="dot" style="background:<?= e($pr['color']) ?>"></span><?= e($pr['name']) ?></span><?php endif; ?>
                    <span class="pill st-<?= e($t['status']) ?>"><?= e(Support::STATUSES[$t['status']] ?? $t['status']) ?></span>
                    <?php if ($t['priority'] !== 'normal'): ?><span class="pill <?= $t['priority'] === 'urgent' ? 'err' : 'warn' ?>"><?= e(Support::PRIORITIES[$t['priority']]) ?></span><?php endif; ?>
                    <span class="tk-when" title="<?= e(fmt_dt($t['last_reply_at'])) ?>"><?= e(ago($t['last_reply_at'])) ?></span>
                </span>
                <span class="tk-subject"><?php if ($unread): ?><i class="tk-dot" aria-label="sense llegir"></i><?php endif; ?><?= e($t['subject']) ?></span>
                <span class="tk-sub"><b><?= e($t['requester_name'] ?: $t['requester_email']) ?></b><?= $t['requester_name'] ? ' · ' . e($t['requester_email']) : '' ?> — <?= e(mb_strimwidth(preg_replace('/\s+/', ' ', (string) $t['last_body']) ?? '', 0, 140, '…')) ?></span>
                <span class="tk-meta"><?= $t['last_reply_by'] === 'agent' ? 'Última resposta de l\'equip' : 'Esperant l\'equip' ?><?= $t['assignee'] ? ' · ' . e($t['assignee']) : ' · sense assignar' ?></span>
            </a>
        </li>
    <?php endforeach; ?>
    </ul>
    <?php include __DIR__ . '/../partials/pager.php'; ?>
    <?php else: ?>
    <div class="empty"><b><?= $f['vista'] === 'pendents' && $f['q'] === '' ? 'Cap tiquet pendent' : 'Cap tiquet' ?></b><?= $f['vista'] === 'pendents' ? 'Quan una plataforma enviï una consulta, la veuràs aquí.' : 'Prova amb uns altres filtres.' ?></div>
    <?php endif; ?>
</div>
</div>
