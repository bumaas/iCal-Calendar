iCal Calendar in Symcon lesen und verarbeiten
===

[![Version](https://img.shields.io/badge/Symcon%20Version-8.1%20%3E-green.svg)](https://www.symcon.de/de/service/dokumentation/)
[![Checks](https://github.com/bumaas/iCal-Calendar/actions/workflows/check.yml/badge.svg)](https://github.com/bumaas/iCal-Calendar/actions/workflows/check.yml)

Diese Bibliothek beinhaltet ein Modul zur Einspeisung von Kalenderinformationen im iCal-Format in Symcon:
* **iCal Calendar Reader**

[English version](README.en.md)

**Inhaltverzeichnis**

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Software-Installation](#3-software-installation)
4. [Einrichten der Instanzen in Symcon](#4-einrichten-der-instanzen-in-symcon)
5. [Statusvariablen und Darstellungen](#5-statusvariablen-und-darstellungen)
6. [Visualisierung](#6-visualisierung)
7. [PHP-Befehlsreferenz](#7-php-befehlsreferenz)

### 1. Funktionsumfang

Das Modul dient dem Einlesen von Kalenderdaten in Symcon (getestet mit Google Calendar, ownCloud Calendar, Synology Calendar, iCloud und Office 365). Zum einen können die eingebundenen Kalender auf einfache Weise in der Visualisierung angezeigt werden, zum anderen können eingetragene Termine zum Setzen von Statusvariablen ausgewertet werden.
Die eingelesenen Daten müssen [rfc5545](https://tools.ietf.org/html/rfc5545 "Internet Calendaring and Scheduling Core Object Specification") konform sein.

Damit ist es z. B. sehr einfach möglich, einen zentralen Anwesenheitskalender im Internet zu pflegen, Symcon steuert damit automatisch Heizung, Alarmanlage und Anwesenheitssimulation.

Auch Einträge in öffentlichen Kalendern (z. B. Müllabfuhrtermine, Kinoprogramm, ...) lassen sich ohne viel Skript-Programmierung anzeigen. Z.B. können Abfuhrtermine immer bereits 1 Tag vorher angezeigt werden.

Kalender werden beim Laden unter Berücksichtigung ihrer jeweiligen Zeitzone in die lokale Zeitzone umgerechnet, sich wiederholende Termine werden als mehrere Einzeltermine abgespeichert.

Wie Kalenderdaten aus einer oder mehreren **iCalCalendarReader**-Instanzen in einem Calendar-Control im WebFront angezeigt werden können, ist im Dokument [Kalender im WebFront anzeigen](docs/Examples/readme.md "Kalender im WebFront anzeigen") beschrieben.

Diese Bibliothek nutzt folgende externe Bibliotheken im Verzeichnis `libs`:
* iCalcreator (Version 2.41.92) `https://github.com/iCalcreator/iCalcreator/tags`
* RRULE for PHP (Version 3.0.0 - 2026-07-29) `https://github.com/rlanvin/php-rrule`, MIT-Lizenz


### 2. Voraussetzungen

- Symcon ab Version 8.1
- Kalender im iCal-Format


### 3. Software-Installation

Das Modul wird über den Modul Store installiert.


### 4. Einrichten der Instanzen in Symcon

Unter "Instanz hinzufügen" eine Instanz **iCal Calendar Reader** hinzufügen.  

#### Konfigurationsseite:

| Eigenschaft                    | Typ     | Standardwert           | Beschreibung                                                                                                                                                                                                                                                           |
|--------------------------------|---------|------------------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| active                         | boolean | true                   | aktiviert/deaktiviert die Instanz                                                                                                                                                                                                                                      |
| CalendarServerURL              | string  |                        | URL zur iCal-Quelle                                                                                                                                                                                                                                                    |
| Username                       | string  |                        | Benutzer für den Zugriff auf die Quelle                                                                                                                                                                                                                                |
| Password                       | string  |                        | Passwort dieses Benutzers                                                                                                                                                                                                                                              |
| iCalMediaID                    | integer |                        | Id eines Media Objektes, welches eine Kalenderdatei enthält                                                                                                                                                                                                            |
| DisableSSLVerifyPeer           | boolean | false                  | Deaktivierung der SSL Zertifikatsüberprüfung                                                                                                                                                                                                                           |
| DaysToCache                    | integer | 30                     | Anzahl der Tage, für die Ereignisse in der Zukunft gelesen werden sollen                                                                                                                                                                                               |
| DaysToCacheBack                | integer | 30                     | Anzahl der Tage, für die Ereignisse in der Vergangenheit gelesen werden sollen                                                                                                                                                                                         |
| UpdateFrequency                | integer | 15                     | Alle wieviel Minuten soll die Quelle gelesen werden                                                                                                                                                                                                                    |
| Timeout                        | integer | 30                     | Nach wie vielen Sekunden der Abruf der Quelle abgebrochen wird (5 bis 300, Timeout für den Kalenderabruf). Liefert der Server den Kalender nur langsam aus, den Wert erhöhen |
| WriteDebugInformationToLogfile | boolean | false                  | legt fest, ob die Debug Informationen zusätzlich in das Standard Logfile geschrieben werden sollen. <b>Wichtig:</b> dazu muss der Symcon Spezialschalter 'LogfileVerbose' aktiviert sein                                                                               |
| <b>Notifiers</b>               |         |                        |                                                                                                                                                                                                                                                                        |
| Ident                          | string  | NOTIFIER + lfd. Nummer | Ident der Statusvariablen                                                                                                                                                                                                                                              |
| Find                           | string  |                        | Suchmuster mit dem der Kalendereintrag verglichen wird                                                                                                                                                                                                                 |    
| RegExpression                  | boolean | false                  | Kennzeichnung, ob es sich bei dem Suchmuster um einen regulären Ausdruck ("RegExpr") handelt. <b>Hinweis:</b> Wenn ein Suchmuster als regulärer Ausdruck verwendet wird, wird es vor der Anwendung normalisiert (fehlende Regex-Delimiter werden automatisch ergänzt). |
|
| Prenotify                      | integer | 0                      | Wie viele Minuten vor dem Ereignisstart soll die Statusvariable auf "true" gesetzt werden                                                                                                                                                                              |
| Postnotify                     | integer | 0                      | Wie viele Minuten nach dem Ereignisende soll die Statusvariable auf "true" gesetzt bleiben                                                                                                                                                                             |


#### Einlesen des Kalenders über eine URL
Auf folgendes URL-Format ist bei den unterschiedlichen iCal-Servern zu achten:

**Google:**
`https://calendar.google.com/calendar/ical/(google-username)/private-(secret-hash-string)/basic.ics`  
Zu findem im Google Kalender. Im Hauptbildschirm rechts oben auf das Zahnrad klicken, dort *"Einstellungen"* auswählen. Im folgenden Bildschirm in der Kalenderliste links auf den zu importierenden Kalendernamen klicken. Es folgt ein neuer Bildschirm *"Kalendereinstellungen"*, dort in der Zeile *"Privatadresse im iCal-Format"* den angezeigten Link kopieren.  

**OwnCloud:**
`http[s]://(server-name)[:server-port]/remote.php/dav/calendars/(user-name)/(calendar-name)?export`  
Zu finden in der Kalender-App. Links in der Liste der Kalender auf *"..."* klicken, dann auf *"Link"*. Den erscheinenden Link kopieren und das Suffix `?export` anhängen.  

**Synology:**
`http[s]://(server-name)[:server-port]/caldav/(user-name)/(calendar.name)--(suffix)`  
Zu finden in der Calendar-App. Rechts in der Liste der Kalender das nach unten zeigende Dreieck neben dem Kalendernamen anklicken, *"CalDAV-Konto"* auswählen, in dem Pop-up die Adresse für Thunderbird kopieren.  

**iCloud:**
`https://(server).icloud.com/published/(number)/(secret-hash-string-1)-(secret-hash-string-2)`  
Im macOS Kalender-Programm mit der rechten Maustaste auf den zu importierenden iCloud-Kalender klicken, *"Teilen"* auswählen und *"Öffentlicher Kalender"* auswählen. Den erscheinenden Link kopieren und das Protokoll `webcal` gegen `https` tauschen.
Alternativ kann der Link auch im Webportal https://www.icloud.com/#calendar durch Auswahl der Kalenderfreigabe des zu importierenden Kalenders ermittelt werden. Auch hier muss `webcal` gegen `https` ersetzt werden.   

**Office 365:**
`https://outlook.office.365.com/owa/calendar/...systeme.de/.../calendar.ics`  
In der Outlook Web-App (OWA) in den Einstellungen > Kalender > Geteilte Kalender einen Kalender veröffentlichen und den dazugehörigen ICS Link kopieren.  

#### Einlesen des Kalenders aus einer Datei
Für den Fall, dass eine vorliegende Kalenderdatei mit Terminen (z. B. eine iCal konforme Datei vom Abfallentsorger mit den Abholterminen) übernommen werden soll, so ist diese Datei zunächst in ein Medienobjekt vom Typ "Dokument" in Symcon zu übernehmen. Die Id der Medien Objekts ist dann in der Konfiguration anzugeben. 


Sobald eine URL bzw. eine Media-ID angegeben und gespeichert wurde, beginnt die Synchronisierung. Bei jedem Übernehmen der Einstellungen wird der Kalender sofort gelesen und alle Meldevariablen werden aktualisiert – auch bei einem Aktualisierungsintervall von 0.

Wird das Medienobjekt später gelöscht oder enthält es keine Datei, liest die Instanz stattdessen die Kalender-URL. Ohne URL geht sie in den Status 201 und meldet den Konfigurationsfehler im Log.

Antwortet der Server nicht innerhalb des Timeouts, geht die Instanz in den Status 207 und liest beim nächsten Abruf wieder. Solange ein Abruf läuft, startet das Aktualisierungsintervall keinen zweiten.

Ist die Liste der Meldevariablen ungültig (z. B. per Skript als doppelt kodierter JSON-Text gesetzt), geht die Instanz in den Status 208 und meldet im Log, wie die Liste richtig aussieht; vorhandene Meldevariablen bleiben dabei erhalten.

Fehler beim Zugriff auf den Kalender stehen im Systemlog (Tabreiter **Meldungen** in der Symcon Management Konsole), und zwar **einmal je Störung** als Warnung – mit der Art des Fehlers und dem nächsten Schritt, z. B. „Calendar server https://… not reachable (…) - temporary, reading is retried every 15 minutes“. Hält dieselbe Störung an, folgt bei den weiteren Abrufen kein neuer Eintrag; ist sie behoben, steht einmal „Calendar can be read again“ im Log. Von der URL erscheint dort nur der Server, nicht der Pfad (der bei iCloud & Co. das Zugriffstoken enthält).
Ebenso werden Probleme beim Einlesen einzelner Termine (z. B. eine unbekannte Zeitzone oder eine nicht auswertbare Wiederholungsregel) einmal als Warnung mit ihrer Anzahl und dem ersten Problem gemeldet und erst wieder, wenn sie sich ändern; sind sie verschwunden, steht einmal „Calendar imported without problems again“ im Log. Alle Einzelheiten zeigt die Debug-Ausgabe der Instanz.
Bei abgelehnter Anmeldung, einer ungültigen URL oder einer Antwort ohne Kalenderdaten liest die Instanz erst wieder, wenn die korrigierten Einstellungen übernommen wurden – so wird ein Konto nicht durch wiederholte Fehlversuche gesperrt.


#### Beispiel für Meldevariablen
Am Beispiel eines Müllkalenders soll die Vorgehensweise bei der Erstellung von Meldevariablen erläutert werden.

**Szenario:** <br> 
*In einem Kalender gibt es Einträge für die Müllabholtermine. An den Müllabfuhrtagen soll – getrennt nach den Tonnenarten – eine entsprechende Statusvariable auf 'true' gesetzt werden.*

Die Einträge im Google Kalender lauten

![image](docs/Kalender_Termine.png)

Nun wird für jede zu erstellende Statusvariable ein Eintrag unter "Meldevariablen" angelegt. Im Beispiel soll eine Statusvariable für die Papiertonne erstellt werden. Wenn ein Kalendereintrag mit dem Begriff "Papiertonne" gefunden wird, soll die Statusvariable mit 24 Stunden Vorlauf (=1440 Minuten) und 5 Stunden Nachlauf auf "true" gesetzt werden.
![image](docs/Instanz_Meldevariable_definieren.png)

Bezugspunkte sind Beginn und Ende des Termins: Die Statusvariable ist von Beginn minus Vorlauf bis Ende plus Nachlauf auf "true". Ein ganztägiger Termin beginnt um 0:00 Uhr und endet um 0:00 Uhr des Folgetags. Liegt die Abholung auf einem Dienstag, ist die Variable im Beispiel also von Montag 0:00 Uhr bis Mittwoch 5:00 Uhr "true".
Negative Werte verkleinern das Fenster. Mit einem Nachlauf von -360 Minuten endet es schon am Dienstag um 18:00 Uhr, ein negativer Vorlauf lässt es entsprechend später beginnen.

Als Suchbegriff kann auch ein "Regulärer Ausdruck" verwendet werden. Zum Testen des Ausdrucks gibt es eine Testfunktion.
Ist ein regulärer Ausdruck ungültig, schaltet diese Meldevariable nie; die Zeile wird in der Liste farbig markiert, und unter der Liste steht, welcher Ausdruck betroffen ist (zusätzlich eine Warnung im Log). Die übrigen Meldevariablen und das Lesen des Kalenders laufen dabei weiter.
![image](docs/Testfunktion_RegExpr.png)
Es gibt aber auch im Web verschiedene Seiten (z. B. [regular expressions 101](https://regex101.com/)), die beim Ausformulieren von Suchmustern helfen.


Die gleiche Vorgehensweise gilt für die anderen Tonnen:

![image](docs/Instanz_Meldevariablen_Liste.png)

Nachdem die Instanz gesichert wurde, gibt es dann im Objektbaum die folgenden Variablen:

![image](docs/Objektbaum_Statusvariablen.png)

Die Statusvariablen können im Objektbaum zur besseren Übersicht nach Belieben umbenannt werden: 

![image](docs/Objektbaum_Statusvariablen_umbenannt.png)

### 5. Statusvariablen und Darstellungen

Für jede in der Instanz angelegte Meldevariable wird eine Statusvariable mit dem Ident 'NOTIFIER' und einer laufenden Nummer angelegt.
Die jeweilige Statusvariable zeigt an, ob ein Kalendereintrag unter Berücksichtigung der im Modul angegebenen Zeiten und des angegebenen Filters aktiv ist.

Es werden keine eigenen Variablenprofile angelegt.


### 6. Visualisierung

Die Meldevariablen haben die Darstellung „Schalter“ und lassen sich so direkt in der Visualisierung anzeigen.


### 7. PHP-Befehlsreferenz

`json_string ICCR_GetCachedCalendar(integer $InstanceID);`   
Gibt ein Array mit den zwischengespeicherten und in die lokale Zeitzone übertragenen Kalenderdaten als JSON-codierten String aus.

`void ICCR_TriggerNotifications(integer $InstanceID);`   
Forciert eine sofortige Überprüfung, ob die Statusvariablen aktualisiert werden müssen.
Diese Funktion wird intern jede Minute aufgerufen.  

`json_string ICCR_UpdateCalendar(integer $InstanceID);`   
Forciert ein sofortiger Neuladen des Kalenders.
Diese Funktion wird intern regelmäßig, wie im Aktualisierungsintervall konfiguriert, aufgerufen.
Gibt ein Array mit den zwischengespeicherten und in die lokale Zeitzone übertragenen Kalenderdaten als JSON-kodierten String aus. 
Scheitert das Lesen oder läuft noch ein anderer Abruf, ist das Ergebnis `null`.
 
`json_string ICCR_GetNotifierPresenceReason(integer $InstanceID, string $ident);`   
Gibt den Termin, der die Meldevariable mit dem Ident `$ident` (z. B. `NOTIFIER1`) bei der letzten Auswertung aktiv gemacht hat, als JSON-kodierten String aus; war sie inaktiv oder noch nicht ausgewertet, `[]`.
Ein unbekannter Ident wird als Warnung gemeldet, die die gültigen Idents nennt.

`string ICCR_RunSelfTest(integer $InstanceID);`   
Prüft die Instanz und gibt das Ergebnis als Text aus, eine Zeile je Prüfung (Quelle, Import, Cache, Meldevariablen) samt nächstem Schritt bei Fehlern; die letzte Zeile lautet `N Fehler, M Warnungen`. Die Texte erscheinen in der Sprache der Symcon-Installation.
Der Kalender wird dabei gelesen, verändert wird nichts (kein Status, keine Variablen, kein Cache). Im Formular steht dafür der Knopf „Selbsttest ausführen“.
