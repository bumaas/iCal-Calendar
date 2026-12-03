<?php

declare(strict_types=1);

/*
 * Gemeinsamer Testrahmen: bindet iCalCalendarReader an den offiziellen Kernel-Stub
 * (symcon/SymconStubs, Submodul tests/stubs, gepinnt auf 31f2e04).
 * Von testsuite.php anlegen erzeugt - Netz-Naht und modulspezifische Helfer sind ein
 * TODO-Grundgerüst, kein fertiger Testrahmen. Siehe stub-und-vorlagen.md.
 *
 * Einbinden mit require_once __DIR__ . '/harness.php'; Instanzen über neueInstanz().
 */

require_once __DIR__ . '/stubs/autoload.php';

// PHP-Warnungen/-Notices sollen Tests abbrechen, nicht still durchlaufen.
set_error_handler(static function (int $nr, string $text, string $datei, int $zeile): bool {
    if (!(error_reporting() & $nr)) {
        return false;
    }
    if ($nr & (E_USER_ERROR | E_USER_WARNING | E_WARNING | E_NOTICE)) {
        throw new ErrorException($text, 0, $nr, $datei, $zeile);
    }
    return false;
});

require_once dirname(__DIR__) . '/iCalCalendarReader/module.php';

final class iCalCalendarReaderHarness extends iCalCalendarReader
{
    public const MODULE_ID = '{5127CDDC-2859-4223-A870-4D26AC83622C}'; // iCalCalendarReader/module.json

    /**
     * Netz-Naht: fetchUrl() ist der einzige Netzzugriff (curl). Ist $urlAntwort gesetzt,
     * liefert die Harness stattdessen [Inhalt oder false, curl-Fehlernummer, curl-Fehlertext]
     * - kein echter Abruf. Auswertung, Statuszuordnung und Log laufen im echten Modulcode.
     * Bequem setzen mit antwortKalender(), antwortInhalt(), antwortCurlFehler().
     *
     * @var array{0: string|false, 1: int, 2: string}|null
     */
    public ?array $urlAntwort = null;
    public int $urlAbrufe     = 0;
    /** @var list<int> Timeout in Sekunden je Abruf, -1 = das Modul hat keinen übergeben */
    public array $urlTimeouts = [];
    /** läuft einmal mitten im nächsten Abruf, z. B. für einen zweiten Abruf währenddessen */
    public ?Closure $waehrendAbruf = null;

    protected function fetchUrl(string $url, string $username, string $password, bool $disableSslVerification, int $timeoutSeconds = -1): array
    {
        if ($this->urlAntwort === null) {
            throw new RuntimeException('Test ohne $urlAntwort würde echt ins Netz gehen');
        }
        $this->urlAbrufe++;
        $this->urlTimeouts[] = $timeoutSeconds;
        if ($this->waehrendAbruf !== null) {
            $dabei               = $this->waehrendAbruf;
            $this->waehrendAbruf = null;
            $dabei();
        }
        return $this->urlAntwort;
    }

    /** Instanz-Buffer von außen setzen, z. B. die Sperre eines abgebrochenen Abrufs */
    public function setzePuffer(string $name, string $daten): void
    {
        $this->SetBuffer($name, $daten);
    }

    /** @var list<array{0: string, 1: mixed}> jedes SetValue */
    public array $writes = [];
    /** @var list<int> jedes SetStatus */
    public array $status = [];
    /** @var array<string, int> letztes SetTimerInterval je Timer */
    public array $timer  = [];
    /** null = Schlüssel zurückgeben wie der Stub, 'de' = Übersetzung aus locale.json */
    public static ?string $sprache = null;
    private int $logOffset = 0;

    public function Translate(string $Text): string
    {
        if (self::$sprache === null) {
            return parent::Translate($Text);
        }
        static $uebersetzungen = null;
        $uebersetzungen ??= json_decode(file_get_contents(dirname(__DIR__) . '/iCalCalendarReader/locale.json'), true, 512, JSON_THROW_ON_ERROR)['translations'];
        return $uebersetzungen[self::$sprache][$Text] ?? $Text;
    }

    protected function getTime(): int
    {
        return time();
    }

    protected function SetValue(string $Ident, mixed $Value): bool
    {
        $ok = parent::SetValue($Ident, $Value);
        $this->writes[] = [$Ident, $Value];
        return $ok;
    }

    protected function SetStatus(int $Status): bool
    {
        $this->status[] = $Status;
        return parent::SetStatus($Status);
    }

    protected function SetTimerInterval(string $Ident, int $Milliseconds): bool
    {
        $this->timer[$Ident] = $Milliseconds;
        return parent::SetTimerInterval($Ident, $Milliseconds);
    }

    /** InstanceID ist im Stub protected - für Tests von außen lesbar machen. */
    public function instanzId(): int
    {
        return $this->InstanceID;
    }

    /** Alle Variablenwerte der Instanz (Ident -> Wert), typgetreu aus dem Kernel-Stub. */
    public function werte(): array
    {
        $werte = [];
        foreach (IPS_GetChildrenIDs($this->InstanceID) as $vid) {
            $obj = IPS_GetObject($vid);
            if ($obj['ObjectType'] === 2 /* Variable */) {
                $werte[$obj['ObjectIdent']] = GetValue($vid);
            }
        }
        return $werte;
    }

    public function logsZuruecksetzen(): void
    {
        $this->logOffset = count(IPS\LogServer::getLogMessages((string) $this->InstanceID));
    }

