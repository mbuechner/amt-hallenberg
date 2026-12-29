# Amt Hallenberg

Drupal-Projekt für Ortsgeschichte und Ahnenforschung im Haseltal. Das Repository enthält den Quellcode des Themes und der beiden eigenen Module sowie die Composer-Paketstände und die Drupal-Konfiguration.

| Pfad | Aufgabe |
| --- | --- |
| `config/sync` | Geprüfte Drupal-Konfiguration einschließlich Feldern, Ansichten, Rollen und Theme-Auswahl |
| `web/themes/custom/amt_hallenberg` | Bootstrap-5-Theme mit Startseite, Navigation, Bilderansicht und PDF-Leser |
| `web/modules/custom/amt_inhalt` | Seitenabschnitte, Karte, Kommentare, Suche und Redaktion |
| `web/modules/custom/amt_archiv` | Zugriffskontrolle, Erschließung und Lesesaal für eine private Sammlung |

## Lokale Einrichtung

Benötigt werden PHP ab 8.3 mit den von Composer geprüften Erweiterungen, Composer 2 und ein von Drupal unterstützter Datenbanktreiber. Für die Prüfungen werden zusätzlich Bash, Git und Node.js benötigt.

```bash
composer install
./tools/check.sh
```

Composer installiert Drupal, Drush und die Erweiterungen aus `composer.lock`. Die Dokumentwurzel für eine lokale Drupal-Installation ist `web/`. Für eine leere Testinstallation eine neue, getrennte Datenbank verwenden und den Drupal-Installer aufrufen.

## Drupal-Konfiguration synchronisieren

Der Checkout enthält keine Datenbank, redaktionellen Inhalte, Uploads, Archivobjekte, Suchindizes, Zugangsdaten oder Betriebsdateien. Das Theme ordnet einzelne Inhaltsabschnitte und Menüeinträge über die UUIDs der vorhandenen Installation zu. Die Konfiguration allein erzeugt diese Inhalte nicht.

Für eine bestehende Kopie derselben Website das Synchronisationsverzeichnis in den lokalen Drupal-Einstellungen auf `../config/sync` setzen. Vor dem Wechsel Datenbank und Dateien sichern, lokale Änderungen prüfen und die Redaktion pausieren. Nach `composer install` im Projektordner ausführen.

```bash
vendor/bin/drush updatedb
vendor/bin/drush config:status
vendor/bin/drush config:import
vendor/bin/drush cache:rebuild
vendor/bin/drush config:status
```

Die Datenbankaktualisierung muss vor dem ersten Import laufen. Sie stellt das bisherige Body-Feld samt Revisionen auf formatierten Langtext um und bricht bei eigenen Zusammenfassungen ab. Bei abweichender Site-UUID den Import stoppen und die Herkunft der Datenbank prüfen.

Auf einer Entwicklungsumgebung mit beschreibbarem Synchronisationsverzeichnis exportiert `vendor/bin/drush config:export` Änderungen. Vor dem Commit die geänderten und neuen Dateien einzeln auf personenbezogene Angaben, Kennwörter, Schlüssel und lokale Einstellungen prüfen. `./tools/check.sh` prüft zusätzlich die YAML-Syntax und typische vertrauliche Werte.

## Versionsstand

Die Anwendung läuft auf Drupal 11.5. Die eigenen Module und das Theme verwenden klassenbasierte Hooks. Paragraphs, Simple XML Sitemap und TableField erlauben in den verwendeten Versionen noch kein Drupal 12. Vor dem Core-Wechsel auch die Composer-Vorgaben und die Drush-Version prüfen. Bootstrap5, View Unpublished und Token OR sind als Betas eingebunden.

## Betriebshinweise

- Datenbankzugang und Hash-Salt pro Umgebung in der lokalen Drupal-Installation setzen. Private Dateien und Konfigurationsexporte außerhalb von `web/` ablegen.
- Das Redaktionsformular setzt das Mail-Plugin `amt_lokales_postfach` für das Kontaktmodul sowie ein beschreibbares privates Dateisystem voraus. Die Karte lädt beim Aufruf Kacheln von OpenStreetMap.
- Die Git-Auswahl umfasst Projektcode, Ressourcen und geprüfte Konfiguration. Neue Dateitypen vor der Aufnahme prüfen. Keine echten Daten als Testbeispiele hinzufügen.
- Das Repository enthält keine automatische Bereitstellung.

## Lizenzen

Die Projektlizenz steht in [LICENSE.txt](LICENSE.txt). Die Lizenztexte für Vollkorn und UnifrakturCook liegen unter [fonts](web/themes/custom/amt_hallenberg/fonts). Die Hinweise zu PDF.js und seinen Komponenten liegen unter [js/pdfjs](web/themes/custom/amt_hallenberg/js/pdfjs). Die über Composer installierten Pakete führen ihre eigenen Lizenzangaben.
