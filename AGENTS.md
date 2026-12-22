# Arbeitsweise

Beauftragte Änderungen prüfen, angemessen testen, committen und nach Abgleich mit GitHub pushen. Vorhandene Benutzeränderungen erhalten.

## Release-Freigabe

Ohne ausdrücklichen Release-Auftrag des Benutzers keine Versionsänderungen, Tags oder GitHub-Releases erstellen, auch keine Entwürfe. Commit und Push sind keine Release-Freigabe.

## Private Angaben in veröffentlichten Dateien

Keine persönlichen Betreiber-Domains, produktiven Instanzadressen, privaten absoluten Rechner-/Checkout-Pfade oder Zugangsdaten in Dokumentation, Leitfäden, Konfigurationsbeispielen oder Testdaten veröffentlichen. Beispiele verwenden reservierte Domains wie `example.org`, `example.com`, `example.net` oder `example.test`; für Dateien projektbezogene relative Pfade oder neutrale Platzhalter verwenden. Konkrete Instanzwerte gehören ausschließlich in private Laufzeitkonfiguration, die nicht versioniert wird.

Vor jedem Commit die betroffenen Dateien und den Diff gezielt auf solche Angaben prüfen. Vorhandene private Angaben entfernen statt in Negativtests oder Kommentaren erneut abzuschreiben. Anwendungsfunktionen nicht an Domains einzelner Installationen binden. Öffentliche Projekt-/Quellenlinks und beabsichtigte Urheberhinweise sind keine Instanzkonfiguration. Generische virtuelle Pfade unveränderter Drittbibliotheken sind keine privaten Rechnerpfade; keine fremden Bibliotheken dafür funktional verändern.
