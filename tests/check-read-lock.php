<?php

declare(strict_types=1);

/**
 * Modultest gegen den Kernel-Stub: Abrufsperre und ihre Meldungen (Code-Review vom 03.12.2026
 * über build 151, Befunde 1 bis 3).
 *
 * 1. Der Knopf „Kalender laden“ meldete „Fehler!“, wenn der Abruf nur übersprungen wurde, weil
 *    schon einer lief. ICCR_UpdateCalendar liefert in beiden Fällen null.
 * 2. Jeder Abruf räumte die Sperre am Ende ab, auch wenn daneben noch ein anderer lief. Ein
 *    Übernehmen während eines laufenden Timer-Abrufs gab sie frei, und der nächste Timer las
 *    daneben. Die Sperre führt jetzt jeden laufenden Abruf einzeln.
 * 3. curl-Fehler 35 (TLS-Handshake) führt wie die Zeitüberschreitung zu Status 207 und bekam
 *    deshalb den Rat, den Timeout zu erhöhen. Der Rat gilt nur für curl-Fehler 28.
 *
 * Aufruf: php tests/check-read-lock.php
 */

require_once __DIR__ . '/harness.php';

date_default_timezone_set('Europe/Berlin');

const SPERRE = 'ReadingSince'; // Buffer mit dem Beginn der laufenden Abrufe

// Meldung von curl 8.17 mit OpenSSL 3.5 zu einem Server, der auf dem angefragten Port kein TLS
// spricht (erzeugt am 03.12.2026 mit dem CLI-PHP gegen einen HTTP-Port, unverändert übernommen).
const CURL_35 = 'TLS connect error: error:0A00010B:SSL routines::wrong version number';

// Der Knopf ruft die Modulfunktion über ihren globalen Namen; im Test führt er zur Instanz.
if (!function_exists('ICCR_UpdateCalendar')) {
    function ICCR_UpdateCalendar(int $id): ?string
    {
        return IPS\InstanceManager::getInstanceInterface($id)->UpdateCalendar();
    }
}

function aktion(array $elemente, string $caption): ?array
{
    foreach ($elemente as $e) {
        if (($e['caption'] ?? '') === $caption && isset($e['onClick'])) {
            return $e;
        }
        if (isset($e['items']) && ($treffer = aktion($e['items'], $caption)) !== null) {
            return $treffer;
        }
    }
    return null;
}

