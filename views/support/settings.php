<?php
use Mailing\Core\Auth;
use Mailing\Services\Support;
$cats = '';
foreach ($s['categories'] as $k => $v) {
    $cats .= $k . ' = ' . $v . "\n";
}
?>
<a class="crumb" href="/suport">← Suport</a>
<div class="page-head"><div><h1 class="page-title">Configuració del suport</h1><p class="page-sub">De <b><?= e($project['name']) ?></b>. Cada projecte (plataforma) té la seva; canvia de projecte a dalt per configurar-ne un altre.</p></div></div>
<div class="grid side">
<form method="post" action="/suport/configuracio" class="card"><div class="card-body">
    <?= csrf_field() ?>
    <h2 style="margin-top:0">Correus a la persona</h2>
    <label class="field"><span>Remitent</span><select class="input" name="sender_id"><option value="">— El remitent per defecte del projecte —</option><?php foreach ($senders as $sd): ?><option value="<?= (int) $sd['id'] ?>" <?= (int) $s['sender_id'] === (int) $sd['id'] ? 'selected' : '' ?>><?= e($sd['name'] ? $sd['name'] . ' <' . $sd['email'] . '>' : $sd['email']) ?></option><?php endforeach; ?></select>
        <small>Els correus surten per Mailjet amb aquest remitent (i la seva adreça de resposta, si en té).</small></label>
    <input type="hidden" name="ack" value="0"><label class="check"><input type="checkbox" name="ack" value="1" <?= $s['ack'] ? 'checked' : '' ?>> <span>Confirma la recepció de cada tiquet nou</span></label>
    <input type="hidden" name="email_replies" value="0"><label class="check"><input type="checkbox" name="email_replies" value="1" <?= $s['email_replies'] ? 'checked' : '' ?>> <span>Envia per correu les respostes de l'equip <small class="muted">(desmarca-ho, i també la confirmació, si la plataforma ja té suport propi i avisa l'usuari ella mateixa: l'usuari no ha de notar cap canvi)</small></span></label>
    <label class="field"><span>Signatura</span><textarea class="input" name="signature" rows="2" maxlength="500" placeholder="Equip de suport de <?= e($project['name']) ?>"><?= e($s['signature']) ?></textarea></label>

    <h2>Equip</h2>
    <label class="field"><span>Avisa també per correu (opcional)</span><input class="input" name="notify_emails" value="<?= e($s['notify_emails']) ?>" placeholder="suport@exemple.cat, altra@exemple.cat">
        <small>Els editors del projecte ja reben l'avís a la campaneta i al mòbil (si l'han activat al seu perfil).</small></label>
    <label class="field"><span>Tanca els tiquets resolts al cap de (dies, 0 = mai)</span><input class="input" type="number" name="auto_close_days" min="0" max="90" value="<?= (int) $s['auto_close_days'] ?>" style="max-width:120px"></label>

    <h2>Categories</h2>
    <label class="field"><span>Una per línia: <code>clau = Nom</code></span><textarea class="input code" name="categories" rows="6"><?= e($cats) ?></textarea>
        <small>La plataforma envia la clau al camp <code>category</code> (i la llista surt a <code>GET /api/v1/support/categories</code>).</small></label>
    <?php if (Auth::canEdit()): ?><button class="btn" type="submit">Desa</button><?php endif; ?>
</div></form>

<div>
    <div class="card"><div class="card-head">Plataformes connectades</div>
    <?php $sup = array_filter($connectors, static fn ($c) => in_array('support', Support::scopes($c), true)); ?>
    <?php if ($sup): ?><ul class="list"><?php foreach ($sup as $c): ?>
        <li><div class="main"><a href="/sincronitzacio/<?= (int) $c['id'] ?>"><?= e($c['name']) ?></a><div class="sub">Clau <code><?= e($c['token_hint']) ?>…</code><?= $c['webhook_url'] ? ' · webhook' : '' ?><?= $c['active'] ? '' : ' · <b>desactivada</b>' ?></div></div></li>
    <?php endforeach; ?></ul>
    <?php else: ?><div class="card-body small">Encara cap clau d'API d'aquest projecte té permís de suport.</div><?php endif; ?>
    <div class="card-body small" style="border-top:1px solid var(--border)">
        <?php if (Auth::canEdit()): ?><p style="margin-top:0"><a class="btn sm" href="/sincronitzacio/nou?tipus=api&amp;suport=1">+ Clau d'API</a> (marca <b>Suport</b>) o edita'n una que ja tinguis.</p><?php endif; ?>
        <p style="margin-bottom:0">Guia per a qui programa la plataforma (o per a Claude Code): <a href="<?= e(url('integration/support')) ?>" target="_blank" rel="noopener"><?= e(url('integration/support')) ?></a></p>
    </div></div>
</div>
</div>
