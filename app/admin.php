<?php
declare(strict_types=1);
require_once __DIR__.'/portal-pairing/Wizard.php';


function teamView(PDO $db, array $config, int $current): void {
    $members = $db->query('SELECT id,name,email,username,issuer,subject,role,active FROM users ORDER BY name COLLATE NOCASE')->fetchAll();
    $granted = setting($db, 'granted', []); ?>
    <h1 class="h3 mb-4">Team</h1>
    <div class="vstack gap-3 suite-team">
<section class="card card-body" id="portal-directory">
            <h2 class="h5">Konten (<?= count($members) ?>)</h2>
            <?php foreach ($members as $member):
                $sso = $member['issuer'] !== null;
                $grantedHere = $sso && $config && $config['issuer'] === $member['issuer'] && in_array($member['subject'], $granted, true); ?>
                <form method="post" class="border-top py-2 suite-account-row" data-suite-account-form><?php csrf('update_user') ?>
                    <input type="hidden" name="id" value="<?= $member['id'] ?>">
                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <div class="me-auto text-break">
                            <strong><?= esc($member['name']) ?></strong><?= $current === $member['id'] ? ' (Du)' : '' ?>
                            <div class="text-body-secondary small"><?= $sso ? 'SSO · ' : '' ?><?= esc($member['email'] ?? $member['username']) ?>
                                <?php if ($sso && !$grantedHere): ?><span class="badge text-bg-secondary">Ohne Portalfreigabe</span><?php endif ?>
                            </div>
                        </div>
                        <label><span class="visually-hidden">Rolle für <?= esc($member['name']) ?></span><select name="role" class="form-select"><?php options(ROLES, $member['role']) ?></select></label>
                        <label class="form-check mb-0"><input type="checkbox" class="form-check-input" name="active" <?= $member['active'] ? 'checked' : '' ?>> Aktiv</label>
                        <button class="btn btn-outline-secondary"><?= icon('check-lg') ?> Speichern</button>
                    </div>
                    <?php if (!$sso): ?>
                        <details class="mt-2"><summary class="small text-body-secondary">Passwort zurücksetzen</summary>
                            <label class="mt-2">Neues Passwort (mind. 12 Zeichen)<input type="password" class="form-control" name="password" minlength="12" maxlength="72" autocomplete="new-password"></label>
                        </details>
                    <?php endif ?>
                </form>
            <?php endforeach ?>
        </section>
        <section class="card card-body">
            <h2 class="h5 mb-3">Rollen</h2>
            <p class="mb-1"><strong>Admin</strong> verwaltet alle Cases, Freigaben, Konten und das System.</p>
            <p class="mb-1"><strong>Nutzer</strong> können alle aktiven Cases bearbeiten und das Archiv einsehen.</p>
            <p class="mb-0"><strong>Freelancer</strong> arbeiten mit eigenen und ausdrücklich freigegebenen Cases.</p>
            <?php if ($config): ?>
                <hr><p>Die Freigabe zur Anmeldung erteilst du im Produktionsportal. Neue Portal-Konten starten als Freelancer.</p>
                <?php if ($config['enabled']): ?>
                    <p class="small text-body-secondary">Die Liste aktualisiert sich automatisch. Während du Konten bearbeitest, bleiben deine Eingaben erhalten.</p>
                <?php endif ?>
                <form method="post"><?php csrf('sync') ?><button class="btn btn-outline-secondary"><?= icon('arrow-repeat') ?> Freigaben abgleichen</button></form>
            <?php endif ?>
        </section>

        <section class="card card-body"><h2 class="h5">Lokaler Zugang</h2><details>
            <summary class="h5 mb-0">Lokales Konto anlegen</summary>
            <form method="post" class="row g-3 mt-1"><?php csrf('add_user') ?>
                <label class="col-sm-6">Name<input class="form-control" required name="name" maxlength="120"></label>
                <label class="col-sm-6">E-Mail<input type="email" required name="email" maxlength="190" class="form-control" autocomplete="off"></label>
                <label class="col-sm-6">Passwort (mind. 12 Zeichen)<input type="password" name="password" class="form-control" autocomplete="new-password" required minlength="12" maxlength="72"></label>
                <label class="col-sm-6">Rolle<select name="role" class="form-select"><?php options(ROLES, 'freelancer') ?></select></label>
                <div><button class="btn btn-primary"><?= icon('person-plus') ?> Konto anlegen</button></div>
            </form>
        </details></section>

    </div>
<?php }

