<?php
declare(strict_types=1);

function respond(array $data, int $status = 200): never
{
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($status);
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}

function submittedList(string $key): array
{
    $raw = trim(rawPost($key));
    $list = str_starts_with($raw, '[') ? json_decode($raw, true, 12) : null;
    if (!is_array($list) || !array_is_list($list)) {
        throw new DomainException('Die übermittelten Daten sind unvollständig. Bitte prüfe die Eingabe.');
    }
    return $list;
}

function handlePost(PDO $db, Cases $cases, array $user, array $config, string $action): never
{
    $id = (int)rawPost('id');
    $version = (int)rawPost('version');
    switch ($action) {
        case 'numbered_names':
            respond(['names' => $cases->numberedNames()]);
        case 'save':
            $data = $_POST;
            if (array_key_exists('items', $data)) {
                $data['items'] = submittedList('items');
            }
            respond(['case' => $cases->get($cases->save($data))]);
        case 'archive':
            $cases->archive($id, $version, true);
            respond(['message' => 'Case archiviert.']);
        case 'restore':
            $cases->archive($id, $version, false);
            respond(['message' => 'Case wiederhergestellt.']);
        case 'delete':
            $cases->delete($id, $version);
            respond(['message' => 'Case gelöscht.']);
        case 'bulk_printed':
        case 'bulk_unprinted':
            $printed = $action === 'bulk_printed';
            $updates = $cases->markPrinted(submittedList('cases'), $printed);
            $count = count($updates);
            $label = $count === 1 ? '1 Case' : "$count Cases";
            $status = $printed ? 'gedruckt' : 'offen';
            respond(['count' => $count, 'message' => "$label als $status markiert.", 'updates' => $updates]);
        case 'bulk_archive':
        case 'bulk_restore':
        case 'bulk_delete':
            [$operation, $result] = match ($action) {
                'bulk_archive' => ['archive', 'archiviert'],
                'bulk_restore' => ['restore', 'wiederhergestellt'],
                'bulk_delete' => ['delete', 'endgültig gelöscht'],
            };
            $count = $cases->bulk($operation, submittedList('cases'));
            $label = $count === 1 ? '1 Case' : "$count Cases";
            respond(['count' => $count, 'message' => "$label $result."]);
        case 'share':
            $grants = $_POST['grants'] ?? [];
            if (!is_array($grants)) {
                throw new DomainException('Bitte prüfe die Freigaben.');
            }
            $cases->share($id, $version, $grants);
            redirect('index.php?case=' . $id, 'Freigaben gespeichert.');
        case 'profile':
            changeProfile($db, $user);
            redirect('index.php?page=profile', 'Profil gespeichert.');
    }
    if ($user['role'] !== 'admin') {
        throw new DomainException('Nur Administratoren können diese Aktion ausführen.');
    }
    switch ($action) {
        case 'add_user':
            addLocalUser($db, value($_POST,'name'), value($_POST,'email'), rawPost('password'), value($_POST,'role'));
            redirect('index.php?page=team', 'Konto angelegt.');
        case 'update_user':
            updateAccount($db, $id, value($_POST,'role'), isset($_POST['active']), rawPost('password'));
            if ($id === $user['id']) {
                clearLogin();
                redirect('index.php?page=login&local=1', 'Konto gespeichert. Bitte melde dich erneut an.');
            }
            redirect('index.php?page=team', 'Konto gespeichert.');
        case 'design':
            saveBrand($db);
            redirect('index.php?page=system', 'Design gespeichert.');
        case 'create_owner_profile':
            respond(['profile' => saveOwnerProfile($db, 0, 0)]);
        case 'save_owner_profile':
        case 'delete_owner_profile':
            if (($action === 'delete_owner_profile' || isset($_POST['id']) || isset($_POST['version']))
                && ($id < 1 || $version < 1 || rawPost('id') !== (string)$id || rawPost('version') !== (string)$version)) {
                throw new DomainException('Ungültiges Owner-Profil. Bitte lade die Seite neu.');
            }
            if ($action === 'delete_owner_profile') {
                deleteOwnerProfile($db, $id, $version);
                redirect('index.php?page=system#owner-profiles', 'Owner-Profil gelöscht.');
            }
            saveOwnerProfile($db, $id, $version);
            redirect('index.php?page=system#owner-profiles', 'Owner-Profil gespeichert.');
        case 'save_template':
        case 'delete_template':
            respond(['catalog' => changeTemplate($db, $_POST, $action === 'delete_template')]);
        case 'import_pdf':
            $count = importPdfCases($cases, submittedList('cases'));
            $_SESSION['flash'] = [$count === 1 ? 'Ein Case aus PDF importiert.' : "$count Cases aus PDF importiert.", 'success'];
            respond(['count' => $count]);
        case 'portal':
            configurePortal($db, $config);
            redirect('index.php?page=system', 'Portalverbindung geprüft und gespeichert. Rollen vergibst du unter „Team“.');
        case 'sync':
            if (!$config) {
                throw new DomainException('Bitte verbinde zuerst das Produktionsportal.');
            }
            pullPortalAccounts($db, $config, portalClient($config));
            redirect('index.php?page=team', 'Freigaben abgeglichen.');
        case 'disconnect':
            $db->beginTransaction();
            $db->exec("DELETE FROM settings WHERE key IN ('portal','portal_brand','brand_time','synced','granted','portal_notify','portal_notice')");
            setImage($db, 'portal', null);
            $db->commit();
            redirect('index.php?page=system', 'Kopplung entfernt.');
        default:
            throw new DomainException('Unbekannte Aktion.');
    }
}

function deliverImage(PDO $db, ?array $user, array $brand, string $key): never
{
    if (preg_match('/^owner-([1-9][0-9]*)-([1-9][0-9]*)$/D', $key, $matches)) {
        $logo = $user ? query($db, 'SELECT logo FROM owner_profiles WHERE id = ? AND version = ?',
            [$matches[1], $matches[2]])->fetchColumn() : null;
        sendImage($logo ?: null, 'owner');
    }
    if ($key === 'avatar' && $user) {
        if ($user['issuer'] !== null) {
            sendImage($_SESSION['avatar'] ?? null);
        }
        $key = 'avatar' . $user['id'];
    } elseif ($key !== $brand['logo'] && (!$user || $key !== $brand['print_logo'])) {
        sendImage(null);
    }
    sendImage(query($db, 'SELECT data FROM images WHERE key=?', [$key])->fetchColumn() ?: null, $key);
}

function safeError(Throwable $error): string
{
    if ($error instanceof DomainException || $error instanceof InvalidArgumentException || get_class($error) === RuntimeException::class) {
        return $error->getMessage();
    }
    error_log('Tourlabel Creator: ' . get_class($error) . ' in ' . basename($error->getFile()) . ':' . $error->getLine());
    return 'Aktion fehlgeschlagen. Prüfe Schreibrechte, Serverprotokoll und Speicherkapazität.';
}
