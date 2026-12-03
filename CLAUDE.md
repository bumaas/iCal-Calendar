# CLAUDE.md — iCal-Calendar

Symcon-Modulbibliothek: liest Kalender im iCal-Format (URL oder Medienobjekt) und
stellt Termine/Benachrichtigungen bereit. Ein Modul: `iCalCalendarReader` (Prefix `ICCR`,
GUID `{5127CDDC-2859-4223-A870-4D26AC83622C}`).

## Aufbau

- `iCalCalendarReader/module.php` — Symcon-Modulklasse (`IPSModuleStrict`), Konfigurationsformular
  wird dynamisch erzeugt (keine form.json). HTTP-Abruf unterstützt Basic- und Digest-Auth.
  MCP-Tauglichkeit: `ICCR_RunSelfTest` (Text, ohne Wirkung) und unsichtbare Hinweise am Anfang
  der Formular-Aktionen, je öffentliche Funktion. **Hinweis-Captions in einfachen Anführungszeichen
  schreiben** — `symcon-mcp-check` liest doppelt gequotete Strings nicht und meldet die Funktion
  sonst als unerwähnt. `check_locale.php` sieht das Code-Formular nicht: neue Captions von Hand in
  `locale.json` übersetzen. Einheiten (`suffix`) ohne Leerraum am Rand schreiben, den Abstand
  setzt die Konsole; Leerraum und Übersetzung aller Suffixe prüft `tests/check-form.php`.
  **Status immer über `setInstanceStatus()` setzen, nie direkt `SetStatus()`:** Es meldet jeden
  Wechsel in eine Störung einmal als Warnung (Text aus `problemMessage()`, Ursache aus
  `$errorDetail`) und die Behebung als Meldung; was gemeldet ist, steht im Attribut
  `LoggedProblem`. An der Fehlerstelle nicht selbst `LogMessage` rufen — sonst kommt bei jedem
  Abruf wieder ein Eintrag. Von URLs nur `maskUrl()` (Server ohne Pfad/Token) ausgeben, fremden
  Text nur über `quoteForeignText()` (gekürzt, in Anführungszeichen).
  Importprobleme (Meldungen des `iCalImporter`) genauso: gesammelt, über `reportImportProblems()`
  einmal je Änderung als Warnung (Prüfsumme im Attribut `LoggedImportProblems`), einzeln nur im
  Debug (`IMPORT_PROBLEM`); `tests/check-import-log.php`.
  **Debug nennt Ergebnisse, keine Rohdaten** (MCP-Regeln 10/17, `tests/check-debug.php`): keine
  Kalenderinhalte, Cache-Dumps oder Event-JSONs; `Logger_Dbg` kürzt jede Zeile auf
  `DEBUG_MAX_BYTES`, vom Importer kommen je Abruf nur `IMPORT_DEBUG_LINES` Zeilen plus die
  Zusammenfassung „N dates imported …“; Termintitel nur über `quoteForeignText()`. Grund: Der
  Debug-Puffer ist für alle Module gemeinsam (8.192 Zeilen) — vorher schrieb ein Abruf eines
  260-kB-Kalenders 1.729 Zeilen/722 kB. Zum Untersuchen eines einzelnen Kalenders den Importer
  lokal laufen lassen (`tests/lib/kalender_import.php`), nicht das Debug aufbohren.
  **Notifier-Liste nur über `readNotifiers()` lesen** (prüft JSON-Liste, füllt Standardwerte,
  `null` = ungültig ⇒ Status 208), nie direkt `json_decode` der Property — eine doppelt kodierte
  Liste aus einem MCP-Aufruf endete sonst als TypeError in `ApplyChanges` (Blindtest 04.10.2026).
  **`ApplyChanges` liest den Kalender selbst** (`refreshCalendar()` + `TriggerNotifications()`),
  `determineStatus()` prüft nur die Konfiguration; die Timer werden vor dem Lesen gesetzt, damit
  ein gescheiterter Abruf wiederholt wird (`tests/check-apply.php`).
  Ungültige reguläre Ausdrücke beurteilt allein `invalidPatterns()` (Log-Warnung, rote Zeile,
  Label `InvalidPatternHint` unter der Liste; `tests/check-form.php`). **Bewusst kein eigener
  Fehlerstatus:** In jedem Fehlerstatus liest `UpdateCalendar` nicht mehr und `GetCachedCalendar`
  liefert `[]` — ein Tippfehler in einem Notifier legte sonst alle übrigen und jedes Skript lahm.
  Bei 201/203/205 liest der Abruf-Timer bewusst nicht weiter (`UpdateCalendar` prüft den Status),
  erst `ApplyChanges` — kein Dauerversuch mit falschen Zugangsdaten.
  **Timeout des Abrufs nur über `fetchTimeout()`** (Property `Timeout`, 5 bis 300 s, begrenzt auch
  per Skript gesetzte Werte, weil 0 bei curl „ohne Grenze“ heißt). Ein Abruf darf länger dauern
  als das Abrufintervall: `refreshCalendar()` trägt seinen Beginn in den Buffer `ReadingSince` ein
  (Liste mit Komma) und nimmt am Ende nur den eigenen Eintrag heraus, `UpdateCalendar` überspringt,
  solange einer drinsteht (`readInProgress()`), `ApplyChanges` und der Selbsttest lesen immer. Ein
  Eintrag verfällt nach Timeout plus 120 s von selbst. **Keine Semaphore dafür:** Die Doku nennt
  als Freigabe nur `IPS_SemaphoreLeave`, ein Abbruch an der Speichergrenze hielte sie für immer
  (`tests/check-timeout.php`). Der Knopf „Kalender laden“ erkennt das Überspringen an `null` bei
  Status 102. Den Rat zum Timeout gibt es nur bei curl-Fehler 28 (`$curlError`), Status 207
  entsteht auch aus curl 35 (`tests/check-read-lock.php`).
