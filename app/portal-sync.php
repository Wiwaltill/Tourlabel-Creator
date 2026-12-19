<?php
declare(strict_types=1);

// Keep the notification credential separate from the API key and the UI branding.
function portalSubscription(PDO $db, array $config): array
{
    $current = setting($db, 'portal_notify', []);
    if (($current['revision'] ?? null) === $config['revision']) {
        return $current;
    }
    return ['revision' => $config['revision'], 'token' => bin2hex(random_bytes(32)), 'registered' => false, 'retry_at' => 0];
}

function registerPortalNotices(PDO $db, array $config, Portal $client, string $callback): array
{
    // Reserve the token before sending it so concurrent first visits never register different tokens.
    $db->beginTransaction();
    if ((setting($db, 'portal')['revision'] ?? null) !== $config['revision']) {
        throw new DomainException('Die Kopplung wurde geändert.');
    }
    $subscription = portalSubscription($db, $config);
    $subscription['retry_at'] = time() + 60;
    storeSetting($db, 'portal_notify', $subscription);
    $db->commit();

    $connection = $client->connection($callback, $subscription['token']);
    $db->beginTransaction();
    if ((setting($db, 'portal')['revision'] ?? null) === $config['revision']) {
        $subscription['registered'] = $connection['registered'];
        $subscription['retry_at'] = time() + 3600;
        storeSetting($db, 'portal_notify', $subscription);
    }
    $db->commit();
    return $connection['brand'];
}

function receivePortalNotice(PDO $db, #[SensitiveParameter] string $token, string $body): bool
{
    $data = strlen($body) <= 16384 ? json_decode($body, true, 4) : null;
    $db->beginTransaction();
    try {
        $config = setting($db, 'portal');
        $subscription = setting($db, 'portal_notify');
        if (empty($config['enabled']) || empty($subscription['registered'])
            || $subscription['revision'] !== $config['revision'] || !hash_equals($subscription['token'], $token)
            || ($data['issuer'] ?? null) !== $config['issuer'] || ($data['client_id'] ?? null) !== $config['client_id']
            || !is_string($data['event'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/', $data['event'])) {
            throw new DomainException('Ungültige Portalbenachrichtigung.');
        }
        $fresh = (setting($db, 'portal_notice')['event'] ?? null) !== $data['event'];
        if ($fresh) {
            storeSetting($db, 'portal_notice', ['event' => $data['event'], 'pending' => true]);
        }
        $db->commit();
        return $fresh;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

function pullPortalAccounts(PDO $db, array $config, Portal $client): void
{
    // Neither hold a SQLite transaction over HTTPS nor clear a newer event on completion.
    $notice = setting($db, 'portal_notice');
    $accounts = $client->accounts();
    $db->beginTransaction();
    try {
        $latest = setting($db, 'portal_notice');
        if ((setting($db, 'portal')['revision'] ?? null) !== $config['revision']
            || ($latest['event'] ?? null) !== ($notice['event'] ?? null)) {
            throw new DomainException('Die Portalfreigaben haben sich während des Abgleichs geändert.');
        }
        if ($latest !== $notice) {
            // Another request already consumed this same event.
            $db->commit();
            return;
        }
        syncAccounts($db, $config, $accounts);
        if (!empty($notice['pending'])) {
            $notice['pending'] = false;
            storeSetting($db, 'portal_notice', $notice);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

function refreshPortal(PDO $db, array $config, bool $directory, ?Portal $client = null): void
{
    $now = time();
    $subscription = setting($db, 'portal_notify');
    $register = $config['enabled'] && empty($subscription['registered']) && ($subscription['retry_at'] ?? 0) <= $now;
    $design = $config['use_brand'] && setting($db, 'brand_time', 0) <= $now - 300;
    $pending = !empty(setting($db, 'portal_notice')['pending']);
    $due = setting($db, 'synced', 0) <= $now - 60 && ($_SESSION['portal_retry_at'] ?? 0) <= $now;
    $sync = $directory || ($config['enabled'] && ($pending || $register || $due));

    if ($register || $design) {
        try {
            $client ??= portalClient($config);
            $callback = setting($db, 'base') . '/portal-login';
            $brand = $register ? registerPortalNotices($db, $config, $client, $callback) : $client->verify($callback);
            if ($design) {
                $logo = $client->logo($brand['logo_url']);
                $db->beginTransaction();
                if ((setting($db, 'portal')['revision'] ?? null) === $config['revision']) {
                    storeSetting($db, 'portal_brand', $brand);
                    setImage($db, 'portal', $logo);
                    storeSetting($db, 'brand_time', $now);
                }
                $db->commit();
            }
        } catch (Throwable) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            // An unavailable logo or notification API must not block importing users.
        }
    }
    if ($sync) {
        try {
            pullPortalAccounts($db, $config, $client ?? portalClient($config));
            unset($_SESSION['portal_retry_at']);
        } catch (Throwable) {
            // Avoid retrying a failed background poll on every page navigation.
            $_SESSION['portal_retry_at'] = $now + 60;
            if ($directory) {
                $_SESSION['flash'] = ['Portalabgleich fehlgeschlagen. Die zuletzt geladene Liste bleibt sichtbar.', 'warning'];
            }
        }
    }
}
