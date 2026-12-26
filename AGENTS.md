# Arbeitsweise

Für die zusätzliche SAML-Anmeldung und die verbindliche SSO-Pflicht bei aktiver Kopplung gilt der [zentrale SAML-Leitfaden](https://github.com/Wiwaltill/sso/blob/main/integrations/saml.md). Zuerst das Portal mit PHP 8.3+ aktualisieren, anschließend dieses Tool (PHP 8.2+, OpenSSL, DOM, zlib, cURL). Bestehende Kontenzuordnungen und Rollen bleiben erhalten. Lokale Passwortanmeldungen und `local=1` sind bei aktiver Kopplung gesperrt; ohne aktive Kopplung bleibt die lokale Anmeldung verfügbar. Ein Portalausfall aktiviert keinen lokalen Zugang.

Beauftragte Änderungen prüfen, angemessen testen, committen und nach Abgleich mit GitHub pushen. Vorhandene Benutzeränderungen erhalten.

## Release-Freigabe

Ohne ausdrücklichen Release-Auftrag des Benutzers keine Versionsänderungen, Tags oder GitHub-Releases erstellen, auch keine Entwürfe. Commit und Push sind keine Release-Freigabe.

## Portal-Integration und gemeinsame Oberfläche

Vor Arbeiten an der Portal-Anbindung oder der gemeinsamen Oberfläche die zentralen Vorgaben im SSO-Repository lesen:

- [Verbindliche Agentenübergabe und Abnahme](https://github.com/Wiwaltill/sso/blob/main/integrations/AGENT-HANDOFF.md)
- [Integrationsleitfaden](https://github.com/Wiwaltill/sso/blob/main/integrations/README.md)
- [Dienste-Menüs: Layout, Bootstrap-Beispiel und Browser-Abnahme](https://github.com/Wiwaltill/sso/blob/main/integrations/header-menus.md)
- [API-Vertrag v1](https://github.com/Wiwaltill/sso/blob/main/integrations/portal-api-v1.md)

Den aktuellen Stand der Leitfäden mit dem tatsächlichen Code abgleichen. Die gemeinsamen Regeln werden zentral gepflegt; im Zielprojekt keine abweichende Kopie der Vorgaben anlegen.

## Private Angaben in veröffentlichten Dateien

Keine persönlichen Betreiber-Domains, produktiven Instanzadressen, privaten absoluten Rechner-/Checkout-Pfade oder Zugangsdaten in Dokumentation, Leitfäden, Konfigurationsbeispielen oder Testdaten veröffentlichen. Beispiele verwenden reservierte Domains wie `example.org`, `example.com`, `example.net` oder `example.test`; für Dateien projektbezogene relative Pfade oder neutrale Platzhalter verwenden. Konkrete Instanzwerte gehören ausschließlich in private Laufzeitkonfiguration, die nicht versioniert wird.

Vor jedem Commit die betroffenen Dateien und den Diff gezielt auf solche Angaben prüfen. Vorhandene private Angaben entfernen statt in Negativtests oder Kommentaren erneut abzuschreiben. Anwendungsfunktionen nicht an Domains einzelner Installationen binden. Öffentliche Projekt-/Quellenlinks und beabsichtigte Urheberhinweise sind keine Instanzkonfiguration. Generische virtuelle Pfade unveränderter Drittbibliotheken sind keine privaten Rechnerpfade; keine fremden Bibliotheken dafür funktional verändern.

## Programmdateiverzeichnis

Bei Änderungen an Programmdateien zuerst die zum Commit gehörenden neuen Dateien gezielt in den Git-Index aufnehmen, dann `php app/portal-updater/build-manifest.php` ausführen und das erzeugte `app/portal-updater/program-files.php` ebenfalls committen. Nach weiteren erfassten Änderungen erneut erzeugen. `--check` prüft die Aktualität. Das gilt auch bei Release-Vorbereitungen; es ist keine Release-Freigabe. Schutzpfade, unbekannte Dateien und private Statusdaten gemäß den [Regeln zur Hintergrundbereinigung](https://github.com/Wiwaltill/sso/blob/main/integrations/background-cleanup.md) behandeln.
