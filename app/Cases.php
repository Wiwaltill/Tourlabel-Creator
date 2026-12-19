<?php
declare(strict_types=1);

final class Cases
{
    private readonly int $viewer;

    public function __construct(private readonly PDO $db, array $user)
    {
        $this->viewer = self::positiveId($user['id'] ?? null);
    }

    public static function install(PDO $db): void
    {
        $db->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS cases (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                creator_id INTEGER NOT NULL REFERENCES users(id),
                name TEXT NOT NULL,
                owner TEXT NOT NULL DEFAULT '',
                category TEXT NOT NULL DEFAULT '',
                contents TEXT NOT NULL DEFAULT '',
                archived INTEGER NOT NULL DEFAULT 0 CHECK (archived IN (0, 1)),
                version INTEGER NOT NULL DEFAULT 1,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX IF NOT EXISTS cases_by_status ON cases(archived, id);
            CREATE TABLE IF NOT EXISTS case_grants (
                case_id INTEGER NOT NULL REFERENCES cases(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                permission TEXT NOT NULL CHECK (permission IN ('view', 'edit')),
                PRIMARY KEY (case_id, user_id)
            );
            SQL);
    }

    // Resolve the current role in SQLite, including on every write. "owner" is
    // printed text, independent of the creator account that manages the case.
    private const VISIBLE = <<<'SQL'
        SELECT c.*, creator.name AS creator_name,
               (viewer.role = 'admin' OR c.creator_id = viewer.id) AS can_manage,
               (c.archived = 0 AND (viewer.role IN ('admin', 'user')
                  OR c.creator_id = viewer.id OR g.permission IS 'edit')) AS can_edit
        FROM cases c
        JOIN users creator ON creator.id = c.creator_id
        JOIN users viewer ON viewer.id = :viewer AND viewer.active = 1
        LEFT JOIN case_grants g ON g.case_id = c.id AND g.user_id = viewer.id
        WHERE (viewer.role IN ('admin', 'user') OR c.creator_id = viewer.id OR g.user_id IS NOT NULL)
        SQL;

    private static function asCase(array $row): array
    {
        foreach (['archived', 'can_edit', 'can_manage'] as $key) {
            $row[$key] = (bool) $row[$key];
        }
        return $row;
    }

    public function listing(bool $archived = false): array
    {
        $query = $this->db->prepare(self::VISIBLE . ' AND c.archived = :archived ORDER BY c.id');
        $query->execute(['viewer' => $this->viewer, 'archived' => (int) $archived]);
        return array_map(self::asCase(...), $query->fetchAll(PDO::FETCH_ASSOC));
    }

    public function get(int $id): array
    {
        $query = $this->db->prepare(self::VISIBLE . ' AND c.id = :id');
        $query->execute(['viewer' => $this->viewer, 'id' => $id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new DomainException('Case nicht gefunden oder keine Berechtigung.');
        }
        return self::asCase($row);
    }

    private static function positiveId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || (int) $value < 1 || (string) (int) $value !== (string) $value) {
            throw new DomainException('Ungültige ID oder Version. Bitte lade die Seite neu.');
        }
        return (int) $value;
    }

