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
    'id' => '0', 'version' => 20, 'creator_id' => 4, 'archived' => true, 'printed' => true,
    'name' => '  Rack  ', 'category' => 'Ton', 'contents' => "- 2x Mikrofon\r\n- 4x Kabel",
]);
$case = $alex->get($id);
check($case['version'] === 1 && !$case['archived'] && $case['id'] === $id, 'initial case');
check($case['printed'] === false, 'new cases always start unprinted');
check($case['name'] === 'Rack' && $case['category'] === 'Ton' && $case['owner'] === '', 'printed fields');
check($case['contents'] === "- 2x Mikrofon\n- 4x Kabel", 'line endings');
check($case['items'] === [
    ['quantity' => 2, 'description' => 'Mikrofon'],
    ['quantity' => 4, 'description' => 'Kabel'],
], 'legacy text as editable items');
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

// Bulk operations use the exact selection, including its original versions.
$before = $admin->listing();
$owned = $alex->save(['name' => 'Rack A']);
$shared = $chris->save(['name' => 'Rack B']);
$alex->share($owned, 1, [4 => 'view']);
$chris->share($shared, 1, [3 => 'edit']);
$selection = [['id' => $owned, 'version' => 2], ['id' => $shared, 'version' => 2]];

// Owner profiles change the printed identity only. Existing edit grants still apply.
$db->beginTransaction();
$db->exec("INSERT INTO owner_profiles(name, logo) VALUES ('Gast', X'01'), ('Tour', X'02')");
$profile = ['owner_profile_id' => '1', 'owner_profile_version' => '1'];
$new = ['name' => 'Tourcase', 'owner' => 'Falscher Name', 'items' => []];
$tour = $alex->save($profile + $new);
$linked = $alex->get($tour);
check($linked['owner'] === 'Gast' && $linked['owner_profile_id'] === 1 && $linked['owner_profile_version'] === 1,
    'resolve profile name and version');
check($linked['creator_id'] === 3 && !isset($linked['logo']), 'profile does not replace creator or include image');
denied(fn() => $inactive->save($profile + $new));
denied(fn() => $chris->save($profile + $chris->get($owned))); // Read-only grant.
denied(fn() => $alex->save(['id' => $tour, 'version' => 1] + $new)); // Outdated editor.
foreach ([['owner_profile_id' => '1'], ['owner_profile_id' => 0], ['owner_profile_id' => []],
          ['owner_profile_id' => 99, 'owner_profile_version' => 1], ['owner_profile_id' => 1, 'owner_profile_version' => 2]] as $bad) {
    denied(fn() => $alex->save($bad + $new));
}
$db->exec("UPDATE owner_profiles SET name = 'Gast GmbH', version = 2 WHERE id = 1");
denied(fn() => $alex->save($linked));
denied(fn() => $alex->save($profile + $alex->get($shared)));
check($alex->get($tour)['version'] === 1 && $alex->get($shared)['version'] === 2, 'reject stale profile atomically');
$current = $alex->get($tour);
check($current['owner'] === 'Gast GmbH' && $current['owner_profile_version'] === 2, 'current name and logo version');
$alex->save(['owner_profile_id' => 2, 'owner_profile_version' => 1] + $current);
$alex->archive($tour, 2, true);
check($alex->listing(true)[0]['owner'] === 'Tour', 'profile switch survives archiving');
try {
    $db->exec('DELETE FROM owner_profiles WHERE id = 2');
    throw new RuntimeException('Used profile removed');
} catch (PDOException $error) {
    check($error->getCode() === '23000', 'foreign key protects archived profile');
}
$alex->archive($tour, 3, false);
$alex->save(['owner_profile_id' => '', 'owner' => 'Manuell'] + $alex->get($tour));
$manual = $alex->get($tour);
check($manual['owner'] === 'Manuell' && $manual['owner_profile_id'] === null && $manual['owner_profile_version'] === null,
    'switch to manual owner');
$alex->save(['owner_profile_id' => 1, 'owner_profile_version' => 2] + $alex->get($shared));
check($chris->get($shared)['owner'] === 'Gast GmbH', 'edit grant can link a profile');
$alex->save(['owner_profile_id' => null, 'owner' => ''] + $alex->get($shared));
check($alex->get($shared)['owner'] === '' && $alex->get($shared)['owner_profile_id'] === null, 'restore default');
$alex->import([['owner' => 'Import'] + $current]);
$imported = $alex->get((int) $db->lastInsertId());
check($imported['owner'] === 'Import' && $imported['owner_profile_id'] === null, 'imports never link profiles');
$db->rollBack();

