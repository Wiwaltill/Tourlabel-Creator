# Tourlabel Creator

Tourlabels für Flightcases im Browser erstellen, im Team pflegen und als druckfertige A4-PDFs herunterladen. Auf jedem Bogen ist Platz für zwei Labels mit **178 × 127 mm**. Die App läuft auf PHP-Webspace mit SQLite, wahlweise eigenständig oder mit dem Produktionsportal.

## Installation

1. PHP **8.2 oder neuer** mit `pdo_sqlite`, `mbstring` und Sessions bereitstellen. Für Single Sign-on zusätzlich PHP-cURL, `dns_get_record` und ausgehendes HTTPS zum öffentlichen Portal auf Port 443 erlauben.
2. Die Anwendung inklusive der versteckten Dateien hochladen. Bei Hetzner in konsoleH das Zielverzeichnis der Domain auf **`public/`** setzen. `app/` und `storage/` müssen außerhalb des öffentlich erreichbaren Verzeichnisses liegen. PHP braucht Schreibrechte in `storage/`. Bei einer manuellen Übertragung den Ordner bei Bedarf anlegen.
3. HTTPS einrichten. Ein vorgeschalteter Reverse Proxy muss die externe Domain beibehalten und am Webserver für sichere Verbindungen `HTTPS=on` an PHP melden. Die App verwendet keine beliebigen Forwarded-Header.
4. Die endgültige HTTPS-Adresse öffnen und sofort Firmenname, Name, E-Mail und Passwort des ersten lokalen Admins hinterlegen. Bis zur Einrichtung den Zugriff auf die Installation beschränken. Die App speichert die Basisadresse und legt `storage/tourlabels.sqlite` an. Ein erneuter Aufruf von `install.php` überschreibt keine Einrichtung.
5. Als Admin anmelden und unter **System** Firmenlogo und Farben wählen oder das Produktionsportal verbinden. Unter **Team** lokale Zugänge anlegen und Rollen vergeben.

Alle Bibliotheken und Schriften werden lokal ausgeliefert. Die Anwendung benötigt weder Composer noch einen Buildschritt oder externen PDF-Dienst. Ein aktueller Browser mit JavaScript ist erforderlich. Der Webserver muss `.mjs` als JavaScript ausliefern.

Für eine separate lokale Testinstallation genügt im Projektordner `php -S 127.0.0.1:8080 -t public`. Nur der PHP-Entwicklungsserver erlaubt lokale HTTP-Aufrufe über die Loopback-Adresse. Für den Produktivbetrieb eine frische Installation mit der endgültigen HTTPS-Adresse verwenden.

## Produktionsportal verbinden

1. Unter **System → Single Sign-on** die Start- und Rücksprungadresse ablesen. Bei einer Installation unter `https://labels.example.org/tour/` lautet die Rücksprungadresse `https://labels.example.org/tour/portal-login`.
2. Im Produktionsportal unter **System → Dienste koppeln** einen Dienst mit dieser Startadresse anlegen und die Rücksprungadresse vergleichen. Unter **Team → Freigegebene Konten** die gewünschten Konten freigeben, einschließlich der Admins.
3. Portal-Adresse, Dienst-ID und Kopplungsschlüssel in Tourlabel Creator eintragen, die gewünschten Optionen aktivieren und **Verbindung prüfen und speichern** wählen. Die Portal-Adresse muss exakt der vom Portal ausgegebenen Adresse entsprechen, inklusive eines möglichen Unterpfads und `index.php`.
4. Unter **Team** dem eigenen Portalkonto die passende Rolle zuweisen. Das erste lokale Administratorkonto bleibt als Notfallzugang erhalten. Durch die Kopplung werden gleichnamige lokale Konten und Portalkonten nicht zusammengelegt.
5. Die Dienstekachel im Portal in einem zweiten Browserfenster prüfen. Bei aktivem SSO startet der normale Einstieg direkt die Portalanmeldung. Die lokale Anmeldung bleibt unter `index.php?page=login&local=1` erreichbar.