    private static function fields(array $data): array
    {
        $fields = [];
        $limits = [
            'name' => ['Case-Name', 120], 'owner' => ['Owner', 120],
            'category' => ['Kategorie', 80], 'contents' => ['Inhalt', 3000],
        ];
        foreach ($limits as $key => [$label, $limit]) {
            $value = $data[$key] ?? '';
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
                throw new DomainException('Bitte verwende gültigen Text für das Case.');
            }
            $value = str_replace(["\r\n", "\r"], "\n", $value);
            if (preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $value)
                || ($key !== 'contents' && strpbrk($value, "\n\t") !== false)) {
                throw new DomainException('Nur der Inhalt darf mehrere Zeilen enthalten. Prüfe den Text auf Steuerzeichen.');
            }
            $fields[$key] = $key === 'contents' ? $value : trim($value);
            if (mb_strlen($fields[$key], 'UTF-8') > $limit) {
                throw new DomainException("Das Feld „{$label}“ darf höchstens $limit Zeichen enthalten.");
            }
        }
        if (!preg_match('/\S/u', $fields['name'])) {
            throw new DomainException('Bitte gib einen Case-Namen ein.');
        }
        return $fields;
    }

    public function save(array $data): int
    {
        $fields = self::fields($data);
        $id = $data['id'] ?? 0;
        if (in_array($id, [0, '0', ''], true)) {
            return $this->insert($fields);
        }
        $id = self::positiveId($id);
        $this->change(
            $id, self::positiveId($data['version'] ?? null), 'can_edit',
            'UPDATE cases SET name = :name, owner = :owner, category = :category, contents = :contents, ' . self::TOUCH,
            $fields
        );
        return $id;
    }

    private function insert(array $fields): int
    {
        $query = $this->db->prepare(<<<'SQL'
            INSERT INTO cases(creator_id, name, owner, category, contents)
            SELECT id, :name, :owner, :category, :contents FROM users
            WHERE id = :viewer AND active = 1 AND role IN ('admin', 'user', 'freelancer')
            SQL);
        $query->execute(['viewer' => $this->viewer] + $fields);
        if ($query->rowCount() !== 1) {
            throw new DomainException('Keine Berechtigung zum Anlegen von Cases.');
        }
        return (int) $this->db->lastInsertId();
    }

    public function import(array $rows): int
    {
        if (!$rows || !array_is_list($rows) || count($rows) > 500) {
            throw new DomainException('Bitte importiere eine Liste mit 1 bis 500 Cases.');
        }
        $this->atomic(function () use ($rows): void {
            foreach ($rows as $i => $row) {
                try {
                    if (!is_array($row)) {
                        throw new DomainException('Ungültiger Eintrag.');
                    }
                    // Incoming IDs, ownership and permissions never replace local records.
                    $this->insert(self::fields($row));
                } catch (DomainException $error) {
                    throw new DomainException('Case ' . ($i + 1) . ' im Import. ' . $error->getMessage(), 0, $error);
                }
            }
        });
        return count($rows);
    }

    public function archive(int $id, int $version, bool $archived): void
    {
        $this->change(
            $id, $version, 'can_manage AND archived <> :archived',
            'UPDATE cases SET archived = :archived, ' . self::TOUCH,
            ['archived' => (int) $archived]
        );
    }

    public function delete(int $id, int $version): void
    {
        $this->change($id, $version, 'can_manage AND archived = 1', 'DELETE FROM cases');
    }

    public function grants(int $id): array
    {
        if (!$this->get($id)['can_manage']) {
            throw new DomainException('Keine Berechtigung für Freigaben.');
        }
        $query = $this->db->prepare('SELECT user_id, permission FROM case_grants WHERE case_id = ? ORDER BY user_id');
        $query->execute([$id]);
        return $query->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function share(int $id, int $version, array $grants): void
    {
        $this->atomic(function () use ($id, $version, $grants): void {
            $this->change($id, $version, 'can_manage AND archived = 0', 'UPDATE cases SET ' . self::TOUCH);
            $this->db->prepare('DELETE FROM case_grants WHERE case_id = ?')->execute([$id]);
            $add = $this->db->prepare(<<<'SQL'
                INSERT INTO case_grants(case_id, user_id, permission)
                SELECT c.id, u.id, :permission FROM cases c JOIN users u ON u.id = :user
                WHERE c.id = :id AND u.active = 1 AND u.id <> c.creator_id
                SQL);
            foreach ($grants as $recipient => $permission) {
                if ($permission === '') {
                    continue;
                }
                if (!in_array($permission, ['view', 'edit'], true)) {
                    throw new DomainException('Ungültige Berechtigung für die Freigabe.');
                }
                $add->execute(['id' => $id, 'user' => self::positiveId($recipient), 'permission' => $permission]);
                if ($add->rowCount() !== 1) {
                    throw new DomainException('Freigaben sind nur für andere aktive Konten möglich.');
                }
            }
        });
    }

    private const TOUCH = 'updated_at = CURRENT_TIMESTAMP, version = version + 1';

    // Check access, status and version in the same statement that changes the case.
    private function change(int $id, int $version, string $guard, string $sql, array $values = []): void
    {
        $scope = self::VISIBLE . ' AND c.id = :id';
        $query = $this->db->prepare("$sql WHERE id = :id AND version = :version
            AND EXISTS (SELECT 1 FROM ($scope) WHERE $guard)");
        $query->execute(['viewer' => $this->viewer, 'id' => $id, 'version' => $version] + $values);
        if ($query->rowCount() !== 1) {
            if ($this->get($id)['version'] !== $version) {
                throw new DomainException('Dieses Case wurde inzwischen geändert. Bitte lade es neu und prüfe deine Änderungen.');
            }
            throw new DomainException('Diese Aktion ist für das Case nicht erlaubt.');
        }
    }

    // A savepoint also works inside a larger import that updates the branding.
    private function atomic(callable $work): void
    {
        $this->db->exec('SAVEPOINT case_changes');
        try {
            $work();
            $this->db->exec('RELEASE case_changes');
        } catch (Throwable $error) {
            $this->db->exec('ROLLBACK TO case_changes');
            $this->db->exec('RELEASE case_changes');
            throw $error;
        }
    }
}