function imageField(string $key, string $label, bool $hasImage, bool $required = false): void { ?>
    <div>
        <?php if ($hasImage): ?>
            <img class="logo-preview bg-white rounded border p-1 mb-2" alt="<?= esc($label) ?>" src="<?= esc(imageUrl($key)) ?>">
        <?php endif ?>
        <label class="d-block"><?= esc($label) ?><input type="file" name="<?= $key ?>" class="form-control" accept="image/png,image/jpeg,image/webp" <?= $required ? 'required' : '' ?>></label>
        <?php if ($key !== 'avatar'): ?><div class="form-text" role="status" data-logo-status hidden></div><?php endif ?>
        <?php if ($hasImage): ?><label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_<?= $key ?>"> Bild entfernen</label><?php endif ?>
    </div>
<?php }

function logoUploadLimit(): int {
    $uploadLimit = ini_parse_quantity(ini_get('upload_max_filesize'));
    return $uploadLimit > 0 ? min($uploadLimit, IMAGE_MAX_BYTES) : IMAGE_MAX_BYTES;
}

function ownerProfileFields(?array $profile = null): void { ?>
    <?php if ($profile): ?>
        <input type="hidden" name="id" value="<?= $profile['id'] ?>">
        <input type="hidden" name="version" value="<?= $profile['version'] ?>">
    <?php endif ?>
    <label>Owner-Name<input class="form-control" name="name" required maxlength="120" placeholder="z. B. Muster Veranstaltungstechnik" value="<?= esc($profile['name'] ?? '') ?>"></label>
    <?php imageField('logo', $profile ? 'Logo ersetzen (optional)' : 'Kundenlogo', false, !$profile) ?>
    <div class="form-text mt-1">PNG, JPEG oder WebP. Große Logos werden automatisch verkleinert.</div>
<?php }

function ownerProfilesSection(PDO $db): void { ?>
    <section id="owner-profiles" class="card card-body">
        <h2 class="h5 mb-2"><?= icon('person-badge') ?> Owner-Profile</h2>
        <p>Hinterlege einen Namen und ein Logo pro Kunde. Alle angemeldeten Teammitglieder können die Profile beim Anlegen und Bearbeiten von Cases auswählen.</p>
        <details>
            <summary class="text-primary fw-semibold">Neues Owner-Profil</summary>
            <form method="post" enctype="multipart/form-data" class="vstack gap-2 mt-3" data-logo-limit="<?= logoUploadLimit() ?>">
                <?php csrf('save_owner_profile'); ownerProfileFields() ?>
                <button type="submit" class="btn btn-primary align-self-start"><?= icon('plus-lg') ?> Profil anlegen</button>
            </form>
        </details>
        <?php foreach (ownerProfiles($db, true) as $profile): $count = $profile['uses_count']; ?>
            <details class="border-top mt-3 pt-3">
                <summary class="text-break">
                    <img width="66" height="40" loading="lazy" class="object-fit-contain bg-white border rounded p-1 mx-1" src="<?= esc($profile['logo']) ?>" alt="">
                    <strong><?= esc($profile['name']) ?></strong>
                    <span class="text-body-secondary small">· <?= $count ?> <?= $count === 1 ? 'Case' : 'Cases' ?></span>
                </summary>
                <form method="post" enctype="multipart/form-data" class="vstack gap-2 mt-3" data-logo-limit="<?= logoUploadLimit() ?>"
                    <?php if ($count): ?>data-confirm="Name und Logo für alle verknüpften Cases einschließlich Archiv aktualisieren?"<?php endif ?>>
                    <?php csrf('save_owner_profile'); ownerProfileFields($profile) ?>
                    <?php if ($count): ?>
                        <div class="small text-body-secondary">Änderungen gelten auch für verknüpfte Cases im Archiv. Du kannst das Profil erst löschen, wenn es kein Case mehr verwendet.</div>
                    <?php endif ?>
                    <button type="submit" class="btn btn-primary align-self-start"><?= icon('floppy') ?> Profil speichern</button>
                </form>
                <?php if (!$count): ?>
                    <form method="post" class="mt-2" data-confirm="Owner-Profil „<?= esc($profile['name']) ?>“ einschließlich Logo löschen?">
                        <?php csrf('delete_owner_profile') ?>
                        <input type="hidden" name="id" value="<?= $profile['id'] ?>">
                        <input type="hidden" name="version" value="<?= $profile['version'] ?>">
                        <button class="btn btn-outline-danger btn-sm"><?= icon('trash3') ?> Profil löschen</button>
                    </form>
                <?php endif ?>
            </details>
        <?php endforeach ?>
    </section>
<?php }