// Printing needs edit access only. Selection errors must also roll back earlier changes.
$db->beginTransaction();
denied(fn() => $alex->markPrinted([], true));
denied(fn() => $alex->markPrinted([$selection[0], $selection[0]], true));
denied(fn() => $chris->markPrinted(array_reverse($selection), true)); // A is view-only.
denied(fn() => $inactive->markPrinted($selection, true));
denied(fn() => $admin->markPrinted([$selection[0], ['id' => $shared, 'version' => 1]], true));
check(!$alex->get($owned)['printed'] && !$alex->get($shared)['printed'], 'print rollback');
check($alex->markPrinted($selection, true) === [
    ['id' => $owned, 'version' => 3, 'printed' => true],
    ['id' => $shared, 'version' => 3, 'printed' => true],
], 'mark own and editable cases together');
$printed = $chris->get($owned);
check($printed['printed'] === true && $printed['version'] === 3, 'print status visible to readers');
denied(fn() => $chris->markPrinted([$printed], false));
denied(fn() => $admin->markPrinted([$printed], true));
denied(fn() => $admin->markPrinted($selection, false));
$alex->save(['printed' => false, 'name' => 'Rack C'] + $printed);
$alex->archive($owned, 4, true);
check($alex->listing(true)[0]['printed'] === true, 'editing and archiving retain status');
denied(fn() => $admin->markPrinted([['id' => $owned, 'version' => 5]], false));
$alex->archive($owned, 5, false);
check($admin->markPrinted([['id' => $owned, 'version' => 6]], false) === [
    ['id' => $owned, 'version' => 7, 'printed' => false],
], 'reopen a restored case');
check($alex->get($owned)['printed'] === false && $alex->get($shared)['printed'] === true, 'reopen only selected');
$alex->import([$printed]);
check(array_column($alex->listing(), 'printed') === [false, true, false], 'imports start unprinted in insertion order');
$db->rollBack();

denied(fn() => $admin->bulk('unknown', $selection));
denied(fn() => $admin->bulk('archive', []));
denied(fn() => $admin->bulk('archive', [1 => $selection[0]]));
foreach ([null, [], ['id' => $shared], ['version' => 2], ['id' => true, 'version' => 2],
          ['id' => $shared, 'version' => 0], ['id' => (string)$owned, 'version' => 3],
          ['id' => $shared, 'version' => 1], ['id' => 99999, 'version' => 1]] as $invalid) {
    denied(fn() => $admin->bulk('archive', [$selection[0], $invalid]));
}
denied(fn() => $alex->bulk('archive', $selection)); // Edit access on B does not allow managing it.
denied(fn() => $admin->bulk('delete', $selection));
check($admin->listing(true) === [] && $alex->get($owned)['version'] === 2, 'archive rollback');
check($admin->bulk('archive', $selection) === 2 && $admin->listing() === $before, 'archive selected only');
$archived = [['id' => $owned, 'version' => 3], ['id' => $shared, 'version' => 3]];
denied(fn() => $alex->bulk('restore', $archived));
denied(fn() => $admin->bulk('restore', [$archived[0], $selection[1]]));
check(array_column($admin->listing(true), 'version') === [3, 3], 'restore rollback');
check($admin->bulk('restore', $archived) === 2 && $alex->get($shared)['can_edit'], 'restore with grants');
check($alex->bulk('archive', [['id' => $owned, 'version' => 4]]) === 1, 'creator may archive own case');
$mixed = [['id' => $owned, 'version' => 5], ['id' => $shared, 'version' => 4]];
denied(fn() => $admin->bulk('delete', $mixed)); // B is still active.
$chris->archive($shared, 4, true);
$final = [['id' => $owned, 'version' => 5], ['id' => $shared, 'version' => 5]];
denied(fn() => $admin->bulk('delete', $mixed)); // B has a newer version.
denied(fn() => $alex->bulk('delete', $final));
check($admin->grants($owned) === [4 => 'view'] && count($admin->listing(true)) === 2, 'rollback includes grants');
check($admin->bulk('delete', $final) === 2 && $admin->listing(true) === [], 'bulk delete');
check($admin->listing() === $before && !$db->query('SELECT COUNT(*) FROM case_grants')->fetchColumn(), 'bulk cascade');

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

// Upgrade a populated legacy schema without rewriting the contents, access list or version.
$legacy = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$legacy->exec(<<<'SQL'
    CREATE TABLE users(id INTEGER PRIMARY KEY, name TEXT, role TEXT, active INTEGER);
    INSERT INTO users VALUES (1, 'Anna', 'admin', 1), (2, 'Ben', 'freelancer', 1);
    CREATE TABLE cases (
        id INTEGER PRIMARY KEY, creator_id INTEGER, name TEXT, owner TEXT, category TEXT,
        contents TEXT, archived INTEGER DEFAULT 0, version INTEGER DEFAULT 1, updated_at TEXT
    );
    CREATE TABLE case_grants (case_id INTEGER, user_id INTEGER, permission TEXT);
    INSERT INTO case_grants VALUES(3, 2, 'edit');
    SQL);
