"""Exercise an isolated first install and real requests with separate cookie jars."""
import html
import json
import os
import re
import shutil
import socket
import sqlite3
import struct
import subprocess
import tempfile
import time
import zlib
from http.cookiejar import CookieJar
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode
from urllib.request import build_opener, HTTPCookieProcessor, Request

ROOT = Path(__file__).resolve().parents[1]
PASSWORD = 'Test-Passwort-01'


class Client:
    def __init__(self, base):
        self.base = base
        self.opener = build_opener(HTTPCookieProcessor(CookieJar()))
        self.csrf = ''

    def request(self, route='', status=200, upload=None, **values):
        fields = {'csrf': self.csrf, **values}
        request = Request(self.base + route)
        if upload:
            field, image = upload
            parts = [f'Content-Disposition: form-data; name="{key}"\r\n\r\n{value}'.encode()
                     for key, value in fields.items()]
            parts.append(f'Content-Disposition: form-data; name="{field}"; filename="test.png"\r\n'
                         'Content-Type: image/png\r\n\r\n'.encode() + image)
            request.data = b'--logo-test\r\n' + b'\r\n--logo-test\r\n'.join(parts) + b'\r\n--logo-test--\r\n'
            request.add_header('Content-Type', 'multipart/form-data; boundary=logo-test')
        elif values:
            request.data = urlencode(fields).encode()
        try:
            response = self.opener.open(request, timeout=5)
        except HTTPError as exc:
            response = exc
        with response:
            text = response.read().decode()
            assert response.status == status, (route, response.status, text[:120])
            token = re.search(r'name="csrf" value="([a-f0-9]{64})"', text)
            if token:
                self.csrf = token[1]
            return text

    def library(self, archived=False):
        route = 'index.php?page=archive' if archived else ''
        data = re.search(r'id="library">([^<]+)</script>', self.request(route))
        return json.loads(data[1])

    def cases(self, archived=False):
        return self.library(archived)['cases']

    def check_png(self, route, image):
        with self.opener.open(self.base + route, timeout=5) as response:
            assert response.headers['Content-Type'] == 'image/png' and response.read() == image