- `iCalCalendarReader/iCalImporter.php` — eigenständige Importklasse (auch ohne Symcon nutzbar,
  Konstruktor nimmt Logger-Callables und optional ein Referenzdatum für das Cache-Fenster).
- `libs/iCalcreator-master` — iCalcreator (Parser), `libs/php-rrule-master` — RRULE-Auswertung.
  Versionen und Bezugsquellen stehen im readme; **Änderungshinweise unten beachten!**

## Gebündelte Libs: lokale Patches

Die iCalcreator-Kopie enthält vier mit `bumaas` markierte Patches — vollständige
Dokumentation im Kommentarkopf von `iCalCalendarReader/module.php`:

1. `Util/CalAddressFactory.php` `assertCalAddress()`: sofortiges `return`
   (Kalender mit ungültigen ORGANIZER-/ATTENDEE-Adressen tolerieren, z. B. iCloud).
2. `Util/HttpFactory.php` `assertUrl()`: sofortiges `return` (ungültige URL-Properties tolerieren).
3. `Util/DateTimeZoneFactory.php`: `class_exists('IntlTimeZone')`-Guard —
   **das Symcon-PHP hat kein ext-intl**; ohne Guard endet der Windows-Zeitzonen-Fallback fatal.
4. `Util/DateTimeFactory.php` `isStringAndDate()`: 32-Bit-Sonderfall (strtotime scheitert
   dort außerhalb 1901–2038).

Bei einem Lib-Update müssen diese Patches neu angewendet werden. php-rrule ist ungepatcht.

Ausgeliefert wird nur, was das Modul lädt, plus Lizenz, README, `composer.json` und Änderungslog.
Bei einem Lib-Update deshalb wieder weglassen: `iCalcreator-master/test`, `docs`, `phpunit.xml`,
`.github` und `php-rrule-master/bin` (dort lädt `import_windows_timezones.php` per URL und
schreibt Dateien, das würde im Store-Review unter Punkt 1 auffallen).

