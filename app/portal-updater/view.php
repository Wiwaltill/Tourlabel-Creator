<?php
namespace PortalSuiteUpdater;
if(!isset($state)){http_response_code(403);exit;}
$c=$state['config'];
$csrf='<input type="hidden" name="'.escape($c['csrf_name']).'" value="'.escape($c['csrf']).'">';
?>
<section data-suite-updater class="container px-0">
<h1 class="h3 mb-3">Updates</h1>
<p class="text-body-secondary">Stabile GitHub-Releases für <?= escape($c['name']) ?> prüfen und installieren. Konfiguration, Konten und Nutzdaten bleiben erhalten.</p>
<?php if($state['error']):?><div class="alert alert-danger" data-suite-message="danger" role="alert"><?= escape($state['error']) ?></div><?php endif ?>
<?php if($state['message']):?><div class="alert alert-success" data-suite-message="success" role="status"><?= escape($state['message']) ?></div><?php endif ?>
<?php if($state['pending']):?><div class="alert alert-warning" role="alert">Ein Update wurde unterbrochen. Bitte zuerst den vorherigen Programmcode wiederherstellen.</div><?php endif ?>
<div class="card shadow-sm mb-4"><div class="card-body p-4">
<div class="d-flex flex-wrap justify-content-between gap-3 mb-3"><div><div class="small text-body-secondary">Installierte Version</div><strong><?= escape($state['current']) ?></strong></div><div><div class="small text-body-secondary">Zuletzt geprüftes Release</div><strong><?= escape($state['release']['version']??'Noch nicht geprüft') ?></strong></div></div>
<?php if(isset($state['release']['checked_at'])):?><p class="small text-body-secondary">Geprüft: <?= escape($state['release']['checked_at']) ?></p><?php endif ?>
<div class="d-flex flex-wrap gap-2">
<form method="post" action="<?= escape($c['url']) ?>"><?= $csrf ?><button class="btn btn-outline-primary" name="suite_action" value="check" <?= !$state['ready']?'disabled':'' ?>>Auf Updates prüfen</button></form>
<?php if($state['available']&&!$state['pending']):?>
<form method="post" action="<?= escape($c['url']) ?>" data-suite-confirm="Update installieren? Der ersetzte Programmcode wird vorher gesichert. Eigene Änderungen an Programmdateien können überschrieben werden. Datenbanken, Konfigurationen und Uploads bleiben erhalten."><?= $csrf ?><input type="hidden" name="confirmed" value="0"><input type="hidden" name="tag" value="<?= escape($state['release']['tag']) ?>"><input type="hidden" name="sha" value="<?= escape($state['release']['sha']) ?>"><button class="btn btn-primary" name="suite_action" value="install">Release <?= escape($state['release']['version']) ?> installieren</button></form>
<?php elseif($state['release']&&!$state['pending']):?><span class="align-self-center text-body-secondary">Kein neueres Release verfügbar.</span><?php endif ?>
</div>
<p class="small mt-3 mb-0">Updates benötigen PHP 8.2+, ZipArchive und Schreibrechte für die Programmdateien. Ein Push auf main allein ist kein Release. Datenbankänderungen werden nicht automatisch zurückgesetzt.</p>
<a class="d-inline-block mt-2" href="https://github.com/<?= escape($c['repository']) ?>/releases" target="_blank" rel="noopener noreferrer">Releases auf GitHub</a>
<?php if(!empty($state['release']['notes'])):?><details class="mt-3"><summary>Release-Hinweise</summary><pre class="text-wrap mt-2"><?= escape($state['release']['notes']) ?></pre></details><?php endif ?>
</div></div>
<h2 class="h5">Code-Backups und Wiederherstellung</h2>
<p class="text-body-secondary">Eine Wiederherstellung setzt nur Programmdateien zurück. Sichere Datenbanken und Nutzdaten zusätzlich mit dem Backup-Verfahren deiner Installation.</p>
<?php foreach($state['backups'] as $backup):$name=basename($backup);?>
<div class="card mb-2"><div class="card-body d-flex flex-wrap align-items-center gap-2"><span class="me-auto small"><?= escape($name) ?></span>
<form method="post" action="<?= escape($c['url']) ?>" data-suite-download><?= $csrf ?><input type="hidden" name="backup" value="<?= escape($name) ?>"><button class="btn btn-sm btn-outline-secondary" name="suite_action" value="download">Herunterladen</button></form>
<?php if($name===$state['recovery']):?><form method="post" action="<?= escape($c['url']) ?>" data-suite-confirm="Vorherigen Programmcode wiederherstellen? Nutzdaten und Datenbanken bleiben unverändert."><?= $csrf ?><input type="hidden" name="confirmed" value="0"><input type="hidden" name="backup" value="<?= escape($name) ?>"><button class="btn btn-sm btn-outline-danger" name="suite_action" value="restore">Vorherigen Code wiederherstellen</button></form><?php endif ?>
</div></div>
<?php endforeach ?>
<?php if(!$state['backups']):?><p class="text-body-secondary">Noch keine Code-Backups vorhanden.</p><?php endif ?>
</section>
