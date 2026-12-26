<?php
declare(strict_types=1);
require_once __DIR__.'/local-login.php';

require_once __DIR__ . '/portal-sync.php';

function checkRole(string $role): string
{
    if (!isset(ROLES[$role])) {
        throw new DomainException('Bitte wähle eine Rolle.');
    }
    return $role;
}

function passwordForStorage(#[SensitiveParameter] string $password): string
{
    if (mb_strlen($password, 'UTF-8') < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new DomainException('Das Passwort muss mindestens 12 Zeichen und höchstens 72 Bytes lang sein.');
    }
    return password_hash($password, PASSWORD_DEFAULT);
}

function addLocalUser(PDO $db, string $name, string $email, #[SensitiveParameter] string $password, string $role): void
{
    if(!empty(setting($db,'portal',[])['enabled']))throw new DomainException('Lokale Konten können bei aktivem SSO nicht angelegt werden.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        throw new DomainException('Bitte gib eine gültige E-Mail-Adresse ein.');
    }
    $result = query($db, 'INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,?) ON CONFLICT(email) DO NOTHING',
        [shortText($name, 'Name'), $email, passwordForStorage($password), checkRole($role)]);
    if (!$result->rowCount()) {
        throw new DomainException('Diese E-Mail-Adresse ist bereits vergeben.');
    }
}

function updateAccount(PDO $db, int $id, string $role, bool $active, #[SensitiveParameter] string $password): void
{
    $user = query($db, 'SELECT * FROM users WHERE id=?', [$id])->fetch();
    if (!$user) {
        throw new DomainException('Konto nicht gefunden.');
    }
    $config=setting($db,'portal',[]);
    if(!empty($config['enabled']) && ($user['issuer']!==$config['issuer'] || $password!==''))throw new DomainException('Lokale Konten sind bei aktivem SSO gesperrt.');
    $hash = $user['password_hash'];
    if ($password !== '') {
        if (!$hash) {
            throw new DomainException('Das Passwort wird im Portal verwaltet.');
        }
        $hash = passwordForStorage($password);
    }
    // Preserve an administrator who can authenticate in the selected mode.
    $stmt = query($db, "UPDATE users SET role=?,active=?,password_hash=?,revision=revision+1
        WHERE id=? AND ((?='admin' AND CAST(? AS INTEGER)=1) OR EXISTS (
            SELECT 1 FROM users WHERE id<>? AND active=1 AND role='admin' AND (CASE WHEN CAST(? AS INTEGER)=1 THEN issuer=? ELSE password_hash IS NOT NULL END)))",
        [checkRole($role), (int)$active, $hash, $id, $role, (int)$active, $id, (int)!empty($config['enabled']),$config['issuer']??'']);
    if (!$stmt->rowCount()) {
        throw new DomainException('Mindestens ein erreichbarer aktiver Admin muss erhalten bleiben.');
    }
}

function establishSession(array $user, array $portalSession = []): void
{
    session_regenerate_id(true);
    $_SESSION = [
        'id' => $user['id'], 'revision' => $user['revision'], 'csrf' => bin2hex(random_bytes(32)),
        'expires' => time() + 28800, 'portal_saml' => $_SESSION['portal_saml'] ?? [],
    ] + $portalSession;
}

function clearLogin(): void
{
    $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
    session_regenerate_id(true);
}

function localLogin(PDO $db, string $email, #[SensitiveParameter] string $password): void
{
    if(!empty(setting($db,'portal',[])['enabled']))throw new DomainException('Bitte über das Produktionsportal anmelden.');
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    query($db, 'DELETE FROM attempts WHERE stamp<?', [time() - 600]);
    $stmt = query($db, 'INSERT INTO attempts(ip,stamp) SELECT ?,? WHERE (SELECT COUNT(*) FROM attempts WHERE ip=?)<10',
        [$ip, time(), $ip]);
    if (!$stmt->rowCount()) {
        throw new DomainException('Zu viele Anmeldeversuche. Bitte warte zehn Minuten.');
    }
    $user = PortalLocalLogin\account($db, $email);
    if ($user && $user['issuer'] !== null) $user = null;
    $hash = $user['password_hash'] ?? '$2y$12$4Ju4gkcsXzTEkZV/kuXjs.3JHWG7zpxDl2pZgBNE40VpLFpPg0bcG';
    if (!password_verify($password, $hash) || !$user || !$user['active'] || strlen($password) > 72) {
        throw new DomainException('Benutzername, E-Mail oder Passwort ist falsch oder das Konto ist inaktiv.');
    }
    query($db, 'DELETE FROM attempts WHERE ip=?', [$ip]);
    establishSession($user);
}

function changeProfile(PDO $db, array $user): void
{
    if (!$user['password_hash'] || $user['issuer']!==null || !empty(setting($db,'portal',[])['enabled'])) {
        throw new DomainException('Dein Profil wird im Produktionsportal verwaltet.');
    }
    $name = shortText(value($_POST, 'name'), 'Name');
    $hash = $user['password_hash'];
    if (rawPost('password') !== '') {
        if (!password_verify(rawPost('current'), $hash) || rawPost('password') !== rawPost('repeat')) {
            throw new DomainException('Bitte prüfe dein aktuelles Passwort und die Wiederholung.');
        }
        $hash = passwordForStorage(rawPost('password'));
    }
    PortalLocalLogin\initialize($db);
    $image = uploaded('avatar');
    $db->beginTransaction();
    if (array_key_exists('local_username', $_POST)) PortalLocalLogin\saveUsername($db, (int)$user['id'], $_POST['local_username']);
    $updated = query($db, 'UPDATE users SET name=?, password_hash=?, revision=revision+1 WHERE id=? AND revision=?',
        [$name, $hash, $user['id'], $user['revision']]);
    if (!$updated->rowCount()) {
        throw new DomainException('Das Konto wurde geändert. Bitte melde dich erneut an.');
    }
    if ($image || isset($_POST['remove_avatar'])) {
        setImage($db, 'avatar' . $user['id'], $image);
    }
    $db->commit();
    ++$user['revision'];
    establishSession($user);
}

function portalClient(array $config): Portal
{
    return new Portal($config['issuer'], $config['client_id'], $config['key']);
}

function portalAccount(PDO $db, string $issuer, array $identity): array
{
    // Stable identifiers only. Local passwords and manually assigned roles never come from the portal.
    query($db, "INSERT INTO users(issuer,subject,name,username,role) VALUES(?,?,?,?,'freelancer')
        ON CONFLICT(issuer,subject) DO UPDATE SET name=excluded.name,username=excluded.username",
        [$issuer, $identity['sub'], $identity['name'], $identity['username']]);
    return query($db, 'SELECT * FROM users WHERE issuer=? AND subject=?', [$issuer, $identity['sub']])->fetch();
}

function syncAccounts(PDO $db, array $config, array $accounts): void
{
    foreach ($accounts as $account) {
        portalAccount($db, $config['issuer'], $account);
    }
    storeSetting($db, 'synced', time());
    storeSetting($db, 'granted', array_column($accounts, 'sub'));
}

function updateConnection(PDO $db, array $config, Portal $client): void
{
    $subscription = portalSubscription($db, $config);
    $connection = $client->connection(setting($db, 'base') . '/portal-login', $config['enabled'] ? $subscription['token'] : null);
    $subscription['registered'] = $connection['registered'];
    $subscription['retry_at'] = time() + 3600;
    $brand = $connection['brand'];
    $logo = $config['use_brand'] ? $client->logo($brand['logo_url']) : null;
    $accounts = $client->accounts();
    $db->beginTransaction();
    if ((setting($db, 'portal')['revision'] ?? null) !== $config['revision']) {
        $db->exec("DELETE FROM settings WHERE key='portal_notice'");
    }
    storeSetting($db, 'portal', $config);
    storeSetting($db, 'portal_notify', $subscription);
    storeSetting($db, 'portal_brand', $brand);
    setImage($db, 'portal', $logo);
    storeSetting($db, 'brand_time', time());
    syncAccounts($db, $config, $accounts);
    $db->commit();
}

function configurePortal(PDO $db, array $old): void
{
    if (!secureRequest()) {
        throw new DomainException('Die Kopplung erfordert HTTPS.');
    }
    $config = [
        'issuer' => value($_POST, 'issuer'), 'client_id' => value($_POST, 'client_id'),
        'key' => value($_POST, 'key'), 'enabled' => isset($_POST['enabled']), 'use_brand' => isset($_POST['use_brand']),
        'revision' => bin2hex(random_bytes(16)),
    ];
    // Never forward a stored key to a new address, including a different path on the same host.
    if ($config['issuer'] === ($old['issuer'] ?? null) && $config['client_id'] === $old['client_id']) {
        if ($config['key'] === '') {
            $config['key'] = $old['key'];
        }
        if ($config['key'] === $old['key'] && $config['enabled'] === $old['enabled']) {
            $config['revision'] = $old['revision'];
        }
    }
    updateConnection($db, $config, portalClient($config));
}

function portalLogin(PDO $db, array $config, Portal $client, string $state, string $code): void
{
    $identity = $client->exchange($state, $code);
    finishPortalLogin($db,$config,$identity);
}

// The identity must already be validated by the SAML client and backend exchange.
function finishPortalLogin(PDO $db, array $config, array $identity): void
{
    $current = setting($db, 'portal');
    if (empty($current['enabled']) || $current['issuer'] !== $identity['iss'] || $current['revision'] !== $config['revision']) {
        throw new DomainException('Die Kopplung wurde geändert. Bitte melde dich erneut an.');
    }
    $user = portalAccount($db, $identity['iss'], $identity);
    if (!$user['active']) {
        throw new DomainException('Dieser Zugang ist deaktiviert.');
    }
    $returnTo=$_SESSION['portal_return_to']??'index.php';
    establishSession($user, [
        'connection' => $config['revision'], 'ticket' => $identity['services_ticket'],
        'ticket_end' => $identity['services_expires'],
    ]);
    $_SESSION['portal_profile']=['email'=>is_string($identity['email']??null)?mb_substr($identity['email'],0,254):''];
    $_SESSION['portal_return_to']=$returnTo;
}

function currentUser(PDO $db, array $config, ?Portal $client = null): ?array
{
    if (!isset($_SESSION['id'])) {
        return null;
    }
    $user = query($db, 'SELECT * FROM users WHERE id=?', [$_SESSION['id']])->fetch();
    if (!$user || !$user['active'] || $user['revision'] !== $_SESSION['revision'] || $_SESSION['expires'] <= time()) {
        clearLogin();
        return null;
    }
    if ($user['issuer'] === null) {
        if(!empty($config['enabled'])){clearLogin();return null;}
        return $user;
    }
    if (empty($config['enabled']) || $user['issuer'] !== $config['issuer']
        || $_SESSION['connection'] !== $config['revision'] || $_SESSION['ticket_end'] <= time()) {
        clearLogin();
        return null;
    }
    // The services endpoint rechecks the grant, active status, ticket and client secret.
    $event = setting($db, 'portal_notice')['event'] ?? null;
    if (($_SESSION['checked'] ?? 0) <= time() - 60 || ($_SESSION['grant_event'] ?? null) !== $event) {
        try {
            $client ??= portalClient($config);
            $_SESSION['services'] = $client->services($user['subject'], $_SESSION['ticket']);
            $_SESSION['checked'] = time();
            $_SESSION['grant_event'] = $event;
        } catch (Throwable) {
            clearLogin();
            $_SESSION['portal_signed_out']=true;$_SESSION['flash'] = ['Portalzugriff nicht bestätigt. Bitte melde dich erneut an.', 'warning'];
            return null;
        }
    }
    if (($_SESSION['avatar_checked'] ?? 0) <= time() - 300) {
        try {
            $client ??= portalClient($config);
            $image = $client->avatar($user['subject'], $_SESSION['ticket']);
            if ($image) {
                imageType($image);
            }
            $_SESSION['avatar'] = $image;
        } catch (Throwable) {
            unset($_SESSION['avatar']);
        }
        $_SESSION['avatar_checked'] = time();
    }
    return $user;
}
