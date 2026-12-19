<?php
declare(strict_types=1);

// Keep image bytes out of the case list. An old tab must never combine an
// earlier name with a new logo after another admin changes the profile.
function ownerProfileInfo(int $id, string $name, int $version): array
{
    return compact('id', 'name', 'version') + ['logo' => imageUrl("owner-$id-$version")];
}

function ownerProfiles(PDO $db, bool $includeUsage = false): array
{
    $usage = $includeUsage ? ', (SELECT COUNT(*) FROM cases WHERE owner_profile_id = p.id) AS uses_count' : '';
    $profiles = [];
    foreach ($db->query("SELECT id, name, version $usage FROM owner_profiles p ORDER BY name") as $row) {
        $profiles[] = ownerProfileInfo($row['id'], $row['name'], $row['version']) + $row;
    }
    return $profiles;
}

function saveOwnerProfile(PDO $db, int $id, int $version): array
{
    $name = shortText(value($_POST, 'name'), 'Owner-Name');
    $logo = uploaded('logo');
    if (!$id && $logo === null) {
        throw new DomainException('Bitte wähle ein Logo für das Owner-Profil aus.');
    }
    if ($logo !== null) {
        imageType($logo, 'owner');
    }
    $db->beginTransaction();
    $statement = $db->prepare($id
        ? 'UPDATE OR IGNORE owner_profiles SET name = :name, logo = COALESCE(:logo, logo), version = version + 1
           WHERE id = :id AND version = :version'
        : 'INSERT OR IGNORE INTO owner_profiles(name, logo) VALUES (:name, :logo)');
    $statement->bindValue(':name', $name);
    $statement->bindValue(':logo', $logo, $logo === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
    if ($id) {
        $statement->bindValue(':id', $id, PDO::PARAM_INT);
        $statement->bindValue(':version', $version, PDO::PARAM_INT);
    }
    $statement->execute();
    if ($statement->rowCount() !== 1) {
        if (query($db, 'SELECT id FROM owner_profiles WHERE name = ? AND id <> ?', [$name, $id])->fetchColumn()) {
            throw new DomainException('Ein Owner-Profil mit diesem Namen ist bereits vorhanden.');
        }
        throw new DomainException('Das Owner-Profil wurde inzwischen geändert oder gelöscht. Bitte lade die Seite neu.');
    }
    if ($id) {
        // Invalidate pending edits and bulk operations that still refer to the old branding.
        query($db, 'UPDATE cases SET version = version + 1, updated_at = CURRENT_TIMESTAMP WHERE owner_profile_id = ?', [$id]);
    } else {
        $id = (int)$db->lastInsertId();
        $version = 0;
    }
    $db->commit();
    return ownerProfileInfo($id, $name, $version + 1);
}

function deleteOwnerProfile(PDO $db, int $id, int $version): void
{
    $deleted = query($db, 'DELETE FROM owner_profiles WHERE id = ? AND version = ?
        AND NOT EXISTS (SELECT 1 FROM cases WHERE owner_profile_id = owner_profiles.id)', [$id, $version]);
    if (!$deleted->rowCount()) {
        if (query($db, 'SELECT 1 FROM cases WHERE owner_profile_id = ?', [$id])->fetchColumn()) {
            throw new DomainException('Das Profil wird noch verwendet. Prüfe auch die Cases im Archiv.');
        }
        throw new DomainException('Das Owner-Profil wurde inzwischen geändert oder gelöscht. Bitte lade die Seite neu.');
    }
}
