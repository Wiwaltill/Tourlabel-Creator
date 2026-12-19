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
                items TEXT,
                printed INTEGER NOT NULL DEFAULT 0 CHECK (printed IN (0, 1)),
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
        self::upgrade($db);
    }

    public static function upgrade(PDO $db): void
    {
        $db->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS owner_profiles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL COLLATE NOCASE UNIQUE,
                logo BLOB NOT NULL,
                version INTEGER NOT NULL DEFAULT 1
            )
            SQL);
        // Existing records keep their original text and version until edited.
        $columns = static fn() => $db->query('PRAGMA table_info(cases)')->fetchAll(PDO::FETCH_COLUMN, 1);
        $existing = $columns();
        foreach ([
            'items' => 'TEXT',
            'printed' => 'INTEGER NOT NULL DEFAULT 0 CHECK (printed IN (0, 1))',
            'owner_profile_id' => 'INTEGER REFERENCES owner_profiles(id) ON DELETE RESTRICT',
        ] as $name => $definition) {
            if (in_array($name, $existing, true)) {
                continue;
            }
            try {
                $db->exec("ALTER TABLE cases ADD COLUMN $name $definition");
            } catch (PDOException $error) {
                // Another request may have completed the same migration after our check.
                if (!in_array($name, $columns(), true)) {
                    throw $error;
                }
            }
        }
        $db->exec('CREATE INDEX IF NOT EXISTS cases_by_owner_profile ON cases(owner_profile_id)');
    }

    // Resolve the current role in SQLite, including on every write. "owner" is
    // printed text, independent of the creator account that manages the case.
    private const VISIBLE = <<<'SQL'
        SELECT c.*, creator.name AS creator_name,
               profile.name AS profile_name, profile.version AS owner_profile_version,
               (viewer.role = 'admin' OR c.creator_id = viewer.id) AS can_manage,
               (c.archived = 0 AND (viewer.role IN ('admin', 'user')
                  OR c.creator_id = viewer.id OR g.permission IS 'edit')) AS can_edit
        FROM cases c
        JOIN users creator ON creator.id = c.creator_id
        JOIN users viewer ON viewer.id = :viewer AND viewer.active = 1
        LEFT JOIN owner_profiles profile ON profile.id = c.owner_profile_id
        LEFT JOIN case_grants g ON g.case_id = c.id AND g.user_id = viewer.id
        WHERE (viewer.role IN ('admin', 'user') OR c.creator_id = viewer.id OR g.user_id IS NOT NULL)
        SQL;

    private static function asCase(array $row): array
    {
        $row['owner'] = $row['profile_name'] ?? $row['owner'] ?? '';
        unset($row['profile_name']);
        foreach (['printed', 'archived', 'can_edit', 'can_manage'] as $key) {
            $row[$key] = (bool) $row[$key];
        }
        $row['items'] = isset($row['items'])
            ? json_decode($row['items'], true, flags: JSON_THROW_ON_ERROR)
            : self::legacyItems($row['contents']);
        return $row;
    }

    /** @return list<array{quantity: ?int, description: string}> */
    private static function legacyItems(string $contents): array
    {
        $items = [];
        foreach (preg_split('/\R/u', $contents) as $line) {
            $line = preg_replace('/^\h+|\h+$/u', '', $line);
            if ($line === '') {
                continue;
            }
            // Preserve model numbers, dimensions (4x4) and signs (-10 dB).
            $description = preg_replace('/^(?:[-–—]\h+|•\h*)(?=\S)/u', '', $line);
            $quantity = null;
            if (preg_match('/^([1-9][0-9]{0,3})\h*[xX×]\h+(.+)$/u', $description, $match)) {
                $quantity = (int) $match[1];
                $description = $match[2];
            }
            $items[] = ['quantity' => $quantity, 'description' => str_replace("\t", ' ', $description)];
        }
        return $items;
    }

    /** @return list<array{quantity: ?int, description: string}> */
    private static function validateItems(mixed $items): array
    {
        if (!is_array($items) || !array_is_list($items) || count($items) > 100) {
            throw new DomainException('Bitte verwende eine Liste mit höchstens 100 Positionen pro Case.');
        }
        $result = [];
        foreach ($items as $index => $item) {
            $number = $index + 1;
            if (!is_array($item) || !array_key_exists('quantity', $item)) {
                throw new DomainException("Bitte prüfe die Angaben für Position $number.");
            }
            $quantity = $item['quantity'];
            if ($quantity !== null && (!is_int($quantity) || $quantity < 1 || $quantity > 9999)) {
                throw new DomainException("Die Menge in Position $number muss eine ganze Zahl von 1 bis 9999 sein oder leer bleiben.");
            }
            $description = $item['description'] ?? null;
            if (!is_string($description) || !mb_check_encoding($description, 'UTF-8')
                || preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $description) || !preg_match('/\S/u', $description)) {
                throw new DomainException("Bitte gib für Position $number eine einzeilige Bezeichnung ein.");
            }
            if (mb_strlen($description, 'UTF-8') > 3000) {
                throw new DomainException("Die Bezeichnung in Position $number darf höchstens 3000 Zeichen enthalten.");
            }
            $result[] = ['quantity' => $quantity, 'description' => preg_replace('/^\h+|\h+$/u', '', $description)];
        }
        return $result;
    }

    public function listing(bool $archived = false): array
    {
        $query = $this->db->prepare(self::VISIBLE . ' AND c.archived = :archived ORDER BY c.id');
        $query->execute(['viewer' => $this->viewer, 'archived' => (int) $archived]);
        return array_map(self::asCase(...), $query->fetchAll(PDO::FETCH_ASSOC));
    }

    // Include visible archived names and changes made since the editor was opened.
    public function numberedNames(): array
    {
        $query = $this->db->prepare('SELECT name FROM (' . self::VISIBLE . ") WHERE name GLOB '*[0-9]'");
        $query->execute(['viewer' => $this->viewer]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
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

    private static function fields(array $data, bool $import = false): array
    {
        $fields = ['items' => null, 'owner_profile_id' => null, 'owner_profile_version' => null];
        if (!$import && !in_array($data['owner_profile_id'] ?? null, [null, ''], true)) {
            $fields['owner_profile_id'] = self::positiveId($data['owner_profile_id']);
            $fields['owner_profile_version'] = self::positiveId($data['owner_profile_version'] ?? null);
            $data['owner'] = ''; // A linked name always comes from the same profile as the logo.
        }
        if (array_key_exists('items', $data)) {
            $items = self::validateItems($data['items']);
            $fields['items'] = json_encode($items, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            // Keep the text column in sync, but never infer quantities from structured descriptions.
            $lines = [];
            foreach ($items as $item) {
                $prefix = $item['quantity'] === null ? '' : $item['quantity'] . 'x ';
                $lines[] = '- ' . $prefix . $item['description'];
            }
            $data['contents'] = implode("\n", $lines);
        }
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

    // Validate the chosen name/logo pair in the same statement as the case write.
    private const CURRENT_PROFILE = '(:owner_profile_id IS NULL OR EXISTS (
        SELECT 1 FROM owner_profiles WHERE id = :owner_profile_id AND version = :owner_profile_version
    ))';
    private const PROFILE_CONFLICT = 'Bitte lade die Seite neu und prüfe das gewählte Owner-Profil.';

    public function save(array $data): int
    {
        $fields = self::fields($data);
        $id = $data['id'] ?? 0;
        if (in_array($id, [0, '0', ''], true)) {
            return $this->insert($fields);
        }
        $id = self::positiveId($id);
        if (!array_key_exists('items', $data) && !is_string($data['contents'] ?? null)) {
            throw new DomainException('Die Positionen fehlen. Bitte lade das Case neu und prüfe deine Änderungen.');
        }
        // An older editor cannot represent a profile and must never silently unlink it.
        $guard = 'can_edit AND ' . self::CURRENT_PROFILE;
        if (!array_key_exists('owner_profile_id', $data)) {
            $guard .= ' AND owner_profile_id IS NULL';
        }
        $this->change(
            $id, self::positiveId($data['version'] ?? null), $guard,
            'UPDATE cases SET name = :name, owner = :owner, owner_profile_id = :owner_profile_id,
                category = :category, contents = :contents, items = :items, ' . self::TOUCH,
            $fields
        );
        return $id;
    }

    private function insert(array $fields): int
    {
        $sql = <<<'SQL'
            INSERT INTO cases(creator_id, name, owner, owner_profile_id, category, contents, items)
            SELECT id, :name, :owner, :owner_profile_id, :category, :contents, :items FROM users
            WHERE id = :viewer AND active = 1 AND role IN ('admin', 'user', 'freelancer')
            SQL;
        $query = $this->db->prepare($sql . ' AND ' . self::CURRENT_PROFILE);
        $query->execute(['viewer' => $this->viewer] + $fields);
        if ($query->rowCount() !== 1) {
            throw new DomainException($fields['owner_profile_id'] !== null
                ? self::PROFILE_CONFLICT : 'Keine Berechtigung zum Anlegen von Cases.');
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
                    $this->insert(self::fields($row, import: true));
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

    /** @param list<array{id: int, version: int}> $selection */
    public function bulk(string $operation, array $selection): int
    {
        $this->applySelection($selection, function (int $id, int $version) use ($operation): void {
            match ($operation) {
                'archive' => $this->archive($id, $version, true),
                'restore' => $this->archive($id, $version, false),
                'delete' => $this->delete($id, $version),
                default => throw new DomainException('Unbekannte Aktion.'),
            };
        });
        return count($selection);
    }

    /**
     * @param list<array{id: int, version: int}> $selection
     * @return list<array{id: int, version: int, printed: bool}>
     */
    public function markPrinted(array $selection, bool $printed): array
    {
        $updates = [];
        $this->applySelection($selection, function (int $id, int $version) use ($printed, &$updates): void {
            $this->change(
                $id, $version, 'can_edit AND printed <> :printed',
                'UPDATE cases SET printed = :printed, ' . self::TOUCH,
                ['printed' => (int) $printed]
            );
            $updates[] = ['id' => $id, 'version' => $version + 1, 'printed' => $printed];
        });
        return $updates;
    }

    private function applySelection(array $selection, callable $apply): void
    {
        if (!$selection || !array_is_list($selection)) {
            throw new DomainException('Bitte wähle mindestens ein Case aus.');
        }
        $this->atomic(function () use ($apply, $selection): void {
            $seen = [];
            foreach ($selection as $index => $row) {
                try {
                    if (!is_array($row)) {
                        throw new DomainException('Ungültiger Eintrag.');
                    }
                    $id = self::positiveId($row['id'] ?? null);
                    $version = self::positiveId($row['version'] ?? null);
                    if (isset($seen[$id])) {
                        throw new DomainException('Dieses Case steht mehrfach in der Auswahl.');
                    }
                    $seen[$id] = true;
                    $apply($id, $version);
                } catch (DomainException $error) {
                    throw new DomainException('Keine Änderungen übernommen. Case ' . ($index + 1)
                        . ' der Auswahl. ' . $error->getMessage(), 0, $error);
                }
            }
        });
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
            $current = $this->get($id);
            if ($current['version'] !== $version) {
                throw new DomainException('Dieses Case wurde inzwischen geändert. Bitte lade es neu und prüfe deine Änderungen.');
            }
            if ($current['can_edit'] && array_key_exists('owner_profile_id', $values)) {
                throw new DomainException(self::PROFILE_CONFLICT);
            }
            throw new DomainException('Diese Aktion ist für das Case nicht erlaubt.');
        }
    }

    // A savepoint also works inside a larger transaction.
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
