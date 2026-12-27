<?php
use Mailing\Core\Auth;
use Mailing\Services\Support;
$edit = Auth::canEdit();
$langs = Support::languages();
$closed = in_array($t['status'], ['resolved', 'closed'], true);
?>
<a class="crumb" href="/suport">← Suport</a>
<div class="page-head">
    <div><h1 class="page-title"><?= e($t['subject']) ?></h1>
        <p class="page-sub"><?= e(Support::reference($t)) ?> · <span class="dot" style="background:<?= e($project['color'] ?? '#999') ?>"></span> <?= e($project['name'] ?? '') ?> · obert <?= e(ago($t['created_at'])) ?>
            <span class="pill st-<?= e($t['status']) ?>"><?= e(Support::STATUSES[$t['status']]) ?></span><?php if ($t['priority'] !== 'normal'): ?> <span class="pill <?= $t['priority'] === 'urgent' ? 'err' : 'warn' ?>"><?= e(Support::PRIORITIES[$t['priority']]) ?></span><?php endif; ?></p></div>
    <?php if ($edit): ?><div class="btns">
        <form method="post" action="/suport/<?= (int) $t['id'] ?>"><?= csrf_field() ?><input type="hidden" name="unread" value="1"><button class="btn secondary">Marca com a no llegit</button></form>
        <?php if (!$closed): ?><form method="post" action="/suport/<?= (int) $t['id'] ?>"><?= csrf_field() ?><input type="hidden" name="status" value="resolved"><button class="btn secondary">Resolt</button></form><?php endif; ?>
    </div><?php endif; ?>