def png(width, height):
    # A complete one-bit grayscale PNG keeps even the 40 MP boundary fixture small.
    def chunk(kind, data):
        return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data))

    header = struct.pack('>IIBBBBB', width, height, 1, 0, 0, 0, 0)
    pixels = zlib.compress(bytes((1 + (width + 7) // 8) * height))
    return b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', header) + chunk(b'IDAT', pixels) + chunk(b'IEND', b'')


def exercise_logos(admin):
    design = dict(action='design', company_name='Demo', primary_color='#123456', header_color='#123456',
                  theme='system')

    def upload(field, image, owner):
        return admin.request('index.php?page=system', upload=(field, image), print_owner=owner, **design)

    def check_logo(key, image, owner):
        library = admin.library()
        assert library['owner'] == owner and library['logo'].endswith('&key=' + key)
        admin.check_png(library['logo'], image)

    local, override = png(8000, 5000), png(7330, 4121)
    assert 'alert-success' in upload('local', local, 'Firma')
    check_logo('local', local, 'Firma')
    assert 'alert-success' in upload('print', override, 'Druck')
    check_logo('print', override, 'Druck')
    for rejected, reason in ((png(8000, 5001), '40 Megapixel'), (png(8193, 1), '8.192 Pixel'),
                             (b'no PNG', 'gültiges Bild')):
        response = upload('print', rejected, 'Fehler')
        assert 'alert-danger' in response and reason in response
        check_logo('print', override, 'Druck')
    admin.request('index.php?page=system', remove_print=1, **design)
    check_logo('local', local, 'Demo')


def exercise_owner_profiles(admin, crew, staff):
    system = 'index.php?page=system'
    original = admin.library()
    image = png(40, 20)
    create = dict(action='save_owner_profile', name='Tour Süd')
    for member in (crew, staff):
        member.request(system, status=403, upload=('logo', image), **create)
        member.request(action='create_owner_profile', name='Privat', upload=('logo', image), status=422)
    assert 'alert-danger' in admin.request(system, **create)
    assert not admin.library()['profiles']
    assert 'alert-success' in admin.request(system, upload=('logo', image), **create)
    profile, = crew.library()['profiles']
    assert profile['name'] == create['name'] and profile['logo'] != original['logo']
    Client(admin.base).request(profile['logo'], status=404)
    staff.check_png(profile['logo'], image)

    # The server resolves the selected name. A manual field never overrides a profile.
    linked = dict(action='save', items='[]', owner_profile_id=profile['id'],
                  owner_profile_version=profile['version'])
    first = json.loads(crew.request(name='Pult', owner='Ignorieren', **linked))['case']
    second = json.loads(crew.request(name='Rack', **linked))['case']
    assert first['owner'] == profile['name'] and first['owner_profile_id'] == profile['id']
    crew.request(action='archive', id=second['id'], version=second['version'])
    archived = crew.cases(archived=True)[-1]
    edit = dict(action='save_owner_profile', id=profile['id'], version=profile['version'])
    replacement = png(80, 20)
    assert 'alert-success' in admin.request(system, upload=('logo', replacement), name='Kunde', **edit)
    assert 'alert-danger' in admin.request(system, name='Veraltet', **edit)
    crew.request(status=422, name='Veraltetes Profil', **linked)
    updated, = crew.library()['profiles']
    crew.check_png(updated['logo'], replacement)
    crew.request(profile['logo'], status=404)
    active = crew.cases()[-1]
    history = crew.cases(archived=True)[-1]
    for old, new in ((first, active), (archived, history)):
        assert old['id'] == new['id'] and new['version'] > old['version']
        assert new['owner'] == 'Kunde' and new['owner_profile_version'] == updated['version']

    # Even a single archived reference must prevent removal.
    def detach(row, owner):
        result = json.loads(crew.request(action='save', id=row['id'], version=row['version'], items='[]',
                                         name=row['name'], owner_profile_id='', owner=owner))['case']
        assert result['owner_profile_id'] is None and result['owner'] == owner

    detach(active, 'Manuell')
    delete = dict(action='delete_owner_profile', id=updated['id'], version=updated['version'])
    assert 'alert-danger' in admin.request(system, **delete)
    crew.check_png(updated['logo'], replacement)
    crew.request(action='restore', id=history['id'], version=history['version'])
    detach(crew.cases()[-1], '')
    staff.request(system, status=403, **delete)
    assert 'alert-success' in admin.request(system, **delete)
    admin.request(updated['logo'], status=404)
    after = admin.library()
    assert not after['profiles'] and after['owner'] == original['owner'] and after['logo'] == original['logo']
    assert after['cases'][:-2] == original['cases']

    # Creating a profile from the case editor must leave the case draft alone.
    inline = dict(action='create_owner_profile', name='Tour Nord', upload=('logo', image))
    added = json.loads(admin.request(**inline))['profile']
    assert added['id'] != profile['id'] and crew.library()['profiles'] == [added]
    admin.request(status=422, **inline)
    assert admin.cases() == after['cases']
    assert 'alert-success' in admin.request(system, action='save_owner_profile', id=added['id'],
                                            version=added['version'], name='Tour Nord II')
    renamed, = staff.library()['profiles']
    assert renamed['name'] == 'Tour Nord II'
    staff.check_png(renamed['logo'], image)


def exercise_items(admin, crew, staff):
    defaults = admin.library()['catalog']
    assert {'description': 'Kaltgerätekabel', 'quantity': 1} in defaults['items']
    template = {'description': 'XLR 10 m', 'quantity': 3}
    create = dict(action='save_template', index='new', version=defaults['version'], **template)
    rows = [
        {'name': 'Kabelbox', 'items': [template, {'quantity': 1, 'description': 'Prüfgerät'}]},
        {'name': 'Zubehör', 'owner': 'Gast', 'items': [{'quantity': None, 'description': 'Set'}]},
    ]
    for member in (crew, staff):
        assert member.library()['catalog'] == defaults
        member.request('index.php?page=import', status=403)
        member.request(action='import_pdf', cases=json.dumps(rows), status=422)
        member.request(status=422, **create)
        member.request(action='delete_template', version=defaults['version'], index=0, status=422)
    assert admin.library()['catalog'] == defaults and not admin.cases()

    created = json.loads(admin.request(**create))['catalog']
    index = len(defaults['items'])
    assert created['items'][index] == template and created['version'] == defaults['version'] + 1
    assert crew.library()['catalog'] == created
    admin.request(action='delete_template', version=defaults['version'], index=index, status=422)
    admin.request(action='save_template', version=created['version'], index='new', status=422, **template)
    assert admin.library()['catalog'] == created

    # The browser sends reviewed rows, never the source PDF. A bad second row must roll back the first.
    assert 'id="pdf-files"' in admin.request('index.php?page=import')
    broken = {'name': 'Ungültig', 'items': [{'quantity': 0, 'description': 'Kabel'}]}
    admin.request(action='import_pdf', cases=json.dumps([rows[0], broken]), status=422)
    assert not admin.cases()
    result = json.loads(admin.request(action='import_pdf', cases=json.dumps(rows)))
    assert result['count'] == 2 and not crew.cases()
    first, second = staff.cases()
    assert first['printed'] is False and second['printed'] is False
    assert first['items'] == rows[0]['items'] and second['items'] == rows[1]['items']
    assert second['owner'] == 'Gast' and admin.library()['owner'] == 'Demo'

    # Editing or deleting a template must not change previously saved items.
    revised = {'description': 'XLR 20 m', 'quantity': 5}
    edited = json.loads(admin.request(action='save_template', index=index, version=created['version'],
                                      **revised))['catalog']
    assert edited['items'][index] == revised and edited['version'] == created['version'] + 1
    admin.request(action='save_template', index=index, version=created['version'], status=422, **template)
    assert staff.library()['catalog'] == edited
    deleted = json.loads(admin.request(action='delete_template', index=index, version=edited['version']))['catalog']
    assert deleted['items'] == defaults['items'] and deleted['version'] == edited['version'] + 1
    assert admin.library()['catalog'] == deleted and staff.cases()[0]['items'] == first['items']

    reordered = [first['items'][1], dict(template, quantity=7)]
    edit = dict(action='save', id=first['id'], version=first['version'], name=first['name'])
    staff.request(status=422, **edit)
    staff.request(status=422, items='{}', **edit)
    saved = json.loads(staff.request(items=json.dumps(reordered), **edit))['case']
    assert saved['items'] == reordered and saved['version'] == first['version'] + 1
    assert admin.cases()[0]['items'] == reordered
    assert staff.cases()[0]['contents'] == '- 1x Prüfgerät\n- 7x XLR 10 m'


def selection(rows):
    return json.dumps([{'id': row['id'], 'version': row['version']} for row in rows])


def exercise_bulk(admin, crew, staff):
    def numbered_names(client):
        names = json.loads(client.request(action='numbered_names'))['names']
        assert all(set(row) == {'name'} for row in names)
        return {row['name'] for row in names}

    def bulk(client, action, rows, status=200):
        result = json.loads(client.request(action=action, cases=selection(rows), status=status))
        if status == 200:
            assert result['count'] == len(rows) and result['message']
            if action in ('bulk_printed', 'bulk_unprinted'):
                assert result['updates'] == [
                    {'id': row['id'], 'version': row['version'] + 1, 'printed': action == 'bulk_printed'}
                    for row in rows
                ]
        else:
            assert result['error']

    original = admin.cases()
    history = admin.cases(archived=True)
    staff.request(action='save', name='Koffer A1', items='[]')
    crew.request(action='save', name='Koffer B', items='[]')
    active = admin.cases()
    pair = active[-2:]
    first, second = staff.cases()[-2:]
    assert first['can_manage'] and second['can_edit'] and not second['can_manage']

    # A permitted first change must be rolled back if the next case is off limits.
    admin.request(action='bulk_archive', cases=selection(pair), csrf='wrong', status=403)
    admin.request(action='bulk_printed', cases=selection(pair), csrf='wrong', status=403)
    bulk(crew, 'bulk_printed', pair[::-1], 422)
    bulk(staff, 'bulk_archive', pair, 422)
    bulk(crew, 'bulk_archive', pair[::-1], 422)
    bulk(admin, 'bulk_delete', pair, 422)
    bulk(admin, 'bulk_archive', [], 422)
    bulk(admin, 'bulk_archive', [first, first], 422)
    assert admin.cases() == active and admin.cases(archived=True) == history

    # Editors can mark cases even without archive rights. A later edit invalidates the batch.
    bulk(staff, 'bulk_printed', pair)
    printed = admin.cases()[-2:]
    assert all(row['printed'] is True for row in printed)
    edited = json.loads(crew.request(action='save', id=second['id'], version=printed[1]['version'],
                                     name='Koffer B2', items='[]'))['case']
    assert edited['printed'] is True
    bulk(admin, 'bulk_unprinted', printed, 422)
    assert all(row['printed'] is True for row in admin.cases()[-2:])
    bulk(crew, 'bulk_unprinted', [edited])
    pair = admin.cases()[-2:]
    assert pair[0]['printed'] is True and pair[1]['printed'] is False
    names = {'Koffer A1', 'Koffer B2'}
    assert numbered_names(admin) & names == names
    assert numbered_names(crew) & names == {'Koffer B2'}

    bulk(admin, 'bulk_archive', pair)
    archived = admin.cases(archived=True)
    assert admin.cases() == original and archived[:-2] == history
    assert numbered_names(admin) & names == names
    assert numbered_names(crew) & names == {'Koffer B2'}
    for old, new in zip(pair, archived[-2:]):
        assert new['id'] == old['id'] and new['archived'] and new['version'] == old['version'] + 1
        assert new['printed'] is old['printed']
    bulk(admin, 'bulk_unprinted', [archived[-2]], 422)
    bulk(staff, 'bulk_restore', archived[-2:], 422)
    bulk(admin, 'bulk_restore', archived[-2:])
    restored = admin.cases()[-2:]
    assert [row['id'] for row in restored] == [row['id'] for row in pair]
    assert restored[0]['printed'] is True and restored[1]['printed'] is False
    assert admin.cases(archived=True) == history

    bulk(admin, 'bulk_archive', restored)
    latest = admin.cases(archived=True)
    bulk(staff, 'bulk_delete', latest[-2:], 422)
    # The second version is stale after the restore and second archive.
    bulk(admin, 'bulk_delete', [latest[-2], archived[-1]], 422)
    assert admin.cases(archived=True) == latest
    bulk(admin, 'bulk_delete', latest[-2:])
    assert admin.cases() == original and admin.cases(archived=True) == history
    assert numbered_names(admin).isdisjoint(names)


def exercise_portal_notice(base, root):
    # Simulate the web server's HTTPS flag only in the temporary site's test entry point.
    (root / 'public' / 'notify-test.php').write_text(
        "<?php $_SERVER['HTTPS'] = 'on'; require __DIR__ . '/portal-sync.php';")
    signed_out = Client(base)
    signed_out.request()
    signed_out.request(action='logout')
    issuer, client, token = 'https://portal.example.org/', 'a' * 64, 'b' * 64
    event = dict(issuer=issuer, client_id=client, event='c' * 64)
    portal = dict(issuer=issuer, client_id=client, enabled=True, revision='test')
    subscription = dict(token=token, revision='test', registered=True)
    db = sqlite3.connect(root / 'storage' / 'tourlabels.sqlite', isolation_level=None)
    db.executemany('INSERT INTO settings(key,value) VALUES (?,?)',
                   [('portal', json.dumps(portal)), ('portal_notify', json.dumps(subscription))])
    logout_page = signed_out.request('index.php?page=login')
    assert 'Erneut anmelden' in logout_page and 'Überall abmelden' in logout_page and 'page=logout' in logout_page
    assert 'name="password"' not in logout_page
    members = db.execute('SELECT id,role,active FROM users ORDER BY id').fetchall()
    opener = build_opener()

    def send(status, route='notify-test.php', key=token, data=event, mime='application/json'):
        request = Request(base + route, json.dumps(data).encode(), {'Content-Type': mime, 'X-Portal-Notify': key})
        try:
            response = opener.open(request, timeout=5)
        except HTTPError as exc:
            response = exc
        with response:
            assert response.status == status and not response.read()
            assert 'Set-Cookie' not in response.headers

    Client(base).request('portal-sync.php', status=405)
    send(403, route='portal-sync.php')
    send(415, mime='text/plain')
    send(403, key='d' * 64)
    send(403, data=dict(event, issuer='https://other.example.org/'))
    send(403, data=dict(event, client_id='f' * 64))
    send(403, data=dict(event, event='invalid'))
    assert not db.execute("SELECT value FROM settings WHERE key='portal_notice'").fetchone()
    send(202)
    send(202)
    notice = db.execute("SELECT value FROM settings WHERE key='portal_notice'").fetchone()
    assert json.loads(notice[0]) == {'event': event['event'], 'pending': True}
    assert db.execute('SELECT id,role,active FROM users ORDER BY id').fetchall() == members
    db.close()


def exercise(base):
    admin, crew = Client(base), Client(base)
    assert 'einrichten' in admin.request()
    admin.request('install.php', action='install', company_name='Demo', name='Admin',
                  email='admin@example.org', password=PASSWORD, repeat=PASSWORD)
    assert 'einrichten' not in crew.request('install.php')
    admin.request(action='login', email='admin@example.org', password=PASSWORD)
    updater = admin.request('index.php?page=updates')
    assert 'data-suite-updater' in updater and 'Auf Updates prüfen' in updater
    assert 'index.php?page=updates' in admin.request()
    denied = admin.request('index.php?page=updates', suite_action='install', confirmed='0')
    assert 'Bitte die Updateinstallation bestätigen.' in denied
    admin.request(status=403, action='save', csrf='wrong', name='invalid')
    assert not admin.cases()
    form = {'action': 'save', 'name': 'Licht </script>', 'contents': '2x Bühnenfluter\n1x Kabel'}
    case = json.loads(admin.request(**form))['case']
    assert case['printed'] is False
    assert admin.cases()[0]['contents'] == form['contents']
    assert html.escape(form['name']) in admin.request('index.php?page=share&case=1')
    admin.request('index.php?page=team', action='add_user', name='Crew',
                  email='crew@example.org', role='freelancer', password=PASSWORD)
    crew.request(action='login', email='crew@example.org', password=PASSWORD)
    crew.request('index.php?page=system', status=403)
    crew.request('index.php?page=updates', status=403)
    crew.request('index.php?page=updates', status=403, suite_action='install', confirmed='1')
    assert crew.cases() == []
    admin.request(action='share', id=case['id'], version=case['version'], **{'grants[2]': 'view'})
    shared = crew.cases()[0]
    assert not shared['can_edit'] and not shared['can_manage']
    crew.request(status=422, id=shared['id'], version=shared['version'], **form)
    crew.request(status=422, action='bulk_printed', cases=selection([shared]))
    admin.request(action='share', id=case['id'], version=shared['version'], **{'grants[2]': 'edit'})
    shared = crew.cases()[0]
    updated = json.loads(crew.request(id=shared['id'], version=shared['version'], **form))['case']
    assert updated['can_edit'] and not updated['can_manage']
    admin.request(status=422, id=shared['id'], version=shared['version'], **form)
    crew.request(status=422, action='archive', id=shared['id'], version=updated['version'])
    admin.request(action='archive', id=shared['id'], version=updated['version'])
    assert not crew.cases() and not admin.cases()
    admin.request('index.php?page=team', action='add_user', name='Team',
                  email='team@example.org', role='user', password=PASSWORD)
    staff = Client(base)
    staff.request()
    staff.request(action='login', email='team@example.org', password=PASSWORD)
    exercise_items(admin, crew, staff)
    exercise_bulk(admin, crew, staff)
    exercise_logos(admin)
    exercise_owner_profiles(admin, crew, staff)
    assert 'Anmelden' in admin.request(action='logout')
    assert 'id="library"' not in admin.request()


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as folder:
        root = Path(folder)
        for directory in ['app', 'public']:
            shutil.copytree(ROOT / directory, root / directory)
        shutil.copyfile(ROOT / 'portal-version.json', root / 'portal-version.json')
        (root / 'storage').mkdir()
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            origin = '127.0.0.1:' + str(sock.getsockname()[1])
        with (root / 'server.log').open('w+') as log:
            process = subprocess.Popen([os.environ.get('PHP', 'php'), '-S', origin, '-t', 'public'],
                                       cwd=root, stdout=log, stderr=log)
            try:
                base = 'http://' + origin + '/'
                for attempt in range(50):
                    try:
                        Client(base).request()
                        break
                    except URLError:
                        if process.poll() is not None or attempt == 49:
                            raise
                        time.sleep(.1)
                exercise(base)
                exercise_portal_notice(base, root)
                log.seek(0)
                assert not re.search(r'PHP (Warning|Notice|Fatal error|Deprecated)', log.read())
                print('Installation, HTTP permissions, validation and persistence OK')
            finally:
                process.terminate()
                process.wait(timeout=5)
