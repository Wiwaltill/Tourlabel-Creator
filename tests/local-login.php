<?php
declare(strict_types=1);
require __DIR__ . '/../app/local-login.php';
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function rejected(callable $run): void { try { $run(); } catch (InvalidArgumentException $e) { return; } throw new RuntimeException('Invalid username accepted'); }
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA foreign_keys = ON');
$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT, active INTEGER, password_hash TEXT)');
$db->exec("INSERT INTO users VALUES (1,'Alex@Example.test',1,'hash-one'),(2,'other@example.test',1,'hash-two'),(3,'inactive@example.test',0,'hash-three')");
check(PortalLocalLogin\account($db, ' ALEX@example.test ')['id'] === 1, 'Existing mixed-case email login');
check(PortalLocalLogin\username($db, 1) === '', 'Migration keeps existing accounts email-only');
PortalLocalLogin\saveUsername($db, 1, ' Alex.Name ');
foreach (['alex.name', ' ALEX.NAME ', 'alex@example.test'] as $identifier) {
    $account = PortalLocalLogin\account($db, $identifier);
    check($account['id'] === 1 && $account['password_hash'] === 'hash-one', 'Both identifiers resolve to same credentials');
}
rejected(fn() => PortalLocalLogin\saveUsername($db, 2, 'alex.name'));
check(PortalLocalLogin\username($db, 1) === 'alex.name' && PortalLocalLogin\username($db, 2) === '', 'Duplicate must not overwrite owner');
foreach (['ab','bad name','a@example.test',str_repeat('a',65),['bad']] as $value) rejected(fn() => PortalLocalLogin\saveUsername($db, 1, $value));
PortalLocalLogin\saveUsername($db, 3, 'inactive');
foreach (['inactive','inactive@example.test','unknown',"' OR 1=1 --",[],null,'',str_repeat('a',255)] as $identifier) check(PortalLocalLogin\account($db,$identifier) === null, 'Inactive and invalid identifiers rejected');
PortalLocalLogin\saveUsername($db, 1, 'renamed');
check(PortalLocalLogin\account($db, 'alex.name') === null && PortalLocalLogin\account($db, 'renamed')['id'] === 1, 'Rename takes immediate effect');
PortalLocalLogin\saveUsername($db, 1, '');
check(PortalLocalLogin\account($db, 'renamed') === null && PortalLocalLogin\account($db,'alex@example.test')['id'] === 1, 'Removing username preserves email');
$db->exec('DELETE FROM users WHERE id=3');
check(PortalLocalLogin\username($db, 3) === '', 'Deletion cascades before an account ID can be reused');
PortalLocalLogin\saveUsername($db, 2, 'inactive');
check(PortalLocalLogin\account($db,'inactive')['id'] === 2, 'Deleted accounts do not reserve usernames');
echo "Local username/email regression checks passed.\n";