Die bis iCalcreator 2.40.x genutzte `RegulateTimezoneFactory` (Umschreiben von Windows-/
Exchange-Zeitzonen vor dem Parsen) ist seit 2.41.57 aus der Lib entfallen; ihre Aufgabe
übernimmt `iCalImporter::regulateTimezones()`:
- MS-Namen ("W. Europe Standard Time") über die portierte Offset-Tabelle `MS_TIMEZONE_TO_OFFSET`
- Exchange-Displaynamen ("(UTC+01:00) Amsterdam, ...") über den Offset im Namen
- reine Offsets ("+02", "GMT+0200") auf DST-freie `Etc/GMT∓H`-Zonen (Vorzeichen invertiert!)
- TZID-Bereinigung um `"` und `\`
- unbekannte Namen: Offset aus der VTIMEZONE-Definition, letzter Fallback lokale Zeitzone

Wichtig: iCalcreator 2.41.x wirft beim Parsen für unbekannte TZIDs eine Exception (der ganze
Kalender ginge verloren) — deshalb muss regulateTimezones alle TZIDs auflösen.

## Tests

- **Modultests gegen den Kernel-Stub** (`symcon/SymconStubs`, Submodul `tests/stubs`, gepinnt
  auf `be1e942`), gemeinsamer Aufbau in `tests/harness.php`:
  - Netz-Naht: nur `fetchUrl()` (der curl-Aufruf) ist überschrieben und liefert `$urlAntwort`
    ([Inhalt|false, curl-Nr., curl-Text], Helfer `antwortKalender`/`antwortInhalt`/
    `antwortCurlFehler`, SabreDAV-Fehlerdokument `SABRE_NICHT_ANGEMELDET`). Auswertung,
    Statuszuordnung und Log laufen im echten Modulcode; ohne gesetzte Antwort wirft die Harness.
  - `php tests/check-status-log.php` — MCP-Regeln 3/4/16: jede Störung einmal als Warnung mit
    Art und nächstem Schritt, kein Rauschen bei Wiederholung, Behebung einmal als Meldung, kein
    URL-Pfad (Token) im Log, Selbsttest schreibt nichts ins Log.
  - Util Control (für `UC_FindReferences` beim Löschen von Notifier-Variablen) stellt die
    Harness als `UtilControlAttrappe` samt globaler Funktion; Referenzen setzt der Test.
  - Medienobjekte legt der Test selbst an (`IPS_CreateMedia`, `IPS_SetMediaContent`; der
    Stub kann sie seit `31f2e04`). `php tests/check-media.php` — Kalender aus einem Dokument,
    gelöschtes und leeres Medienobjekt bei ApplyChanges, Abruf-Timer und Selbsttest (kein
    Abbruch, ohne URL Status 201, mit URL gilt die URL und der Selbsttest warnt nur).
    **Medienobjekte nur nach `IPS_MediaExists` lesen**, die Quelle wählt
    `CheckCalendarMediaID()` für Status, Abruf und Selbsttest gleich.
  - `php tests/check-memory.php` — Speichergrenze: **nie im Konstruktor anheben**, sondern
    über `raiseMemoryLimitForImport()` direkt vor dem Import (Abruf und Selbsttest), eine
    höhere oder unbegrenzte Grenze bleibt. Das Parsen eines 1-MB-Kalenders braucht rund 85 MB,
    unabhängig vom Cache-Fenster (gemessen 02.11.2026 an `icloud-ausnahmen`), mehr als die
    64 MB einer SymBox.
  - `php tests/check-notifier.php` — Status, Timer, Kalenderabruf, Notifier (Text, Regex,
    ungültiger Ausdruck, Vorlauf), Entfernen samt Referenzschutz, Störung und Erholung,
    deaktivierte Instanz. Termine liegen relativ zu jetzt.
  - `php tests/check-selftest.php` — `ICCR_RunSelfTest`: jede Störung mit Art und nächstem
    Schritt, Schlusszeile, und vor allem **keine Nebenwirkung** (Status, Variablen, Cache, Timer).
    Seit build 140 läuft die Ausgabe über `Translate()`; `statusText()` bleibt englisch (das Log ist
    durchweg englisch), der Selbsttest übersetzt dessen Werte selbst. Der Stub übersetzt nicht:
    `iCalCalendarReaderHarness::$sprache = 'de'` lädt `locale.json`, und der Test verlangt für acht
    Fälle, dass keine Zeile englisch bleibt. Neue `statusText()`-Werte brauchen deshalb einen
    `locale.json`-Eintrag, den `check_locale.php` nicht verlangt.
  - `php tests/check-variable-registration.php` — Idents, Typen, Positionen der Notifier-Variablen.
  - `php tests/check-timeout.php` — Property `Timeout` (Standard, Grenzen, Formularfeld,
    Übersetzung), Hinweis auf die Einstellung in Log-Warnung und Selbsttest bei Status 207,
    Abrufsperre (übersprungener zweiter Abruf, Freigabe nach Ausnahme, Verfall). Die Netz-Naht
    `fetchUrl()` bekommt den Timeout als fünften Parameter, die Harness hält ihn in `$urlTimeouts`
    fest; `$waehrendAbruf` läuft einmal mitten im Abruf.
  - `php tests/check-read-lock.php` — Abrufsperre mit mehreren Abrufen (Übernehmen neben einem
    Timer-Abruf, fremder PHP-Thread, gleiche Sekunde), Knopf „Kalender laden“ (der Test führt
    dessen `onClick` aus), Rat zum Timeout nur bei curl 28.
- `php tests/check-compatibility.php` — `compatibility.version` mindestens 8.1 (wegen
  `IPSModuleStrict`), `compatibility.date` 0, beide README nennen dieselbe Version.
- `php tests/check_presentations.php` — Darstellungen gegen bekannte Presentation-GUIDs.
- `php tests/check_locale.php` — Übersetzungs-Vollständigkeit (Translate-Texte vs. locale.json).
- `php tests/check-readme.php` — Doku-Sperrklinke (README de/en gegen Modul, bekannte Lücken
  in `tests/readme-bekannt.json`).
- `php tests/check-import-regression.php` — Import-Regressionstest über 18 Testkalender in
  `tests/fixtures/kalender/*.ics.gz` (committet). Festes Referenzdatum, Vergleich von Anzahl,
  Fehlerzahl und Prüfsumme gegen `tests/check-import-regression.golden.json`; ohne Fixtures rot.
  Nach beabsichtigten Verhaltensänderungen: `php tests/check-import-regression.php --update`.
- **Fixtures sind neutralisierte Anwender-Mitschnitte.** Die Originale liegen privat in
  `docs/Examples/Testdaten` (per `.gitignore` ausgeschlossen, nie committen).
  `php tests/werkzeuge/neutralisiere_kalender.php` ersetzt alle Freitexte und Adressen
  formgetreu (Buchstabe bleibt Buchstabe, Ziffer bleibt Ziffer, gleiche Texte gleich), lässt
  Zeiten, Regeln und Zeitzonen stehen und belegt danach je Kalender, dass der Import vorher und
  nachher dieselben Termine liefert (Exit 1 sonst). Neuer Mitschnitt: Datei dort ablegen,
  neutralen Namen in `ZUORDNUNG` eintragen, Werkzeug laufen lassen, Golden mit `--update`.
  Vor dem Commit die entpackten Fixtures auf Namen, Adressen und Orte durchsehen.
- `tests/lib/kalender_import.php` — gemeinsamer Import-Aufruf für Test und Werkzeug.
- CI: `.github/workflows/check.yml` (PHP 8.4, Checkout mit Submodulen): Code-Stil mit
  php-cs-fixer gegen das Regelwerk im Submodul `.style` (`--dry-run`; die gebündelten Libs
  `libs/iCalcreator-master` und `libs/php-rrule-master` sind per `.style-exclude`
  ausgenommen), php -l, JSON-Validität, MCP-Prüfung, danach **alle `tests/*.php`** per Glob
  (ein neuer Test läuft ohne Workflow-Änderung mit).

## Konventionen

- Version/Build und die Rolle von `T:\modules` als Produktivverzeichnis: siehe globale
  `CLAUDE.md`, Abschnitte „Symcon: Build-/Versionspflege in Modul-Repos" und „Symcon:
  Referenz-Checkliste für Modul-Repos".
