<?php

declare(strict_types=1);

/**
 * Modultest gegen den Kernel-Stub: Timeout des Kalenderabrufs (Forum t/45081/1193, 03.12.2026).
 *
 * Der Abruf brach fest nach 30 Sekunden ab. Ein Kalender hinter einem langsamen Gateway (DavMail
 * vor Exchange) braucht länger, der Anwender hatte den Wert deshalb in der module.php geändert.
 * Jetzt steht er als Eigenschaft „Timeout" unter den Expertenparametern (Standard 30, 5 bis 300
 * Sekunden), und die Meldung zur Zeitüberschreitung nennt die Einstellung.
 *
 * Ein längerer Abruf kann länger dauern als das Abrufintervall. Solange einer läuft, überspringt
 * der Abruf-Timer deshalb den nächsten. Die Sperre läuft von selbst ab, damit ein abgebrochener
 * Abruf (Speichergrenze beim Import) die Instanz nicht dauerhaft blockiert.
 *
 * Aufruf: php tests/check-timeout.php
 */

require_once __DIR__ . '/harness.php';

date_default_timezone_set('Europe/Berlin');

const SPERRE = 'ReadingSince'; // Buffer mit dem Beginn des laufenden Abrufs

function element(array $elemente, string $name): ?array
{
    foreach ($elemente as $e) {
        if (($e['name'] ?? '') === $name) {
            return $e;
        }
        if (isset($e['items']) && ($treffer = element($e['items'], $name)) !== null) {
            return $treffer;
        }
    }
    return null;
}

/** Panel, das ein Element mit diesem Namen direkt enthält */
function panelVon(array $elemente, string $name): string
{
    foreach ($elemente as $e) {
        foreach ($e['items'] ?? [] as $kind) {
            if (($kind['name'] ?? '') === $name) {
                return (string) ($e['caption'] ?? '');
            }
        }
    }
    return '';
}

function eigenschaft(int $id, string $name): mixed
{
    try {
        return IPS_GetProperty($id, $name);
    } catch (Throwable) {
        return null;
    }
}

function setze(int $id, string $name, mixed $wert): void
{
    try {
        IPS_SetProperty($id, $name, $wert);
    } catch (Throwable) {
        // ohne die Eigenschaft (Stand vor der Änderung) scheitern die Prüfungen danach
    }
}

function warnungen(iCalCalendarReaderHarness $m): array
{
    $liste = [];
    foreach ($m->logsSeitMarke() as $e) {
        if ($e['Type'] === KL_WARNING) {
            $liste[] = $e['Message'];
            echo '      | ' . $e['Message'] . "\n";
        }
    }
    $m->logsZuruecksetzen();
    return $liste;
}

$m  = neueInstanz();
$id = $m->instanzId();
$m->urlAntwort = antwortKalender(kalender());
IPS_SetProperty($id, 'CalendarServerURL', 'https://kalender.example/test.ics');
IPS_ApplyChanges($id);

// --- 1. Standardwert
echo "Standardwert\n";
pruefe(eigenschaft($id, 'Timeout') === 30, 'Eigenschaft Timeout, Standard 30 Sekunden');
pruefe(end($m->urlTimeouts) === 30, 'der Abruf läuft mit 30 Sekunden (' . end($m->urlTimeouts) . ')');

// --- 2. eingestellter Wert
echo "\nEingestellter Wert\n";
setze($id, 'Timeout', 120);
IPS_ApplyChanges($id);
pruefe(end($m->urlTimeouts) === 120, 'Abruf beim Übernehmen mit 120 Sekunden (' . end($m->urlTimeouts) . ')');
$m->UpdateCalendar();
pruefe(end($m->urlTimeouts) === 120, 'Abruf des Timers mit 120 Sekunden (' . end($m->urlTimeouts) . ')');
$m->RunSelfTest();
pruefe(end($m->urlTimeouts) === 120, 'Selbsttest mit 120 Sekunden (' . end($m->urlTimeouts) . ')');

// --- 3. Werte außerhalb des Bereichs (per Skript gesetzt, das Formular lässt sie nicht zu)
echo "\nWerte außerhalb des Bereichs\n";
setze($id, 'Timeout', 0);
IPS_ApplyChanges($id);
pruefe(end($m->urlTimeouts) === 5, '0 wäre bei curl „ohne Grenze": es gelten 5 Sekunden (' . end($m->urlTimeouts) . ')');
setze($id, 'Timeout', 100000);
IPS_ApplyChanges($id);
pruefe(end($m->urlTimeouts) === 300, '100000: es gelten 300 Sekunden (' . end($m->urlTimeouts) . ')');