Apache 2.4 benötigt `mod_rewrite` und die Freigabe der Regeln in `public/.htaccess`. Bei Nginx den Callback intern auf den PHP-Einstieg abbilden, beispielsweise im Domainstamm mit folgender Regel und der bestehenden PHP-FPM-Konfiguration.

```nginx
location = /portal-login {
    rewrite ^ /portal-login.php last;
}
```

Bei einer Unterordnerinstallation beide Pfade um den Unterordner ergänzen. Query-Parameter müssen erhalten bleiben. Die Zugriffsprotokolle des Servers für diese Route ohne Query-Parameter konfigurieren.

Die Kopplung verwendet **Produktionsportal API v1**. Vor dem Speichern prüft die App Discovery, Aussteller, Dienst-ID und Rücksprungadresse. Auch zur Schlüsselrotation dient das Formular unter System. Eine Änderung der Portal-Adresse oder Dienst-ID erfordert eine neue Schlüsseleingabe. Bei einem Ausfall lässt sich die Kopplung mit dem lokalen Admin auch ohne Portalverbindung entfernen.

Portalidentitäten werden über Aussteller und unveränderliche Konto-ID zugeordnet. Neue Freigaben werden beim Anmelden und beim Aufruf von Team übernommen. Der automatische Teamabgleich läuft höchstens einmal pro Minute. Die eigene Rolle wird in der App verwaltet. Die App prüft die Portalfreigabe bei weiteren Anfragen nach spätestens 60 Sekunden erneut. Ein Entzug oder eine fehlgeschlagene Bestätigung beendet die SSO-Sitzung. Sitzungen laufen höchstens acht Stunden. Die Abmeldung betrifft nur diese Installation.

## Rollen und Freigaben

| Rolle | Sichtbare Cases | Bearbeitung | Administration |
| --- | --- | --- | --- |
| Admin | Alle | Alle aktiven Cases | Alle Freigaben, Archiv, Löschen, Team und System |
| Nutzer | Alle | Alle aktiven Cases | Eigene Cases verwalten |
| Freelancer | Eigene und explizit freigegebene | Eigene und mit Bearbeitungsrecht freigegebene aktive Cases | Eigene Cases verwalten |

Wie im Stromplaner starten neue Portal-Konten als **Freelancer**. Ein Admin kann die Rolle ändern. Um einem Freelancer ein einzelnes Case freizugeben, das Case öffnen und **… → Freigaben** wählen. Eine Lesefreigabe erlaubt auch den PDF-Export. Das Feld „Owner“ ist der gedruckte Firmenname und ändert keine Berechtigung. Archivierte Cases bleiben lesbar und können erst nach Wiederherstellung bearbeitet werden. Endgültiges Löschen ist nur im Archiv möglich.

## Cases und Druck

- Über **Neues Case** einen Namen und pro Zeile einen Inhalt eintragen, etwa `2x XLR-Kabel 10 m`. Die Vorschau ergänzt fehlende Aufzählungsstriche. Die optionale Kategorie dient als Filter und erscheint nicht auf dem Label.
- **Speichern** übernimmt den Stand in die Datenbank. Wenn zwischenzeitlich jemand anderes das Case geändert hat, bleibt der eigene Entwurf sichtbar und die App meldet den Konflikt. Über **… → Duplizieren** lässt sich ein ähnliches Case anlegen.
- **Einzel-PDF** verwendet die aktuelle Vorschau. **PDF exportieren** verwendet die gespeicherten Cases der gefilterten Liste. Mit Häkchen lässt sich eine Auswahl auch über verschiedene Suchbegriffe hinweg zusammenstellen. Im Exportdialog Reihenfolge und Stückzahl festlegen.
- Bei einem teilweise benutzten Bogen unten beginnen. Bei Bedarf eine magentafarbene Schnittkontur und ein zusätzliches Leerlabel mit Firmenlogo und Owner ausgeben. Pro Case sind 1 bis 99 Exemplare möglich, pro Export bis zu 1.000 reguläre Labels.
- Auf **A4 hochkant mit 100 % bzw. tatsächlicher Größe** drucken. Automatische Seitenanpassung ausschalten. Beim ersten Druck die Schnittkontur nachmessen.
- Die PDF enthält Vektorrahmen, eingebettete Liberation Sans Bold und das proportional eingepasste Logo. Der Schriftgrad passt sich von 18 bis 10 pt an. Bei zu langen Texten oder fehlenden Schriftzeichen zeigt die App vor dem Export das betroffene Case an.