/** Führt das Skript eines Formularknopfs aus, wie es die Konsole tut, und liefert seine Ausgabe. */
function druecke(iCalCalendarReaderHarness $m, string $caption): string
{
    $form   = json_decode($m->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
    $skript = (string) (aktion($form['actions'], $caption)['onClick'] ?? 'echo "Knopf fehlt";');
    $id     = $m->instanzId();
    ob_start();
    try {
        eval($skript);
    } finally {
        $ausgabe = (string) ob_get_clean();
    }
    return trim($ausgabe);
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

$de         = json_decode((string) file_get_contents(dirname(__DIR__) . '/iCalCalendarReader/locale.json'), true, 512, JSON_THROW_ON_ERROR)['translations']['de'];
$laeuftNoch = 'Another read is still running, try again when it has finished.';

// --- 1. Knopf „Kalender laden“
echo "Knopf „Kalender laden“\n";
$text = druecke($m, 'Load calendar');
pruefe(str_contains($text, 'The following dates are read:') && str_contains($text, 'Arzttermin'), 'ohne laufenden Abruf zeigt er die Termine');

$m->setzePuffer(SPERRE, (string) time()); // Abruf eines anderen PHP-Threads läuft
$abrufe = $m->urlAbrufe;
$text   = druecke($m, 'Load calendar');
echo '      | ' . $text . "\n";
pruefe($m->urlAbrufe === $abrufe, 'während eines laufenden Abrufs liest er nicht daneben');
pruefe(!str_contains($text, 'Error!'), 'und meldet keinen Fehler');
pruefe($text === $laeuftNoch, 'sondern, dass noch ein Abruf läuft');
pruefe(isset($de[$laeuftNoch]) && $de[$laeuftNoch] !== $laeuftNoch, 'der Text ist übersetzt (' . ($de[$laeuftNoch] ?? '-') . ')');
$m->setzePuffer(SPERRE, '');

$m->urlAntwort = antwortCurlFehler(7, 'Failed to connect to kalender.example port 443');
$text          = druecke($m, 'Load calendar');
pruefe($text === 'Error!', 'ein gescheiterter Abruf bleibt ein Fehler (' . $text . ')');
$m->urlAntwort = antwortKalender(kalender());
$m->UpdateCalendar();
pruefe(IPS_GetInstance($id)['InstanceStatus'] === IS_ACTIVE, 'danach wieder Status 102');

// --- 2. Die Sperre gehört dem Abruf, der sie gesetzt hat
echo "\nÜbernehmen während eines laufenden Timer-Abrufs\n";
$abrufe  = $m->urlAbrufe;
$dritter = 'nicht gelaufen';
// Abruf A (Timer) läuft. Mittendrin übernimmt der Anwender (Abruf B, liest immer und wird
// vor A fertig), danach feuert der Timer wieder (C).
$m->waehrendAbruf = static function () use ($m, $id, &$dritter): void {
    IPS_ApplyChanges($id);
    $dritter = $m->UpdateCalendar();
};
$erster = $m->UpdateCalendar();
pruefe($dritter === null, 'der Timer überspringt weiter, solange der erste Abruf läuft');
pruefe($m->urlAbrufe === $abrufe + 2, 'der Server wurde zweimal gefragt, nicht dreimal (' . ($m->urlAbrufe - $abrufe) . ')');
pruefe(is_string($erster) && count(json_decode($erster, true)) === 2, 'der erste Abruf liefert den Kalender');
$abrufe = $m->urlAbrufe;
pruefe(is_string($m->UpdateCalendar()) && $m->urlAbrufe === $abrufe + 1, 'sind beide fertig, liest der Timer wieder');

echo "\nÜbernehmen neben dem Abruf eines anderen PHP-Threads\n";
$fremd = time() - 10;
$m->setzePuffer(SPERRE, (string) $fremd);
$abrufe = $m->urlAbrufe;
IPS_ApplyChanges($id);
pruefe($m->urlAbrufe === $abrufe + 1, 'das Übernehmen liest');
pruefe($m->UpdateCalendar() === null && $m->urlAbrufe === $abrufe + 1, 'der fremde Abruf läuft noch: der Timer überspringt weiter');
$m->setzePuffer(SPERRE, '');

echo "\nZwei Abrufe in derselben Sekunde\n";
$abrufe  = $m->urlAbrufe;
$dritter = 'nicht gelaufen';
$m->waehrendAbruf = static function () use ($m, $id, &$dritter): void {
    IPS_ApplyChanges($id); // beginnt in derselben Sekunde wie der laufende Abruf
    $dritter = $m->UpdateCalendar();
};
$m->setzePuffer(SPERRE, '');
IPS_ApplyChanges($id);
pruefe($dritter === null && $m->urlAbrufe === $abrufe + 2, 'der zweite gibt nur seinen eigenen Eintrag frei (' . ($m->urlAbrufe - $abrufe) . ' Abrufe)');
$abrufe = $m->urlAbrufe;
pruefe(is_string($m->UpdateCalendar()) && $m->urlAbrufe === $abrufe + 1, 'danach ist die Sperre leer');

echo "\nVerwaister Eintrag neben einem laufenden Abruf\n";
$m->setzePuffer(SPERRE, (string) (time() - 3600));
$abrufe   = $m->urlAbrufe;
$zweiter  = 'nicht gelaufen';
$m->waehrendAbruf = static function () use ($m, &$zweiter): void {
    $zweiter = $m->UpdateCalendar();
};
$erster = $m->UpdateCalendar();
pruefe(is_string($erster) && $zweiter === null && $m->urlAbrufe === $abrufe + 1, 'der alte Eintrag blockiert nicht, der laufende Abruf sperrt');
$abrufe = $m->urlAbrufe;
pruefe(is_string($m->UpdateCalendar()) && $m->urlAbrufe === $abrufe + 1, 'danach liest der Timer wieder');

// --- 3. Rat zum Timeout nur bei einer Zeitüberschreitung
echo "\nTLS-Handshake scheitert (curl-Fehler 35)\n";
$m->logsZuruecksetzen();
$m->urlAntwort = antwortCurlFehler(35, CURL_35);
$m->UpdateCalendar();
$logs = warnungen($m);
pruefe(IPS_GetInstance($id)['InstanceStatus'] === 207, 'Status 207 wie bisher');
pruefe(count($logs) === 1 && str_contains($logs[0], 'curl error 35') && str_contains($logs[0], 'retried every 15 minutes'), 'eine Warnung mit Ursache und „wird erneut versucht“');
pruefe(count($logs) === 1 && !str_contains($logs[0], 'Expert Parameters'), 'die Warnung rät nicht zum Timeout');
$text = $m->RunSelfTest();
echo preg_replace('/^/m', '      | ', $text) . "\n";
pruefe(str_contains($text, '(status 207)') && !str_contains($text, 'Expert Parameters'), 'der Selbsttest rät nicht zum Timeout');
pruefe(str_contains($text, 'Server not reachable: try again later'), 'er rät, es später erneut zu versuchen');

echo "\nZeitüberschreitung (curl-Fehler 28)\n";
$m->urlAntwort = antwortKalender(kalender());
$m->UpdateCalendar();
$m->logsZuruecksetzen();
$m->urlAntwort = antwortCurlFehler(28, 'Operation timed out after 30001 milliseconds with 0 bytes received');
$m->UpdateCalendar();
$logs = warnungen($m);
pruefe(count($logs) === 1 && str_contains($logs[0], 'Expert Parameters') && str_contains($logs[0], '30 seconds'), 'die Warnung nennt weiter die Einstellung');
pruefe(str_contains($m->RunSelfTest(), 'Expert Parameters'), 'der Selbsttest ebenso');

ergebnis();