    /** @return list<array{Message: string, Type: int}> */
    public function logsSeitMarke(): array
    {
        return array_values(array_slice(IPS\LogServer::getLogMessages((string) $this->InstanceID), $this->logOffset));
    }
}

/** Legt eine Instanz im Kernel-Stub an (Create + ApplyChanges laufen in createInstance). */
function neueInstanz(): iCalCalendarReaderHarness
{
    $id = IPS\ObjectManager::registerObject(1 /* Instance */);
    IPS\InstanceManager::createInstance($id, [
        'ModuleID'   => iCalCalendarReaderHarness::MODULE_ID,
        'ModuleName' => 'iCalCalendarReader',
        'ModuleType' => 3,
        'Class'      => iCalCalendarReaderHarness::class,
    ]);
    return IPS\InstanceManager::getInstanceInterface($id);
}

/**
 * Util Control: Das Modul fragt vor dem Löschen einer Notifier-Variable per
 * UC_FindReferences(), ob sie noch verwendet wird. Der Stub kennt weder die Instanz
 * noch die Funktion - beides liefert die Harness; Referenzen setzt der Test über
 * UtilControlAttrappe::$referenzen (Variablen-ID => Liste referenzierender IDs).
 */
final class UtilControlAttrappe extends IPSModuleStrict
{
    public const MODULE_ID = '{B69010EA-96D5-46DF-B885-24821B8C8DBD}';

    /** @var array<int, list<int>> */
    public static array $referenzen = [];
}

function UC_FindReferences(int $InstanceID, int $ID): array
{
    return UtilControlAttrappe::$referenzen[$ID] ?? [];
}

function neueUtilControl(): void
{
    $id = IPS\ObjectManager::registerObject(1 /* Instance */);
    IPS\InstanceManager::createInstance($id, [
        'ModuleID'   => UtilControlAttrappe::MODULE_ID,
        'ModuleName' => 'Util Control',
        'ModuleType' => 0,
        'Class'      => UtilControlAttrappe::class,
    ]);
}

/* Antworten für die Netz-Naht ($m->urlAntwort = …) */
function antwortKalender(string $ics): array
{
    return [$ics, 0, ''];
}

/** Serverantwort ohne Kalender, z. B. ein Fehlerdokument */
function antwortInhalt(string $inhalt): array
{
    return [$inhalt, 0, ''];
}

/** curl scheitert, z. B. 6 = Host unbekannt, 7 = keine Verbindung, 28 = Zeitüberschreitung */
function antwortCurlFehler(int $nummer, string $text): array
{
    return [false, $nummer, $text];
}

/**
 * Fehlerdokument von SabreDAV (ownCloud/Nextcloud/Baikal) bei fehlender Anmeldung - im Format,
 * das AnalyzeUnexpectedResponse() auswertet (d:error mit s:exception und s:message).
 */
const SABRE_NICHT_ANGEMELDET = '<?xml version="1.0" encoding="utf-8"?>' . "\n"
    . '<d:error xmlns:d="DAV:" xmlns:s="http://sabredav.org/ns">' . "\n"
    . '  <s:exception>Sabre\DAV\Exception\NotAuthenticated</s:exception>' . "\n"
    . '  <s:message>No basic authentication headers were found</s:message>' . "\n"
    . '</d:error>';

/* Testdaten für Modultests: Termine relativ zu jetzt (CheckPresence vergleicht mit time()). */

/** Kalender mit zwei Terminen: einer läuft gerade, einer beginnt morgen. */
function kalender(): string
{
    $utc   = static fn (int $ts): string => gmdate('Ymd\THis\Z', $ts);
    $jetzt = time();
    $morgen = $jetzt + 86400;
    return implode("\r\n", [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//test//check-notifier//DE',
        'BEGIN:VEVENT',
        'UID:laeuft@test',
        'DTSTAMP:' . $utc($jetzt),
        'DTSTART:' . $utc($jetzt - 600),
        'DTEND:' . $utc($jetzt + 3000),
        'SUMMARY:Müllabfuhr Restmüll',
        'END:VEVENT',
        'BEGIN:VEVENT',
        'UID:morgen@test',
        'DTSTAMP:' . $utc($jetzt),
        'DTSTART:' . $utc($morgen),
        'DTEND:' . $utc($morgen + 3600),
        'SUMMARY:Arzttermin',
        'END:VEVENT',
        'END:VCALENDAR',
        '',
    ]);
}

function notifier(string $ident, string $find, bool $regex = false, int $vorlaufMin = 0): array
{
    return ['Ident' => $ident, 'Name' => '', 'Find' => $find, 'RegExpression' => $regex, 'Prenotify' => $vorlaufMin, 'Postnotify' => 0];
}

$pruefungen = 0;
$fehler     = [];
function pruefe(bool $ok, string $text): void
{
    global $pruefungen, $fehler;
    $pruefungen++;
    if (!$ok) {
        $fehler[] = $text;
    }
    echo ($ok ? '  ok   ' : '  FEHL ') . $text . "\n";
}

/** Schlusszeile und Exit-Code - Format ist Pflicht (K2), rotgruen.php parst genau das. */
function ergebnis(): never
{
    global $pruefungen, $fehler;
    echo "\n$pruefungen Prüfungen, " . count($fehler) . " Fehler\n";
    exit($fehler === [] ? 0 : 1);
}

IPS\Kernel::reset(); // einmal je Testlauf; weitere Instanzen entstehen im selben Kernel