function systemView(PDO $db, array $brand, array $config): void {
    $central = !empty($config['use_brand']); ?>
    <div class="d-flex justify-content-end mb-3"><a class="btn btn-outline-primary" href="index.php?page=updates"><?= icon('arrow-repeat') ?> Updates öffnen</a></div>
    <h1 class="h3 mb-4">System</h1>
    <div class="vstack gap-4">
        <section id="design" class="card card-body">
            <h2 class="h5 mb-3"><?= icon('palette') ?> Corporate Design</h2>
            <form method="post" enctype="multipart/form-data" class="vstack gap-3" data-logo-limit="<?= logoUploadLimit() ?>"><?php csrf('design') ?>
                <?php if ($central): ?>
                    <p class="mb-0">Firmenname, Logo, Farben und Darstellung kommen aus dem <a href="#portal">Produktionsportal</a>. Die lokalen Einstellungen bleiben gespeichert.</p>
                    <div class="brand-sample d-flex align-items-center gap-2 rounded px-3 py-2">
                        <?php if ($brand['logo']): ?><img class="brand-logo" src="<?= esc(imageUrl($brand['logo'])) ?>" alt="Portal-Logo"><?php endif ?>
                        <strong class="text-break"><?= esc($brand['company_name']) ?> · <?= APP_NAME ?></strong>
                    </div>
                <?php else: ?>
                    <p class="mb-0">Du kannst Firmenname, Logo, Farben und Darstellung auch <a href="#portal">aus dem SSO-Portal übernehmen</a>.</p>
                <?php endif ?>
                <fieldset <?= $central ? 'disabled' : '' ?> class="vstack gap-3">
                    <label>Firmenname<input class="form-control" required name="company_name" value="<?= esc($brand['company_name']) ?>" maxlength="120"></label>
                    <?php if (!$central) imageField('local', 'Firmenlogo', $brand['logo'] === 'local') ?>
                    <div class="d-flex flex-wrap gap-4">
                        <label>Hauptfarbe<input type="color" class="form-control form-control-color" name="primary_color" value="<?= esc($brand['primary_color']) ?>"></label>
                        <label>Headerfarbe<input type="color" class="form-control form-control-color" name="header_color" value="<?= esc($brand['header_color']) ?>"></label>
                        <label>Darstellung<select class="form-select" name="theme"><?php options(THEMES, $brand['theme']) ?></select></label>
                    </div>
                </fieldset>
                <hr class="my-1">
                <h3 class="h6 mb-0">Druckvorlage</h3>
                <p class="mb-0">Diese Vorgaben gelten für Labels ohne eigenes <a href="#owner-profiles">Owner-Profil</a>. Ohne Vorgaben verwenden sie den Firmennamen und das Firmenlogo.</p>
                <label>Owner auf dem Label<input class="form-control" name="print_owner" value="<?= esc(setting($db,'print_owner','')) ?>" placeholder="<?= esc($brand['company_name']) ?>" maxlength="120"></label>
                <?php imageField('print','Abweichendes Drucklogo', $brand['print_logo'] === 'print') ?>
                <div class="form-text">PNG, JPEG oder WebP. Große Logos verkleinert dein Browser vor dem Hochladen. Transparente Bereiche erscheinen auf dem Label weiß.</div>
                <button class="btn btn-primary align-self-start"><?= icon('floppy') ?> Design speichern</button>
            </form>
        </section>
        <?php ownerProfilesSection($db) ?>
        <section id="portal" class="card card-body">
            <h2 class="h5 mb-3"><?= icon('shield-lock') ?> Single Sign-on
                <?php if ($config): ?><span class="badge <?= $config['enabled'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $config['enabled'] ? 'Aktiv' : 'Verbunden' ?></span><?php endif ?>
            </h2>
            <?php PortalSuitePairing\Wizard::render(); ?>
            <p>Manuelle Einrichtung: Lege unter „System → Dienste koppeln“ im Produktionsportal einen Dienst an. Gib dort unter „Team“ die gewünschten Konten frei und übernimm anschließend die drei Kopplungswerte.</p>
            <?php if (!empty($config['enabled'])): ?>
                <p class="small text-body-secondary">
                    <?= !empty(setting($db, 'portal_notify')['registered'])
                        ? 'Automatischer Kontenabgleich aktiv. Das Portal hat die Adresse für Änderungsmeldungen bestätigt.'
                        : 'Die Konten werden beim Seitenaufruf abgeglichen. Die Bestätigung der Adresse für Änderungsmeldungen steht noch aus.' ?>
                </p>
            <?php endif ?>
            <div class="bg-body-tertiary rounded p-3 mb-3 text-break">
                <div class="small text-body-secondary">Startadresse</div>
                <div class="mb-2 user-select-all"><?= esc(setting($db, 'base')) ?>/</div>
                <div class="small text-body-secondary">Rücksprungadresse</div>
                <div class="user-select-all"><?= esc(setting($db, 'base')) ?>/portal-login</div>
            </div>
            <form method="post" class="vstack gap-3"><?php csrf('portal') ?>
                <label>Portal-Adresse<input type="url" required name="issuer" class="form-control" value="<?= esc($config['issuer'] ?? '') ?>" placeholder="https://portal.example.org/index.php"></label>
                <label>Dienst-ID<input name="client_id" class="form-control" required value="<?= esc($config['client_id'] ?? '') ?>" autocomplete="off" spellcheck="false"></label>
                <label>Kopplungsschlüssel<input type="password" name="key" class="form-control" autocomplete="new-password" <?= $config ? 'placeholder="Leer lassen, um den bisherigen Schlüssel zu behalten"' : 'required' ?>></label>
                <label class="form-check m-0"><input class="form-check-input" type="checkbox" name="enabled" <?= !$config || $config['enabled'] ? 'checked' : '' ?>> Anmeldung über das Produktionsportal aktivieren</label>
                <label class="form-check m-0"><input class="form-check-input" type="checkbox" name="use_brand" <?= !$config || $central ? 'checked' : '' ?>> Firmenname, Logo, Farben und Darstellung vom Portal übernehmen</label>
                <p class="form-text m-0">Die Rollen verwaltest du unter „Team“. Bei aktivierter Portalverbindung erfolgt die Anmeldung ausschließlich über das SSO.</p>
                <button class="btn btn-primary align-self-start"><?= icon('link-45deg') ?> Verbindung prüfen und speichern</button>
            </form>
            <?php if ($config): ?>
                <form method="post" class="mt-3" data-confirm="Kopplung entfernen und alle Portal-Sitzungen in dieser App beenden? Die Cases bleiben erhalten."><?php csrf('disconnect') ?>
                    <button class="btn btn-outline-danger">Kopplung entfernen</button>
                </form>
            <?php endif ?>
        </section>
        <section class="card card-body" id="import">
            <h2 class="h5">Cases importieren</h2>
            <p>Übernimm Cases und Positionen aus deinen bisherigen Tourlabel-PDFs. Du entscheidest vor dem Speichern, welche Cases hinzukommen.</p>
            <a href="index.php?page=import" class="btn btn-primary align-self-start"><?= icon('file-earmark-arrow-up') ?> PDF importieren</a>
        </section>
    </div>
<?php }

