# Amt Hallenberg

Drupal-Projekt für Ortsgeschichte und Ahnenforschung im Haseltal. Das Repository enthält den Quellcode des Themes und der beiden eigenen Module sowie die Composer-Paketstände.

| Pfad | Aufgabe |
| --- | --- |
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

Der Checkout enthält keine Datenbank, redaktionellen Inhalte, Uploads, Archivobjekte, Suchindizes, Zugangsdaten oder Betriebsdateien. Auch der lokale Drupal-Konfigurationsexport bleibt separat. Eine leere Installation enthält daher zunächst keine projektspezifischen Inhaltstypen, Ansichten, Pfadaliase oder Menüs. Für den vollständigen Funktionsumfang wird eine passende Drupal-Konfiguration benötigt. Das Theme ordnet einzelne Inhaltsabschnitte und Menüeinträge über die UUIDs der vorhandenen Installation zu.

## Betriebshinweise

- Datenbankzugang und Hash-Salt pro Umgebung in der lokalen Drupal-Installation setzen. Private Dateien und Konfigurationsexporte außerhalb von `web/` ablegen.
- Das Redaktionsformular setzt das Mail-Plugin `amt_lokales_postfach` für das Kontaktmodul sowie ein beschreibbares privates Dateisystem voraus. Die Karte lädt beim Aufruf Kacheln von OpenStreetMap.
- Die Git-Auswahl beschränkt sich auf Projektcode und zugehörige Ressourcen. Neue Dateitypen vor der Aufnahme prüfen. Keine echten Daten als Testbeispiele hinzufügen.
- Das Repository enthält keine automatische Bereitstellung.

## Lizenzen

Die Projektlizenz steht in [LICENSE.txt](LICENSE.txt). Die Lizenztexte für Vollkorn und UnifrakturCook liegen unter [fonts](web/themes/custom/amt_hallenberg/fonts). Die Hinweise zu PDF.js und seinen Komponenten liegen unter [js/pdfjs](web/themes/custom/amt_hallenberg/js/pdfjs). Die über Composer installierten Pakete führen ihre eigenen Lizenzangaben.
