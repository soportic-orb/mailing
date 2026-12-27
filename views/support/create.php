<?php
use Mailing\Services\Support;
?>
<a class="crumb" href="/suport">← Suport</a>
<div class="page-head"><div><h1 class="page-title">Tiquet nou</h1><p class="page-sub">Per a una consulta que ha arribat per telèfon, per correu o per un altre canal. No s'envia cap correu de confirmació.</p></div></div>
<form method="post" action="/suport" enctype="multipart/form-data" class="card" style="max-width:760px"><div class="card-body">
    <?= csrf_field() ?>
    <label class="field"><span>Plataforma (projecte)</span><select class="input" name="project_id" required><?php foreach ($projects as $pid => $p): ?><option value="<?= (int) $pid ?>" <?= (int) old('project_id', $current) === (int) $pid ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></label>
    <div class="row">
        <label class="field"><span>Correu de la persona</span><input class="input" type="email" name="email" required maxlength="190" value="<?= e(old('email')) ?>"></label>
        <label class="field"><span>Nom</span><input class="input" name="name" maxlength="150" value="<?= e(old('name')) ?>"></label>
    </div>
    <div class="row three">
        <label class="field"><span>Idioma</span><select class="input" name="language"><?php foreach (Support::languages() as $k => $v): ?><option value="<?= e($k) ?>" <?= old('language', 'ca') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Categoria</span><select class="input" name="category"><option value="">— Sense categoria —</option><?php foreach (Support::DEFAULT_CATEGORIES as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Prioritat</span><select class="input" name="priority"><?php foreach (Support::PRIORITIES as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
    </div>
    <label class="field"><span>Assumpte</span><input class="input" name="subject" required maxlength="190" value="<?= e(old('subject')) ?>"></label>
    <label class="field"><span>Consulta</span><textarea class="input" name="message" rows="7" required><?= e(old('message')) ?></textarea></label>
    <label class="field"><span>Adjunts (opcional)</span><input class="input" type="file" name="files[]" multiple accept="image/*,.pdf,.txt,.csv"></label>
    <button class="btn" type="submit">Crea el tiquet</button>
</div></form>
