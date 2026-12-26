# Tourlabel Creator

Für die zusätzliche SAML-Anmeldung und die verbindliche SSO-Pflicht bei aktiver Kopplung gilt der [zentrale SAML-Leitfaden](https://github.com/Wiwaltill/sso/blob/main/integrations/saml.md). Zuerst das Portal mit PHP 8.3+ aktualisieren, anschließend dieses Tool (PHP 8.2+, OpenSSL, DOM, zlib, cURL). Bestehende Kontenzuordnungen und Rollen bleiben erhalten. Lokale Passwortanmeldungen und `local=1` sind bei aktiver Kopplung gesperrt; ohne aktive Kopplung bleibt die lokale Anmeldung verfügbar. Ein Portalausfall aktiviert keinen lokalen Zugang.

Tourlabels für Flightcases im Browser erstellen, im Team pflegen und als druckfertige A4-PDFs herunterladen. Auf jedem Bogen ist Platz für zwei Labels mit **178 × 127 mm**. Die App läuft auf PHP-Webspace mit SQLite, wahlweise eigenständig oder mit dem Produktionsportal.

## Leitfäden für Entwicklung und Portal-Integration

Für neue Integrationen, die gemeinsame Oberfläche und beauftragte Fremdagenten gelten die zentralen Leitfäden des Produktionsportals:

- [Verbindliche Agentenübergabe und Abnahme](https://github.com/Wiwaltill/sso/blob/main/integrations/AGENT-HANDOFF.md)
- [Integrationsleitfaden](https://github.com/Wiwaltill/sso/blob/main/integrations/README.md)
- [Dienste-Menüs: Layout, Bootstrap-Beispiel und Browser-Abnahme](https://github.com/Wiwaltill/sso/blob/main/integrations/header-menus.md)
- [API-Vertrag v1](https://github.com/Wiwaltill/sso/blob/main/integrations/portal-api-v1.md)

Sie enthalten die verbindlichen Vorgaben zu SSO, Freigaben, Gestaltung, Dienste-Menüs, mobiler Bedienung, Footer, Updater und Abnahme. Vor Änderungen den aktuellen Stand lesen und mit dem Code abgleichen.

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
5. Die Dienstekachel im Portal in einem zweiten Browserfenster prüfen. Bei aktivem SSO startet der normale Einstieg direkt die Portalanmeldung. Bei aktiver Kopplung erfolgt die Anmeldung ausschließlich über das Portal.

Apache 2.4 benötigt `mod_rewrite` und die Freigabe der Regeln in `public/.htaccess`. Beim Aktualisieren auch diese versteckte Datei und `public/portal-sync.php` übertragen. Bei Nginx beide Routen intern auf die PHP-Einstiege abbilden, beispielsweise im Domainstamm mit den folgenden Regeln und der bestehenden PHP-FPM-Konfiguration.

```nginx
location = /portal-login {
    rewrite ^ /portal-login.php last;
}
location = /portal-sync {
    rewrite ^ /portal-sync.php last;
}
```

Bei einer Unterordnerinstallation beide Pfade um den Unterordner ergänzen. Query-Parameter müssen erhalten bleiben. Die Zugriffsprotokolle des Servers für diese Route ohne Query-Parameter konfigurieren.

Die Kopplung verwendet **Produktionsportal API v1**. Vor dem Speichern prüft die App Discovery, Aussteller, Dienst-ID und Rücksprungadresse. Auch zur Schlüsselrotation dient das Formular unter System. Eine Änderung der Portal-Adresse oder Dienst-ID erfordert eine neue Schlüsseleingabe. Bei einem Ausfall lässt sich die Kopplung mit dem lokalen Admin auch ohne Portalverbindung entfernen.

### Automatischer Kontenabgleich

Bei einer bestehenden aktiven SSO-Kopplung registriert Tourlabel Creator beim ersten angemeldeten Seitenaufruf nach dem Update automatisch die Adresse `/portal-sync`. Unter **System → Single Sign-on** siehst du, ob das Portal die Adresse bestätigt hat. Du brauchst weder den Kopplungsschlüssel erneut einzugeben noch einen Cronjob einzurichten.

Das Produktionsportal meldet Änderungen per HTTPS. Die App bestätigt den Empfang und ruft die aktuelle Kontenliste separat vom Portal ab. Mit PHP-FPM geschieht das direkt nach der Antwort, sonst beim nächsten angemeldeten Seitenaufruf. Auch ohne Änderungsmeldung fragt die App beim Öffnen von **Team** und **Freigaben** die aktuelle Liste ab. Bei anderen angemeldeten Seitenaufrufen prüft sie nach 60 Sekunden erneut. Bei einem Ausfall bleibt der letzte erfolgreiche Stand erhalten.

Offene Team- und Freigabeseiten aktualisieren die Liste bei der Rückkehr in den Tab und prüfen sie alle 15 Sekunden, solange der Tab sichtbar ist. Während du Rollen, Passwörter oder Freigaben bearbeitest, pausiert die Aktualisierung der Anzeige. **Freigaben abgleichen** bleibt als manuelle Option verfügbar.

Die Zuordnung erfolgt über Aussteller und unveränderliche Konto-ID. Lokal vergebene Rollen und gesperrte Konten bleiben erhalten. Die App überprüft eine laufende Portalsitzung bei der nächsten Anfrage nach einer Änderungsmeldung, ansonsten nach spätestens 60 Sekunden bei weiterer Nutzung. Ein Entzug oder eine fehlgeschlagene Bestätigung beendet die SSO-Sitzung. Sitzungen laufen höchstens acht Stunden. Die Abmeldung betrifft nur diese Installation.

## Rollen und Freigaben

| Rolle | Sichtbare Cases | Bearbeitung | Administration |
| --- | --- | --- | --- |
| Admin | Alle | Alle aktiven Cases | Alle Freigaben, Archiv, Löschen, Vorlagen, Owner-Profile, PDF-Import, Team und System |
| Nutzer | Alle | Alle aktiven Cases | Eigene Cases verwalten |
| Freelancer | Eigene und explizit freigegebene | Eigene und mit Bearbeitungsrecht freigegebene aktive Cases | Eigene Cases verwalten |

Wie im Stromplaner starten neue Portal-Konten als **Freelancer**. Ein Admin kann die Rolle ändern. Um einem Freelancer ein einzelnes Case freizugeben, das Case öffnen und **… → Freigaben** wählen. Eine Lesefreigabe erlaubt auch den PDF-Export. Das Feld „Owner“ ist der gedruckte Firmenname und ändert keine Berechtigung. Archivierte Cases bleiben lesbar und können erst nach Wiederherstellung bearbeitet werden. Endgültiges Löschen ist nur im Archiv möglich.

## Cases und Druck

- Über **Neues Case** einen Namen eintragen. Ein Klick auf **Kategorie** zeigt die gespeicherten Kategorien deiner sichtbaren aktiven Cases. Tippen grenzt die Auswahl ein. Einen Treffer anklicken oder mit **↑/↓** und **Enter** übernehmen. Neue Kategorien kannst du frei eingeben. Nach dem Speichern erscheinen sie auch in den Vorschlägen und im Filter. Die Kategorie ist optional und erscheint nicht auf dem Label.
- Mit **Position hinzufügen** eine Zeile für Menge und Bezeichnung anlegen. Die Menge ist mit 1 vorbelegt und kann für Positionen ohne Mengenangabe leer bleiben.
- Beim Tippen in **Bezeichnung** erscheinen Vorlagen und bereits gespeicherte Bezeichnungen aus allen aktiven Cases, die du sehen darfst. Ein Klick oder **↑/↓** und **Enter** übernimmt den Vorschlag. **Esc** schließt die Liste. **Enter** ohne markierten Vorschlag fügt eine neue Zeile ein.
- Das **Case-Symbol** kennzeichnet Bezeichnungen aus Cases. Sie lassen die Menge unverändert. Das **Lesezeichen** kennzeichnet eine Vorlage. Sie hat bei gleicher Bezeichnung Vorrang und setzt die Menge nur bei neuen Positionen, deren Menge du noch nicht bearbeitet hast.
- Zum Sortieren eine Position links am Griff ziehen oder den Griff mit der Tabulatortaste auswählen und die Pfeiltasten ↑ und ↓ verwenden. Mit **Esc** lässt sich das Ziehen abbrechen. Die Reihenfolge gilt auch für die Druckvorschau und die PDFs.
- Unter **Vorlagen** eine häufig verwendete Position suchen und einfügen, etwa ein Kaltgerätekabel. Alle mit Bearbeitungsrecht können die eingefügte Kopie anpassen. Admins können über das Lesezeichen neben einer Position oder über **Vorlagen → Neu** eigene Vorlagen fürs Team anlegen. Änderungen und Löschungen im Vorlagenkatalog lassen bereits eingefügte Positionen unverändert.
- **Speichern** übernimmt den Stand in die Datenbank. Wenn zwischenzeitlich jemand anderes das Case geändert hat, bleibt der eigene Entwurf sichtbar und die App meldet den Konflikt.
- **… → Duplizieren** schlägt die nächste freie Zahl am Ende des Namens vor. Sind „Kabel-010“, „Kabel-011“ und „Kabel-013“ bereits vergeben, wird aus „Kabel-009“ der Entwurf „Kabel-012“. Die Prüfung berücksichtigt alle für dich sichtbaren Cases einschließlich Archiv, unabhängig von Filtern und Owner. „Rack 2“ und „Rack 002“ belegen dieselbe Nummer. Ohne Zahl am Ende erhält der Name den Zusatz „ (Kopie)“.
- In der Liste und im Archiv ist **Zuletzt hinzugefügt** voreingestellt. Du kannst auch **Zuerst hinzugefügt** oder die Sortierung nach Namen wählen. Der Browser merkt sich deine Auswahl. Sie gilt auch für die Reihenfolge im PDF-Dialog. Bearbeiten und Wiederherstellen ändern die ursprüngliche Anlegereihenfolge nicht.
- Der Schalter **Gedruckt** neben **Einzel-PDF** speichert den Druckstatus sofort für das Team. Dafür brauchst du Bearbeitungsrechte und einen gespeicherten Stand. Vorhandene Cases starten beim Update als **Offen**, ebenso neue Cases, Kopien und Importe. Bearbeiten und Archivieren lassen den Status unverändert.
- **Beim Export als gedruckt markieren** ist bei jedem Einzel- und Sammelexport vorausgewählt, wenn du den Status ändern kannst. Sobald der PDF-Download startet, markiert die App die exportierten offenen Cases mit Bearbeitungsrecht jeweils einmal. Ungespeicherte Einzelentwürfe und archivierte Cases behalten ihren Status.
- Für einen Probedruck oder eine Vorschau entferne das Häkchen. Über **Als gedruckt markieren** und **Als offen markieren** kannst du den Druckstatus einer Auswahl auch später ändern.
- Für eine Kunden-PDF in der Case-Liste oder im Archiv unter **Alle Owner** den Kunden wählen und auf **PDF exportieren** klicken. Ohne Häkchen werden alle Treffer in der angezeigten Reihenfolge exportiert. Die Zahl am Knopf zeigt die Anzahl der Cases. Über die Suche, Kategorie und den Druckstatus kannst du die Liste weiter eingrenzen.
- Der Owner-Filter vergleicht den vollständigen Namen auf dem Label. Er berücksichtigt den Standard-Owner, Kundenprofile und manuelle Angaben aus Cases und PDF-Importen. Groß- und Kleinschreibung sowie zusätzliche Leerzeichen spielen keine Rolle. Beim Wechsel des Owners werden frühere Häkchen entfernt.
- Zum gemeinsamen Archivieren die Cases links markieren und **Auswahl archivieren** wählen. **Alle auswählen** markiert die aktuellen Suchtreffer. Bei Änderungen der Suche, Kategorie oder des Druckstatus bleiben frühere Häkchen erhalten. Der Bestätigungsdialog listet alle betroffenen Cases auf und kennzeichnet ausgeblendete Einträge.
- Im **Archiv** kannst du markierte Cases zusammen **wiederherstellen** oder **endgültig löschen**. Beim Löschen entfallen auch ihre Freigaben. Die bisherigen Verwaltungsrechte gelten für jedes Case. Hat sich ein Eintrag zwischenzeitlich geändert oder fehlen Rechte, bleibt die gesamte Auswahl unverändert.
- **Einzel-PDF** verwendet die aktuelle Vorschau. **PDF exportieren** verwendet die gespeicherten Cases der gefilterten Liste. Mit Häkchen lässt sich eine Auswahl auch über verschiedene Suchbegriffe hinweg zusammenstellen. Im Exportdialog Reihenfolge und Stückzahl festlegen.
- Bei einem teilweise benutzten Bogen unten beginnen. Bei Bedarf eine magentafarbene Schnittkontur und ein zusätzliches Leerlabel mit Firmenlogo und Owner ausgeben. Pro Case sind 1 bis 99 Exemplare möglich, pro Export bis zu 1.000 reguläre Labels.
- Auf **A4 hochkant mit 100 % bzw. tatsächlicher Größe** drucken. Automatische Seitenanpassung ausschalten. Beim ersten Druck die Schnittkontur nachmessen.
- Die PDF enthält Vektorrahmen, eingebettete Liberation Sans Bold und das proportional eingepasste Logo. Der Schriftgrad passt sich von 18 bis 10 pt an. Bei zu langen Texten oder fehlenden Schriftzeichen zeigt die App vor dem Export das betroffene Case an.

### Branding

**System → Corporate Design** verwaltet lokal Firmenname, Logo, Hauptfarbe, Headerfarbe und Hell-/Dunkelmodus. Für das zentrale Design unter **System → Single Sign-on** die Option **Firmenname, Logo, Farben und Darstellung vom Portal übernehmen** aktivieren und die Verbindung prüfen und speichern. Die App prüft bei angemeldeten Besuchen alle fünf Minuten auf Änderungen. Bei einer fehlgeschlagenen Aktualisierung bleibt das zuletzt gespeicherte Design erhalten. Eine persönliche Wahl der Darstellung im Browser hat Vorrang.

Für die Druckvorlage werden automatisch Firma und Logo verwendet. Ein abweichender Owner und ein eigenes Drucklogo unter **System** haben Vorrang. Die Druckvorgaben gelten auch für bereits gespeicherte Cases, die den Standard verwenden.

Für Firmen-, Druck- und Kundenlogos kannst du PNG, JPEG oder WebP auswählen. Große Logos verkleinert der Browser vor dem Hochladen proportional auf höchstens 2.048 Pixel an der längsten Seite. Die Datei auf deinem Gerät bleibt unverändert. Transparente Bereiche erscheinen im Druck weiß. Für die hochgeladene Datei gelten höchstens 5 MiB, 8.192 Pixel je Seite und 40 Megapixel sowie die Uploadlimits des Webservers. Kann der Browser keine kleinere Kopie erstellen, gelten diese Grenzen für das Original. Persönliche Profilbilder und Portalbilder bleiben auf 25 Megapixel begrenzt.

### Owner-Profile für Kunden

1. Als Admin im Case neben **Owner** auf **+ Neu** klicken. Den Namen für das Label eintragen, das Kundenlogo auswählen und **Anlegen und auswählen** anklicken. Das Profil steht sofort allen angemeldeten Teammitgliedern zur Verfügung. Die Eingaben am Case bleiben erhalten.
2. Beim Bearbeiten eines Cases unter **Owner** das Profil auswählen. Vorschau und Einzel-PDF zeigen sofort Name und Logo. **Speichern** verknüpft das Case mit dem Profil. Beim Duplizieren bleibt die Auswahl erhalten. **Standard** setzt beides auf die Druckvorgaben zurück. **Name manuell eingeben** verwendet einen eigenen Namen mit dem Standardlogo.
3. Eine Sammel-PDF darf verschiedene Kunden enthalten. Jedes Label verwendet sein eigenes Profil. Bei mehreren Ownern kannst du für ein zusätzliches Leerlabel den passenden Owner wählen.

Unter **System → Owner-Profile** können Admins Profile bearbeiten. Änderungen gelten für alle verknüpften Cases einschließlich Archiv. Der manuelle Druckstatus bleibt erhalten. Löschen ist möglich, sobald kein Case das Profil mehr verwendet. Bisherige Freitexte und aus PDFs importierte Owner bleiben manuelle Angaben, bis du ein Profil auswählst.

### Cases aus PDFs importieren

1. Als Admin in der Case-Liste auf **PDF importieren** klicken und eine oder mehrere Dateien auswählen oder in das Feld ziehen. Die App erkennt Tourlabels mit den Feldern „Owner“, „Case“ und „Contents“ aus der InDesign-Vorlage und den eigenen Exporten. Die PDFs müssen markierbaren Text enthalten. Scans ohne Textebene und passwortgeschützte Dateien werden nicht unterstützt.
2. Die erkannten Cases aufklappen und die Positionen, Mengen und Reihenfolge prüfen. Leerlabels werden übersprungen. Namen, die bereits in der Case-Liste, im Archiv oder weiter oben in der Auswahl vorkommen, sind zunächst abgewählt. Ein Häkchen legt eine zusätzliche Kopie an.
3. Bei Bedarf abweichende Owner übernehmen und die Auswahl bestätigen. Der Import ergänzt die gespeicherten Cases. Das konfigurierte Drucklogo, der Standard-Owner und die Zugriffsrechte bestehender Cases bleiben erhalten. Bei einem Fehler beim Speichern wird die ganze Auswahl zurückgerollt.

Die App liest die PDFs lokal im Browser. Nur die ausgewählten Case-Daten werden an die eigene Installation gesendet. Pro PDF sind maximal 25 MiB und 500 Seiten möglich, pro Import insgesamt 500 Cases. Die App benötigt keine separate Importdatei.

## Sicherung und Updates

Die SQLite-Datei enthält Cases, Bilder, Rollen, Passwort-Hashes und gegebenenfalls den Kopplungsschlüssel. Zugriffsrechte auf den Webserver-Benutzer beschränken und Sicherungen privat aufbewahren. Für eine konsistente Sicherung während des Betriebs die SQLite-Backup-Funktion nutzen, etwa mit `sqlite3 storage/tourlabels.sqlite ".backup '/privater/pfad/tourlabels.sqlite'"`. Alternativ den Betrieb kurz unterbrechen und die Datenbank sichern. Beim Aktualisieren den Ordner `storage/` erhalten. Die App erweitert die Datenbank beim ersten Aufruf automatisch. Bestehende Inhalte werden zeilenweise in Positionen aufgeteilt. Die ursprünglichen Texte bleiben bis zum nächsten Speichern des jeweiligen Cases erhalten.

## Tests

```sh
php tests/cases.php
php tests/auth.php
php tests/portal.php
php tests/updater.php
php tests/portal_integration.php
python3 tests/test_web.py
node --test tests/*.mjs
```

Der optionale Integrationstest nutzt den Quellcode aus `../sso` oder dem in `SSO_ROOT` gesetzten Verzeichnis und eine eigene temporäre Portal-Datenbank. Ohne diesen Checkout wird er übersprungen. Der HTTP-Test startet eine isolierte Installation auf 127.0.0.1. Die JavaScript-Tests für PDF-Import, PDF-Ausgabe und Sortierung wurden mit Node.js 24 geprüft.

## Lizenzen

Die Anwendung steht unter der [MIT-Lizenz](LICENSE). Mitgeliefert werden [Bootstrap 5.3.9](public/assets/vendor/bootstrap/LICENSE), [Popper](public/assets/vendor/bootstrap/POPPER-LICENSE.md), [Bootstrap Icons 1.11.3](public/assets/vendor/bootstrap-icons/LICENSE), [jsPDF 4.2.1](public/assets/vendor/jspdf/jspdf-LICENSE.txt), [PDF.js 5.6.205 (Apache-2.0)](public/assets/vendor/pdfjs/LICENSE) und [Liberation Sans Bold](public/assets/vendor/jspdf/LICENSE_LIBERATION).

## Updates

Unter **System → Updates öffnen** oder **Updates** im Footer verwalten Admins denselben Updater wie im Produktionsportal, Stromplaner, Production Cloud und vCard CMS. Einmalig alle neuen Dateien hochladen. Danach stabile GitHub-Releases aus `Wiwaltill/Tourlabel-Creator` prüfen und nach Bestätigung im Portaldesign installieren. Ein Push auf `main` allein stellt kein Update bereit.

Die Prüfung funktioniert asynchron. Installiert wird ausschließlich der erneut geprüfte Tag-Commit; ZIP-Pfade, Größen, erforderliche Dateien, PHP-Version und Versionsmanifest werden geprüft. Vor dem Austausch wird der ersetzte Code privat unter `storage/.portal-updater/` gesichert. Konfiguration, SQLite-Datenbank, Bilder, Uploads und vorhandene Backups werden nicht aus dem Release übernommen. Datenbank und Nutzdaten zusätzlich extern sichern. Code-Rücksetzungen machen Datenbankmigrationen nicht rückgängig.

Bei Schreibfehlern wird der alte Code automatisch zurückgespielt. Ein unterbrochener Vorgang sperrt normale Seiten; Anmeldung und Updater bleiben zur administrativen Wiederherstellung erreichbar. Der letzte beziehungsweise unterbrochene Code-Schritt kann zurückgesetzt werden, Code-Backups lassen sich herunterladen. Die frühere separate Footer-Datei wird beim ersten Update mitgesichert und entfernt.

Voraussetzungen: PHP 8.2+, ZipArchive, HTTPS-Zugriff auf GitHub und Schreibrechte für Programmdateien sowie den privaten Update-Ordner. `public/` bleibt der Webroot. Für Releases `portal-version.json` erhöhen und am geprüften Commit ein stabiles Release mit entsprechendem Tag veröffentlichen. Das Manifest beginnt als Updater-Basis bei `1.0.0`; ein älteres Release ohne gemeinsamen Updater ist nicht installierbar. Der gemeinsame Kern liegt in `app/portal-updater/`, die Browserdatei unter `public/assets/updater-ui.js`.

## Lokale Anmeldung

Bei der lokalen Anmeldung kannst du E-Mail-Adresse oder Benutzername verwenden. Einen optionalen lokalen Benutzernamen legst du unter **Profil / Mein Konto** fest (3–64 Zeichen aus a–z, 0–9, Punkt, Bindestrich oder Unterstrich). Bestehende Konten behalten ihre E-Mail-Anmeldung. Der lokale Benutzername ist unabhängig vom Portal-Konto; SSO-Konten melden sich weiterhin über das Produktionsportal an.

## Suchmaschinen und geschützte Bereiche

Login, Einrichtung, SSO-Einstiege und interne Verwaltungsbereiche senden `X-Robots-Tag: noindex, nofollow`, auch bei Weiterleitungen und Fehlerantworten. Dies ersetzt keine Zugriffskontrolle. Keine zusätzliche Crawl-Sperre per `robots.txt` setzen, damit Suchmaschinen den Header lesen können. Bereits indexierte URLs werden erst nach erneutem Crawlen entfernt.

## Automatische Bereinigung nach Uploads

Nach einem vollständig übertragenen und zweimal geprüften Programmstand läuft eine gedrosselte Hintergrundbereinigung. Nachweislich veralteter, unveränderter Programmcode wird außerhalb des Webroots gesichert; Nutzdaten und Konfiguration bleiben geschützt. Unbekannte Dateien werden nur privat protokolliert. Beim ersten Durchlauf entsteht zunächst die Ausgangsbasis. Das mitgelieferte `app/portal-updater/program-files.php` beim Upload mit übertragen. [Betrieb und Entwicklungsregeln](https://github.com/Wiwaltill/sso/blob/main/integrations/background-cleanup.md).

## Geführte Portal-Einrichtung

Unter **Portal verbinden – Schritt für Schritt** genügt die Portal-Adresse. Ein Portaladministrator bestätigt im neuen Tab die Verbindung und bei einem neuen Dienst die persönlichen Freigaben. Danach die Verbindung im Tool übernehmen, Kontozuordnungen und Adminrechte prüfen und SSO ausdrücklich aktivieren. Vorhandene Kopplungen, Dienst-IDs und Freigaben bleiben erhalten; die manuelle Einrichtung bleibt verfügbar. [Gemeinsamer Ablauf und Integrationsvertrag](https://github.com/Wiwaltill/sso/blob/main/integrations/guided-pairing.md).

Für Updater-Backups und Hintergrundbereinigung gelten die [gemeinsamen privaten Speicher- und Performance-Regeln](https://github.com/Wiwaltill/sso/blob/main/integrations/background-cleanup.md#privater-speicher-und-verzögerte-anlage). Lesende Zugriffe legen keine Backup-Ordner an; abgeschlossene unveränderte Programmstände werden nicht periodisch vollständig geprüft. Vorhandene Altarchive werden nicht automatisch verschoben oder gelöscht.