function profileView(array $user, array $config, PDO $db): void { ?>
<div class="suite-profile">
    <h1 class="h3 mb-4">Mein Profil</h1>
    <section class="card card-body">
        <div class="d-flex align-items-center gap-3 mb-3"><?php if($user['avatar']): ?><img class="avatar" width="64" height="64" src="<?= esc(imageUrl('avatar')) ?>" alt=""><?php else: ?><span class="avatar" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr($user['name'],0,1))) ?></span><?php endif ?><div><h2 class="h5"><?= esc($user['name']) ?></h2>
        <p><?= esc($user['email'] ?? $user['username']) ?> · <?= esc(ROLES[$user['role']]) ?></p>
        </div></div>
        <?php if ($user['issuer'] !== null): ?><p class="small text-body-secondary">Name, Profilbild und Passwort werden zentral im Produktionsportal verwaltet.</p>
            <a href="<?= esc($config['issuer']) ?>" class="btn btn-outline-primary align-self-start" target="_blank" rel="noopener noreferrer">Profil im Produktionsportal verwalten <?= icon('box-arrow-up-right') ?></a>
        <?php else: ?>
            <form method="post" enctype="multipart/form-data" class="vstack gap-3"><?php csrf('profile') ?>
                <label>Name<input class="form-control" name="name" maxlength="120" required value="<?= esc($user['name']) ?>"></label><label>Lokaler Benutzername (optional)<input class="form-control" name="local_username" maxlength="64" autocomplete="username" value="<?= esc(PortalLocalLogin\username($db, (int)$user['id'])) ?>"><span class="form-text">3–64 Zeichen (a–z, 0–9, Punkt, Bindestrich, Unterstrich). Die Anmeldung per E-Mail bleibt möglich.</span></label>
                <?php imageField('avatar', 'Profilbild', $user['avatar']) ?>
                <details>
                    <summary>Passwort ändern</summary>
                    <div class="vstack gap-3 mt-3">
                        <label>Aktuelles Passwort<input type="password" name="current" class="form-control" autocomplete="current-password"></label>
                        <label>Neues Passwort (mind. 12 Zeichen)<input type="password" name="password" class="form-control" autocomplete="new-password" minlength="12" maxlength="72"></label>
                        <label>Passwort wiederholen<input type="password" name="repeat" class="form-control" autocomplete="new-password"></label>
                    </div>
                </details>
                <button class="btn btn-primary align-self-start"><?= icon('floppy') ?> Profil speichern</button>
            </form>
        <?php endif ?>
    </section>