</div>
<div class="grid side support-ticket">
<div>
    <div class="thread">
    <?php foreach ($messages as $m): $mine = $m['author'] === 'agent'; ?>
        <?php if ($m['author'] === 'system'): ?>
            <div class="msg-sys"><?= e($m['body']) ?> · <?= e(fmt_short($m['created_at'])) ?></div>
        <?php else: ?>
        <article class="msg <?= $mine ? 'agent' : 'req' ?><?= $m['internal'] ? ' internal' : '' ?>">
            <header><b><?= e($m['author_name'] ?: ($mine ? 'Equip' : $t['requester_email'])) ?></b>
                <?php if ($m['internal']): ?><span class="pill warn">Nota interna</span><?php endif; ?>
                <span class="muted" title="<?= e(fmt_dt($m['created_at'])) ?>"><?= e(fmt_short($m['created_at'])) ?><?= !$mine && $m['via'] !== 'api' ? ' · ' . e($m['via'] === 'page' ? 'des de la pàgina pública' : 'introduït per l\'equip') : '' ?></span></header>
            <div class="msg-body"><?= nl2br(e($m['body'])) ?></div>
            <?php if ($m['files']): ?><div class="msg-files"><?php foreach ($m['files'] as $fl): ?>
                <a href="/suport/<?= (int) $t['id'] ?>/adjunt/<?= e($fl['uuid']) ?>" target="_blank" rel="noopener"><?php if (str_starts_with($fl['mime'], 'image/')): ?><img src="/suport/<?= (int) $t['id'] ?>/adjunt/<?= e($fl['uuid']) ?>" alt="" loading="lazy"><?php endif; ?><span><?= e($fl['name']) ?> · <?= e(fmt_mb((int) $fl['bytes'])) ?></span></a>
            <?php endforeach; ?></div><?php endif; ?>
        </article>
        <?php endif; ?>
    <?php endforeach; ?>
    </div>

    <?php if ($edit): ?>
    <form method="post" action="/suport/<?= (int) $t['id'] ?>/respon" enctype="multipart/form-data" class="card reply-box" data-reply>
        <?= csrf_field() ?>
        <div class="reply-tabs" role="tablist">
            <label><input type="radio" name="internal" value="0" checked> Resposta a <?= e($t['requester_name'] ?: $t['requester_email']) ?></label>
            <label><input type="radio" name="internal" value="1"> Nota interna</label>
        </div>
        <div class="card-body">
            <textarea class="input" name="body" rows="6" required maxlength="<?= Support::MAX_BODY ?>" placeholder="Escriu la resposta… (la persona la rebrà<?= $settings['email_replies'] ? ' per correu i' : '' ?> a la plataforma)"></textarea>
            <p class="small muted reply-note" data-internal-note hidden>Les notes internes només les veu l'equip: no arriben mai a la persona ni a la plataforma.</p>
            <div class="row" style="align-items:end">
                <label class="field"><span>Adjunts (opcional, fins a <?= Support::MAX_FILES ?> de <?= e(fmt_mb(Support::MAX_BYTES)) ?>)</span><input class="input" type="file" name="files[]" multiple accept="image/*,.pdf,.txt,.csv"></label>
                <label class="field"><span>Després, l'estat passa a</span><select class="input" name="status">
                    <option value="">— Esperant resposta (per defecte) —</option>
                    <?php foreach (Support::STATUSES as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?>
                </select></label>
            </div>
            <div class="btns"><button class="btn" type="submit" data-busy="Enviant…">Envia</button></div>
        </div>
    </form>
    <?php endif; ?>
</div>

<div>
    <div class="card"><div class="card-head">Persona</div><div class="card-body small" style="line-height:1.6">
        <b><?= e($t['requester_name'] ?: '—') ?></b><br>
        <a href="mailto:<?= e($t['requester_email']) ?>"><?= e($t['requester_email']) ?></a><br>
        <?php if ($t['external_user_id']): ?>Id a la plataforma: <code><?= e($t['external_user_id']) ?></code><br><?php endif; ?>
        Idioma: <?= e($langs[$t['language']] ?? $t['language']) ?><br>
        Origen: <?= $connector ? e($connector['name']) . ' (API)' : ($t['source'] === 'manual' ? 'introduït per l\'equip' : e($t['source'])) ?>
        <p style="margin:8px 0 0"><a href="<?= e($publicUrl) ?>" target="_blank" rel="noopener">Pàgina pública del tiquet ↗</a><br><span class="muted">Qui té l'enllaç pot veure la conversa i respondre.</span></p>
    </div></div>

    <?php if ($edit): ?>
    <form method="post" action="/suport/<?= (int) $t['id'] ?>" class="card"><div class="card-head">Gestió</div><div class="card-body">
        <?= csrf_field() ?>
        <label class="field"><span>Estat</span><select class="input" name="status"><?php foreach (Support::STATUSES as $k => $v): ?><option value="<?= e($k) ?>" <?= $t['status'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Prioritat</span><select class="input" name="priority"><?php foreach (Support::PRIORITIES as $k => $v): ?><option value="<?= e($k) ?>" <?= $t['priority'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Categoria</span><select class="input" name="category"><option value="">— Sense categoria —</option><?php foreach ($settings['categories'] as $k => $v): ?><option value="<?= e($k) ?>" <?= $t['category'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Assignat a</span><select class="input" name="assigned_user_id"><option value="0">— Ningú —</option><?php foreach ($agents as $a): ?><option value="<?= (int) $a['id'] ?>" <?= (int) $t['assigned_user_id'] === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></label>
        <button class="btn secondary" type="submit">Desa</button>
    </div></form>
    <?php endif; ?>

    <?php if ($context): ?>
    <div class="card"><div class="card-head">Context de la plataforma</div><div class="card-body">
        <dl class="ctx"><?php foreach ($context as $k => $v): ?><dt><?= e((string) $k) ?></dt><dd><?= e($v === null ? '—' : (is_bool($v) ? ($v ? 'sí' : 'no') : (is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))) ?></dd><?php endforeach; ?></dl>
    </div></div>
    <?php endif; ?>

    <?php if ($others): ?>
    <div class="card"><div class="card-head">Altres tiquets d'aquesta persona</div><ul class="list"><?php foreach ($others as $o): ?>
        <li><div class="main"><a href="/suport/<?= (int) $o['id'] ?>"><?= e($o['subject']) ?></a><div class="sub"><?= e(Support::reference($o)) ?> · <?= e($o['project']) ?> · <?= e(Support::STATUSES[$o['status']] ?? $o['status']) ?> · <?= e(fmt_short($o['created_at'])) ?></div></div></li>
    <?php endforeach; ?></ul></div>
    <?php endif; ?>
</div>
</div>
