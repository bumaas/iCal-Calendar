<?php

declare(strict_types=1);

/*
 * Die Mindestversion in library.json passt zu dem, was das Modul braucht, und die README nennt dieselbe.
 *
 * Anlass war die Anmerkung des Symcon-Reviews zur Stable von Roborock 2.6 build 117 (02.12.2026):
 * Ein Modul, das von IPSModuleStrict erbt, läuft erst ab Symcon 8.1 (Doku Entwicklerbereich, SDK PHP,
 * Seite „Module“), compatibility.version nannte dort aber 8.0. Dieses Repo hatte dieselbe Lücke.
 * Auf einer 8.0 hätte der Store das Modul angeboten, und es wäre beim Laden gescheitert.
 *
 * Aufruf: php tests/check-compatibility.php (Exit-Code 1 bei Fehler)
 */

require_once __DIR__ . '/harness.php';

const STRICT_AB = '8.1';

$wurzel  = dirname(__DIR__);
$library = json_decode((string) file_get_contents($wurzel . '/library.json'), true, 512, JSON_THROW_ON_ERROR);
$version = (string) ($library['compatibility']['version'] ?? '');

echo "library.json\n";
pruefe(preg_match('/^\d+\.\d+$/', $version) === 1, 'compatibility.version ist gesetzt: ' . $version);
pruefe((int) ($library['compatibility']['date'] ?? 0) === 0, 'compatibility.date bleibt 0');

$strict = [];
foreach (glob($wurzel . '/*/module.json') ?: [] as $modulJson) {
    $quelle = (string) file_get_contents(dirname($modulJson) . '/module.php');
    if (preg_match('/\bextends\s+IPSModuleStrict\b/', $quelle) === 1) {
        $strict[] = basename(dirname($modulJson));
    }
}
pruefe($strict !== [], 'Module mit IPSModuleStrict gefunden: ' . implode(', ', $strict));
pruefe(
    version_compare($version, STRICT_AB, '>='),
    'IPSModuleStrict verlangt mindestens Symcon ' . STRICT_AB . ', library.json nennt ' . $version
);

echo "\nREADME nennt dieselbe Mindestversion\n";
// Die deutsche README heißt noch readme.md; unter Linux (CI) zählt die Schreibweise.
$dateien = scandir($wurzel) ?: [];
$deutsch = in_array('README.md', $dateien, true) ? 'README.md' : 'readme.md';
$badge   = '/Symcon%20Version-(\d+\.\d+)%20%3E-/';
$stellen = [
    $deutsch => [
        'Badge'           => $badge,
        'Voraussetzungen' => '/^\s*- Symcon ab Version (\d+\.\d+)\s*$/m',
    ],
    'README.en.md' => [
        'Badge'           => $badge,
        'Voraussetzungen' => '/^\s*- Symcon (\d+\.\d+) or later\s*$/m',
    ],
];
foreach ($stellen as $datei => $muster) {
    $text = (string) file_get_contents($wurzel . '/' . $datei);
    foreach ($muster as $name => $regex) {
        $gefunden = preg_match($regex, $text, $m) === 1 ? $m[1] : 'fehlt';
        pruefe($gefunden === $version, $datei . ', ' . $name . ': ' . $gefunden);
    }
}

ergebnis();