### Branding

**System → Corporate Design** verwaltet lokal Firmenname, Logo, Hauptfarbe, Headerfarbe und Hell-/Dunkelmodus. Bei Übernahme aus dem Portal aktualisiert die App das Erscheinungsbild bei angemeldeten Besuchen nach fünf Minuten. Bei einer fehlgeschlagenen Aktualisierung bleibt das zuletzt gespeicherte Design erhalten. Eine persönliche Wahl der Darstellung im Browser hat Vorrang.

Für die Druckvorlage werden automatisch Firma und Logo verwendet. Ein abweichender Owner und ein eigenes Drucklogo unter **System** haben Vorrang. Pro Case kann ein weiterer Owner eingetragen werden. Die Druckvorgaben gelten auch für bereits gespeicherte Cases. PNG, JPEG und WebP werden bis 5 MiB, 8.192 Pixel pro Seite und 25 Megapixel unterstützt. PHP-Uploadlimits berücksichtigen.

### Bestehende Cases importieren

Admins können unter **System → Cases importieren** eine UTF-8-JSON-Datei mit 1 bis 500 Cases einlesen. Nur die Felder `name`, `owner`, `category` und `contents` werden übernommen. Ein Import legt neue Cases an und ersetzt keine gespeicherten Einträge. Der Import wird bei einem ungültigen Eintrag vollständig zurückgerollt.

```json
{
  "tourlabels": 1,
  "company_name": "Beispielfirma",
  "cases": [
    {
      "name": "Kabelcase",
      "owner": "",
      "category": "Ton",
      "contents": "4x XLR-Kabel 10 m\n2x Adapter"
    }
  ]
}
```

Die Option **Owner und Drucklogo aus der Datei für alle Labels übernehmen** setzt die Druckvorgaben dieser Installation. Das optionale Feld `print_logo` enthält das Bild als Base64 ohne Daten-URL-Präfix. Fehlt es, wird bei aktivierter Option wieder das Firmenlogo verwendet. Für eine unveränderte Portalvorlage die Option ausgeschaltet lassen.

## Sicherung und Updates

Die SQLite-Datei enthält Cases, Bilder, Rollen, Passwort-Hashes und gegebenenfalls den Kopplungsschlüssel. Zugriffsrechte auf den Webserver-Benutzer beschränken und Sicherungen privat aufbewahren. Für eine konsistente Sicherung während des Betriebs die SQLite-Backup-Funktion nutzen, etwa mit `sqlite3 storage/tourlabels.sqlite ".backup '/privater/pfad/tourlabels.sqlite'"`. Alternativ den Betrieb kurz unterbrechen und die Datenbank sichern. Beim Aktualisieren den Ordner `storage/` erhalten.

## Tests

```sh
php tests/cases.php
php tests/auth.php
php tests/portal.php
php tests/portal_integration.php
python3 tests/test_web.py
node --test tests/labels.mjs
```

Der optionale Integrationstest nutzt den Quellcode aus `../sso` oder dem in `SSO_ROOT` gesetzten Verzeichnis und eine eigene temporäre Portal-Datenbank. Ohne diesen Checkout wird er übersprungen. Der HTTP-Test startet eine isolierte Installation auf 127.0.0.1. Die PDF-Tests benötigen Node.js 18 oder neuer.

## Lizenzen

Die Anwendung steht unter der [MIT-Lizenz](LICENSE). Mitgeliefert werden [Bootstrap 5.3.9](public/assets/vendor/bootstrap/LICENSE), [Popper](public/assets/vendor/bootstrap/POPPER-LICENSE.md), [Bootstrap Icons 1.11.3](public/assets/vendor/bootstrap-icons/LICENSE), [jsPDF 4.2.1](public/assets/vendor/jspdf/jspdf-LICENSE.txt) und [Liberation Sans Bold](public/assets/vendor/jspdf/LICENSE_LIBERATION).
