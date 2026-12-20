<?php
declare(strict_types=1);
namespace PortalLocalLogin;
use PDO;
use InvalidArgumentException;

function initialize(PDO $db): void
{
    static $initialized;
    $initialized ??= new \WeakMap();
    if (isset($initialized[$db])) return;
    $idType = 'INTEGER';
    $engine = '';
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $idType = $db->query("SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'id'")->fetchColumn();
        if (!is_string($idType) || !preg_match('/\A(?:tinyint|smallint|mediumint|int|bigint)(?:\([0-9]+\))?(?: unsigned)?\z/i', $idType)) throw new \RuntimeException('Unbekannter Kontoschlüsseltyp.');
        $engine = ' ENGINE=InnoDB';
    }
    $db->exec('CREATE TABLE IF NOT EXISTS local_login_names (user_id ' . $idType . ' PRIMARY KEY, username VARCHAR(64) NOT NULL UNIQUE, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE)' . $engine);
    $initialized[$db] = true;
}
function username(PDO $db, int $id): string
{
    initialize($db);
    $stmt = $db->prepare('SELECT username FROM local_login_names WHERE user_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetchColumn() ?: '';
}
function saveUsername(PDO $db, int $id, mixed $value): void
{
    if (!is_string($value)) throw new InvalidArgumentException('Bitte einen gültigen Benutzernamen eingeben.');
    $value = strtolower(trim($value));
    if ($value !== '' && !preg_match('/\A[a-z0-9][a-z0-9._-]{2,63}\z/', $value)) {
        throw new InvalidArgumentException('Benutzername: 3 bis 64 Zeichen aus a–z, 0–9, Punkt, Unterstrich oder Bindestrich.');
    }
    initialize($db);
    if ($value === '') {
        $db->prepare('DELETE FROM local_login_names WHERE user_id = ?')->execute([$id]);
        return;
    }
    $stmt = $db->prepare('SELECT user_id FROM local_login_names WHERE username = ? AND user_id <> ?');
    $stmt->execute([$value, $id]);
    if ($stmt->fetchColumn() !== false) throw new InvalidArgumentException('Dieser Benutzername ist bereits vergeben.');
    try {
        // An existing name must never be reassigned to another account by an upsert.
        $stmt = $db->prepare('SELECT user_id FROM local_login_names WHERE user_id = ?');
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() !== false) {
            $db->prepare('UPDATE local_login_names SET username = ? WHERE user_id = ?')->execute([$value, $id]);
        } else {
            $db->prepare('INSERT INTO local_login_names VALUES (?, ?)')->execute([$id, $value]);
        }
    } catch (\PDOException $e) {
        if (str_starts_with((string)$e->getCode(), '23')) throw new InvalidArgumentException('Dieser Benutzername ist bereits vergeben.', 0, $e);
        throw $e;
    }
}
function account(PDO $db, mixed $identifier): ?array
{
    if (!is_string($identifier)) return null;
    $identifier = strtolower(trim($identifier));
    if ($identifier === '' || strlen($identifier) > 254) return null;
    initialize($db);
    $stmt = $db->prepare(str_contains($identifier, '@')
        ? 'SELECT u.* FROM users u WHERE LOWER(u.email) = ? AND u.active = 1'
        : 'SELECT u.* FROM users u JOIN local_login_names n ON n.user_id = u.id WHERE n.username = ? AND u.active = 1');
    $stmt->execute([$identifier]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