</div>
<?php }

function sharingView(PDO $db, array $case, array $grants): void {
    $recipients = query($db, "SELECT id,name,username FROM users WHERE active=1 AND role='freelancer' AND id<>? ORDER BY name", [$case['creator_id']])->fetchAll(); ?>
    <a href="index.php?case=<?= $case['id'] ?>" class="text-decoration-none"><?= icon('arrow-left') ?> Zurück zum Case</a>
    <h1 class="h3 my-4">Freigaben für „<?= esc($case['name']) ?>“</h1>
    <div class="card card-body" id="portal-directory">
        <p>Admins und Nutzer haben automatisch Zugriff. Für Freelancer kannst du Lesen und PDF-Export oder zusätzlich die Bearbeitung freigeben.</p>
        <?php if (!$recipients): ?>
            <p class="mb-0 text-body-secondary">Es gibt keine weiteren aktiven Freelancer.</p>
        <?php else: ?>
        <form method="post"><?php csrf('share') ?>
            <input type="hidden" name="id" value="<?= $case['id'] ?>">
            <input type="hidden" name="version" value="<?= $case['version'] ?>">
            <?php foreach ($recipients as $account): ?>
                <label class="row g-2 align-items-center border-top my-0 py-2">
                    <span class="col-sm-7 text-break"><?= esc($account['name']) ?><?= $account['username'] ? ' · ' . esc($account['username']) : '' ?></span>
                    <span class="col-sm-5"><select class="form-select" name="grants[<?= $account['id'] ?>]"><?php options([''=>'Kein Zugriff','view'=>'Lesen und exportieren','edit'=>'Bearbeiten'], $grants[$account['id']] ?? '') ?></select></span>
                </label>
            <?php endforeach ?>
            <button class="btn btn-primary mt-3"><?= icon('floppy') ?> Freigaben speichern</button>
        </form>
        <?php endif ?>
    </div>
<?php }
