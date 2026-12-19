"""Exercise an isolated first install and real requests with two cookie jars."""
import html
import json
import os
import re
import shutil
import socket
import subprocess
import tempfile
import time
from http.cookiejar import CookieJar
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode
from urllib.request import build_opener, HTTPCookieProcessor

ROOT = Path(__file__).resolve().parents[1]
PASSWORD = 'Test-Passwort-01'


class Client:
    def __init__(self, base):
        self.base = base
        self.opener = build_opener(HTTPCookieProcessor(CookieJar()))
        self.csrf = ''

    def request(self, route='', status=200, **values):
        data = urlencode({'csrf': self.csrf, **values}).encode() if values else None
        try:
            response = self.opener.open(self.base + route, data, timeout=5)
        except HTTPError as exc:
            response = exc
        with response:
            text = response.read().decode()
            assert response.status == status, (route, response.status, text[:120])
            token = re.search(r'name="csrf" value="([a-f0-9]{64})"', text)
            if token:
                self.csrf = token[1]
            return text

    def cases(self):
        data = re.search(r'id="library">([^<]+)</script>', self.request())
        return json.loads(data[1])['cases']


def exercise(base):
    admin, crew = Client(base), Client(base)
    assert 'einrichten' in admin.request()
    admin.request('install.php', action='install', company_name='Demo', name='Admin',
                  email='admin@example.org', password=PASSWORD, repeat=PASSWORD)
    assert 'einrichten' not in crew.request('install.php')
    admin.request(action='login', email='admin@example.org', password=PASSWORD)
    admin.request(status=403, action='save', csrf='wrong', name='invalid')
    assert not admin.cases()
    form = {'action': 'save', 'name': 'Licht </script>', 'contents': '2x Bühnenfluter\n1x Kabel'}
    case = json.loads(admin.request(**form))['case']
    assert admin.cases()[0]['contents'] == form['contents']
    assert html.escape(form['name']) in admin.request('index.php?page=share&case=1')
    admin.request('index.php?page=team', action='add_user', name='Crew',
                  email='crew@example.org', role='freelancer', password=PASSWORD)
    crew.request(action='login', email='crew@example.org', password=PASSWORD)
    crew.request('index.php?page=system', status=403)
    assert crew.cases() == []
    admin.request(action='share', id=case['id'], version=case['version'], **{'grants[2]': 'view'})
    shared = crew.cases()[0]
    assert not shared['can_edit'] and not shared['can_manage']
    crew.request(status=422, id=shared['id'], version=shared['version'], **form)
    admin.request(action='share', id=case['id'], version=shared['version'], **{'grants[2]': 'edit'})
    shared = crew.cases()[0]
    updated = json.loads(crew.request(id=shared['id'], version=shared['version'], **form))['case']
    assert updated['can_edit'] and not updated['can_manage']
    admin.request(status=422, id=shared['id'], version=shared['version'], **form)
    crew.request(status=422, action='archive', id=shared['id'], version=updated['version'])
    admin.request(action='archive', id=shared['id'], version=updated['version'])
    assert not crew.cases() and not admin.cases()
    assert 'Anmelden' in admin.request(action='logout')
    assert 'id="library"' not in admin.request()


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as folder:
        root = Path(folder)
        for directory in ['app', 'public']:
            shutil.copytree(ROOT / directory, root / directory)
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
                log.seek(0)
                assert not re.search(r'PHP (Warning|Notice|Fatal error|Deprecated)', log.read())
                print('Installation, HTTP permissions, validation and persistence OK')
            finally:
                process.terminate()
                process.wait(timeout=5)