$text = "- 1x Kabel\r\n• 2 × Mikrofon\n– 50cm Spule\n\n4x4 Matrix\n-10 dB\n- 10000x Länge";
$legacy->prepare("INSERT INTO cases(id,creator_id,name,owner,contents,version) VALUES(3,1,'Box','Bestand',?,7)")->execute([$text]);
Cases::upgrade($legacy);
Cases::upgrade($legacy);
$editor = new Cases($legacy, ['id' => 2]);
$original = $editor->get(3);
check($original['contents'] === $text && $original['version'] === 7 && $original['can_edit'], 'preserve legacy record');
check($original['owner'] === 'Bestand' && $original['owner_profile_id'] === null && $original['owner_profile_version'] === null,
    'legacy owner remains manual');
check($original['printed'] === false, 'legacy cases start unprinted');
check($legacy->query('SELECT items FROM cases')->fetchColumn() === null, 'upgrade leaves legacy items untouched');
check(array_column($original['items'], 'quantity') === [1, 2, null, null, null, null], 'parse quantities conservatively');
check(array_column($original['items'], 'description') === [
    'Kabel', 'Mikrofon', '50cm Spule', '4x4 Matrix', '-10 dB', '10000x Länge',
], 'preserve models and measurements');

// Equal descriptions can have different quantities. A literal leading "2x" stays part of the name.
$cable = ['quantity' => 1, 'description' => 'Kabel'];
$literal = ['quantity' => null, 'description' => '2x Eingang'];
$items = [$literal, $cable, ['quantity' => 9999, 'description' => 'Kabel']];
$editor->save(['items' => $items] + $original);
$changed = $editor->listing()[0];
check($changed['items'] === $items && $changed['version'] === 8, 'structured array is authoritative');
check($changed['contents'] === "- 2x Eingang\n- 1x Kabel\n- 9999x Kabel", 'print format');
denied(fn() => $editor->save($original));
denied(fn() => $editor->save(['id' => 3, 'version' => 8, 'name' => 'Box']));
denied(fn() => $editor->save(['id' => 3, 'version' => 8, 'name' => 'Box', 'contents' => null]));
$editor->save(['items' => array_reverse($items)] + $changed);
check($editor->get(3)['items'] === array_reverse($items), 'reordered items persist');
$editor->save(['items' => []] + $editor->get(3));
check($editor->get(3)['items'] === [] && $editor->get(3)['contents'] === '', 'intentional empty list');

foreach ([null, '[]', [1 => $cable], [null], [['description' => 'A']], [['quantity' => 2]], array_fill(0, 101, $cable)] as $invalid) {
    denied(fn() => $editor->save(['items' => $invalid] + $editor->get(3)));
}
foreach ([-1, 0, 10000, 1.5, '2', true, []] as $quantity) {
    denied(fn() => $editor->save(['items' => [['quantity' => $quantity] + $cable]] + $editor->get(3)));
}
foreach (['', " \u{00a0}", "a\nb", "\x00", "\xff", "\u{2028}", null, [], 1, str_repeat('ä', 3001)] as $bad) {
    denied(fn() => $editor->save(['items' => [['description' => $bad] + $cable]] + $editor->get(3)));
}
denied(fn() => $editor->save(['items' => array_fill(0, 2, ['description' => str_repeat('ä', 1500)] + $cable)] + $editor->get(3)));
check($editor->get(3)['version'] === 10, 'invalid updates do not change the case');
$entry = ['name' => 'Kabelbox', 'items' => $items];
denied(fn() => $editor->import([$entry, ['items' => [[]]] + $entry]));
check(count($editor->listing()) === 1, 'reject incomplete import atomically');
$editor->import([$entry, ['name' => 'Leer', 'items' => []]]);
check(array_column($editor->listing(), 'items') === [[], $items, []], 'structured import order');

// Upgrade a schema that already has structured items, but no print status.
$previous = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$previous->exec("CREATE TABLE cases (items TEXT, version INTEGER); INSERT INTO cases VALUES ('[]', 8)");
Cases::upgrade($previous);
check($previous->query('SELECT items, version, printed FROM cases')->fetch(PDO::FETCH_NUM) === ['[]', 8, 0],
    'upgrade adds just the missing print status');
$previous->exec('UPDATE cases SET printed = 1');
Cases::upgrade($previous);
check($previous->query('SELECT printed FROM cases')->fetchColumn() === 1, 'repeated upgrade keeps print status');

echo "Cases OK\n";
