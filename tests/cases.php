<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Cases.php';

function check(bool $ok, string $test): void
{
    if (!$ok) {
        throw new RuntimeException($test);
    }
}

function denied(callable $attempt): void
{
    try {
        $attempt();
    } catch (DomainException) {
        return;
    }
    throw new RuntimeException('Unexpected success at line ' . debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line']);
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec(<<<'SQL'
    PRAGMA foreign_keys = ON;
    CREATE TABLE users(id INTEGER PRIMARY KEY, name TEXT, role TEXT, active INTEGER);
    INSERT INTO users VALUES
        (1, 'Admin', 'admin', 1), (2, 'Team', 'user', 1),
        (3, 'Alex', 'freelancer', 1), (4, 'Chris', 'freelancer', 1),
        (5, 'Kim', 'freelancer', 0);
    SQL);
Cases::install($db);
$admin = new Cases($db, ['id' => 1]);
$staff = new Cases($db, ['id' => 2]);
$alex = new Cases($db, ['id' => 3]);
$chris = new Cases($db, ['id' => 4, 'role' => 'admin']);
$inactive = new Cases($db, ['id' => 5]);

$id = $alex->save([
    'id' => '0', 'version' => 20, 'creator_id' => 4, 'archived' => true,
    'name' => '  Rack  ', 'category' => 'Ton', 'contents' => "- 2x Mikrofon\r\n- 4x Kabel",
]);
$case = $alex->get($id);
check($case['version'] === 1 && !$case['archived'] && $case['id'] === $id, 'initial case');
check($case['name'] === 'Rack' && $case['category'] === 'Ton' && $case['owner'] === '', 'printed fields');
check($case['contents'] === "- 2x Mikrofon\n- 4x Kabel", 'line endings');
check($case['creator_id'] === 3 && $case['creator_name'] === 'Alex' && $case['can_manage'], 'creator');
check($admin->get($id)['can_manage'] && $staff->get($id)['can_edit'], 'role permissions');
check(!$staff->get($id)['can_manage'] && $chris->listing() === [], 'restricted access');
denied(fn() => $chris->get($id));
denied(fn() => $chris->save($case));
denied(fn() => $inactive->save(['name' => 'Rack']));
denied(fn() => $staff->grants($id));
denied(fn() => $staff->share($id, 1, [4 => 'edit']));
denied(fn() => $staff->archive($id, 1, true));
denied(fn() => $alex->delete($id, 1));

// Saving and replacing the access list both require the current version.
$staff->save(['id' => (string) $id, 'version' => '1', 'owner' => 'Chris', 'name' => 'Neues Rack'] + $case);
denied(fn() => $chris->get($id));
denied(fn() => $alex->save($case));
denied(fn() => $admin->share($id, 1, [4 => 'edit']));
$alex->share($id, 2, [4 => 'view', 5 => '']);
check(!$chris->get($id)['can_edit'] && count($chris->listing()) === 1, 'read grant');
denied(fn() => $chris->save($chris->get($id)));
foreach ([[4 => 'manage'], [4 => 'edit', 5 => 'view'], [3 => 'view'], [99 => 'edit'], [4 => 'view', '+4' => 'edit']] as $invalid) {
    denied(fn() => $admin->share($id, 3, $invalid));
    check($admin->grants($id) === [4 => 'view'] && $alex->get($id)['version'] === 3, 'atomic grants');
}
$admin->share($id, 3, [4 => 'edit']);
check($chris->get($id)['can_edit'] && !$chris->get($id)['can_manage'], 'edit grant');
$chris->save($chris->get($id));
denied(fn() => $chris->share($id, 5, []));
denied(fn() => $alex->archive($id, 4, true));
$alex->archive($id, 5, true);
check($chris->listing() === [] && count($chris->listing(true)) === 1, 'archives visible');
check(!$admin->get($id)['can_edit'] && $staff->get($id)['archived'], 'read-only archive');
denied(fn() => $admin->save($admin->get($id)));
denied(fn() => $admin->share($id, 6, []));
denied(fn() => $chris->archive($id, 6, false));
denied(fn() => $staff->delete($id, 6));
$admin->archive($id, 6, false);
check($chris->get($id)['can_edit'], 'restore with grants');
$db->exec('UPDATE users SET active = 0 WHERE id = 4');
denied(fn() => $chris->get($id));
$alex->share($id, 7, []);
$db->exec('UPDATE users SET active = 1 WHERE id = 4');
denied(fn() => $chris->get($id));
$db->exec("UPDATE users SET role = 'freelancer' WHERE id = 2");
denied(fn() => $staff->save(['version' => 8] + $case));

// Imports are additive and can be rolled back together with a separate logo change.
$rows = [$case, ['name' => 'Äste'], ['name' => 'Kabel']];
$db->beginTransaction();
denied(fn() => $admin->import([$case, ['name' => '']]));
check($db->inTransaction() && count($admin->listing()) === 1, 'partial import rolled back');
check($admin->import($rows) === 3 && count($admin->listing()) === 4, 'nested import');
$db->rollBack();
check(count($admin->listing()) === 1, 'outer rollback');
$admin->import($rows);
check(array_column($admin->listing(), 'name') === ['Neues Rack', 'Rack', 'Äste', 'Kabel'], 'import order');
check(count($alex->listing()) === 1, 'imported records belong to importer');
$alex->share($id, 8, [4 => 'view']);
$admin->archive($id, 9, true);
denied(fn() => $admin->delete($id, 9));
$alex->delete($id, 10);
denied(fn() => $admin->get($id));
check($db->query('SELECT COUNT(*) FROM case_grants')->fetchColumn() === 0, 'cascaded grants');

foreach (['name' => 120, 'owner' => 120, 'category' => 80, 'contents' => 3000] as $key => $limit) {
    $valid = str_repeat('ä', $limit);
    $alex->save([$key => $valid] + ['name' => 'Box']);
    denied(fn() => $alex->save([$key => $valid . 'x'] + ['name' => 'Box']));
}
foreach (['', '  ', "a\0b", "a\nb", "\xff", ['Box']] as $bad) {
    denied(fn() => $admin->save(['name' => $bad]));
}
denied(fn() => $admin->save(['id' => 'bad', 'name' => 'Box']));
denied(fn() => $admin->save(['id' => 2, 'name' => 'Box']));
denied(fn() => $admin->import([]));
denied(fn() => $admin->import(array_fill(0, 501, $case)));
echo "Cases OK\n";