// --- 4. Formular
echo "\nFormular\n";
$form = json_decode($m->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
$feld = element($form['elements'], 'Timeout') ?? [];
pruefe(($feld['type'] ?? '') === 'NumberSpinner', 'Zahlenfeld Timeout vorhanden');
pruefe(panelVon($form['elements'], 'Timeout') === 'Expert Parameters', 'unter den Expertenparametern');
pruefe(($feld['suffix'] ?? '') === 'seconds', 'Einheit Sekunden');
pruefe(($feld['minimum'] ?? null) === 5 && ($feld['maximum'] ?? null) === 300, 'Bereich 5 bis 300');
$de = json_decode((string) file_get_contents(dirname(__DIR__) . '/iCalCalendarReader/locale.json'), true, 512, JSON_THROW_ON_ERROR)['translations']['de'];
$caption = (string) ($feld['caption'] ?? '');
pruefe($caption !== '' && isset($de[$caption]) && $de[$caption] !== $caption, 'Beschriftung übersetzt (' . ($de[$caption] ?? '-') . ')');

// --- 5. Zeitüberschreitung: Log und Selbsttest nennen die Einstellung
echo "\nZeitüberschreitung\n";
setze($id, 'Timeout', 120);
IPS_ApplyChanges($id);
$m->logsZuruecksetzen();
$m->urlAntwort = antwortCurlFehler(28, 'Operation timed out after 120001 milliseconds with 0 bytes received');
$m->UpdateCalendar();
$logs = warnungen($m);
pruefe(IPS_GetInstance($id)['InstanceStatus'] === 207, 'Status 207');
pruefe(count($logs) === 1 && str_contains($logs[0], 'Timeout reading the calendar') && str_contains($logs[0], 'retried every 15 minutes'), 'eine Warnung mit Art und „wird erneut versucht"');
pruefe(count($logs) === 1 && str_contains($logs[0], 'Expert Parameters') && str_contains($logs[0], '120 seconds'), 'Warnung nennt die Einstellung und den geltenden Wert');
$text = $m->RunSelfTest();
echo preg_replace('/^/m', '      | ', $text) . "\n";
pruefe(str_contains($text, 'timeout (status 207)'), 'Selbsttest: Art des Fehlers mit Statuscode');
pruefe(str_contains($text, 'Expert Parameters') && str_contains($text, '120'), 'Selbsttest nennt die Einstellung und den geltenden Wert');
$m->urlAntwort = antwortCurlFehler(7, 'Failed to connect to kalender.example port 443');
pruefe(!str_contains($m->RunSelfTest(), 'Expert Parameters'), 'Verbindungsfehler: kein Hinweis auf den Timeout');

iCalCalendarReaderHarness::$sprache = 'de';
$m->urlAntwort = antwortCurlFehler(28, 'Operation timed out after 120001 milliseconds with 0 bytes received');
$text = $m->RunSelfTest();
echo preg_replace('/^/m', '      | ', $text) . "\n";
pruefe(str_contains($text, 'Expertenparameter') && str_contains($text, $de[$caption] ?? "\0"), 'deutscher Selbsttest nennt Panel und Feld wie das Formular');
iCalCalendarReaderHarness::$sprache = null;

$m->urlAntwort = antwortKalender(kalender());
$m->UpdateCalendar();
pruefe(IPS_GetInstance($id)['InstanceStatus'] === IS_ACTIVE, 'nach der Zeitüberschreitung liest der Timer weiter');

// --- 6. kein zweiter Abruf, solange einer läuft
echo "\nAbruf läuft noch\n";
$abrufe   = $m->urlAbrufe;
$zweiter  = 'nicht gelaufen';
$m->waehrendAbruf = static function () use ($m, &$zweiter): void {
    $zweiter = $m->UpdateCalendar();
};
$erster = $m->UpdateCalendar();
pruefe($zweiter === null, 'Abruf-Timer während eines laufenden Abrufs: übersprungen (null)');
pruefe($m->urlAbrufe === $abrufe + 1, 'der Server wurde nur einmal gefragt (' . ($m->urlAbrufe - $abrufe) . ')');
pruefe(is_string($erster) && count(json_decode($erster, true)) === 2, 'der laufende Abruf liefert den Kalender');
pruefe(IPS_GetInstance($id)['InstanceStatus'] === IS_ACTIVE, 'Status bleibt 102');

$abrufe = $m->urlAbrufe;
pruefe(is_string($m->UpdateCalendar()) && $m->urlAbrufe === $abrufe + 1, 'danach liest der nächste Abruf wieder');

// Ausnahme mitten im Abruf: die Sperre bleibt nicht stehen
$m->waehrendAbruf = static function (): void {
    throw new RuntimeException('Abbruch im Abruf');
};
try {
    $m->UpdateCalendar();
} catch (RuntimeException) {
}
$abrufe = $m->urlAbrufe;
pruefe(is_string($m->UpdateCalendar()) && $m->urlAbrufe === $abrufe + 1, 'nach einer Ausnahme im Abruf liest der nächste wieder');

// Sperre eines fremden, noch laufenden Abrufs (anderer PHP-Thread)
$m->setzePuffer(SPERRE, (string) time());
$abrufe = $m->urlAbrufe;
pruefe($m->UpdateCalendar() === null && $m->urlAbrufe === $abrufe, 'frische Sperre: Abruf-Timer überspringt');
$vorher = $m->urlAbrufe;
$text   = $m->RunSelfTest();
pruefe($m->urlAbrufe === $vorher + 1 && str_contains($text, 'Source: URL readable'), 'der Selbsttest liest trotzdem');
$m->setzePuffer(SPERRE, (string) time());
IPS_ApplyChanges($id);
pruefe($m->urlAbrufe === $vorher + 2, 'das Übernehmen liest trotzdem (geänderte Einstellungen gelten sofort)');

// abgebrochener Abruf (Fatal, Neustart des PHP-Threads): die Sperre läuft von selbst ab
$m->setzePuffer(SPERRE, (string) (time() - 3600));
$abrufe = $m->urlAbrufe;
pruefe(is_string($m->UpdateCalendar()) && $m->urlAbrufe === $abrufe + 1, 'eine Stunde alte Sperre blockiert nicht');

ergebnis();
