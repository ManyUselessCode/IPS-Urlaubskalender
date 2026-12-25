<?php

declare(strict_types=1);

/** Kleiner Nachbau von Symcon für das Modul Urlaubskalender. Aufruf: php tests/test.php */

const IPS_KERNELMESSAGE = 10100;
const KR_READY = 10103;
const VARIABLE_PRESENTATION_SWITCH = 'switch';
const VARIABLE_PRESENTATION_ENUMERATION = 'enumeration';

date_default_timezone_set('Europe/Berlin');
set_error_handler(function (int $nr, string $text, string $datei, int $zeile): bool {
    throw new ErrorException($text, 0, $nr, $datei, $zeile);
});

$runlevel = KR_READY;
$gesperrt = false;
$gehalten = 0;
function IPS_GetKernelRunlevel(): int { return $GLOBALS['runlevel']; }
function IPS_SemaphoreEnter(string $n, int $ms): bool
{
    if ($GLOBALS['gesperrt']) {
        return false;
    }
    $GLOBALS['gehalten']++;
    return true;
}
function IPS_SemaphoreLeave(string $n): bool { $GLOBALS['gehalten']--; return true; }

$links = [];
function IPS_GetLinkList(): array { return array_keys($GLOBALS['links']); }
function IPS_GetLink(int $id): array { return ['TargetID' => $GLOBALS['links'][$id]]; }

class IPSModule
{
    public int $InstanceID = 12345;
    public array $attribute = [];
    public array $werte = [];
    public array $timer = [];
    public array $kachel = [];
    public int $schreiben = 0;
    public int $typ = 0;
    public function Create() {}
    public function ApplyChanges() {}
    protected function RegisterAttributeString(string $n, string $w): void { $this->attribute[$n] ??= $w; }
    protected function ReadAttributeString(string $n): string { return $this->attribute[$n]; }
    protected function WriteAttributeString(string $n, string $w): void { $this->attribute[$n] = $w; }
    protected function RegisterTimer(string $n, int $ms, string $s): void { $this->timer[$n] = $ms; }
    protected function SetTimerInterval(string $n, int $ms): void { $this->timer[$n] = $ms; }
    protected function RegisterVariableBoolean(string $i, string $n, array $d, int $p): void { $this->werte[$i] ??= false; }
    protected function RegisterVariableInteger(string $i, string $n, array $d, int $p): void { $this->werte[$i] ??= 0; }
    protected function RegisterMessage(int $s, int $m): void {}
    protected function SetVisualizationType(int $t): void { $this->typ = $t; }
    protected function UpdateVisualizationValue(string $w): void { $this->kachel[] = json_decode($w, true); }
    protected function GetValue(string $i): mixed { return $this->werte[$i]; }
    protected function SetValue(string $i, mixed $w): bool { $this->werte[$i] = $w; $this->schreiben++; return true; }
}

require __DIR__ . '/../Urlaubskalender/module.php';

$anzahl = 0;
$fehler = 0;
function pruefe(string $was, mixed $ist, mixed $soll): void
{
    $GLOBALS['anzahl']++;
    if ($ist !== $soll) {
        $GLOBALS['fehler']++;
        echo "FEHLER $was: ist " . var_export($ist, true) . ', soll ' . var_export($soll, true) . "\n";
    }
}
function tag(string $wann): string { return date('Y-m-d', strtotime($wann)); }
function modul(): Urlaubskalender { $m = new Urlaubskalender(); $m->Create(); $m->ApplyChanges(); return $m; }
function eintragen(Urlaubskalender $m, mixed $von, mixed $bis, mixed $art): string
{
    $m->RequestAction('Eintragen', json_encode(['von' => $von, 'bis' => $bis, 'art' => $art]));
    return end($m->kachel)['fehler'];
}

// Grundzustand
$m = modul();
pruefe('HTML-Kachel an', $m->typ, 2);
pruefe('leer: kein Urlaub', [$m->werte['UrlaubHeute'], $m->werte['ArtHeute']], [false, 0]);
pruefe('Timer bis kurz nach Mitternacht', abs($m->timer['Tageswechsel'] / 1000 - (strtotime('tomorrow') + 1 - time())) <= 1, true);

// Heute eintragen wirkt sofort
pruefe('heute eintragen', eintragen($m, tag('today'), tag('+2 days'), 1), '');
pruefe('heute zu Hause', [$m->werte['UrlaubHeute'], $m->werte['ArtHeute']], [true, 1]);
pruefe('Kachel bekommt Liste', count(end($m->kachel)['urlaube']), 1);
pruefe('Art jetzt', $m->Art(0), 1);
pruefe('Art letzter Tag 23:59', $m->Art(strtotime(tag('+2 days') . ' 23:59:59')), 1);
pruefe('Art danach', $m->Art(strtotime(tag('+3 days') . ' 00:00:00')), 0);
pruefe('Art davor', $m->Art(strtotime(tag('-1 day') . ' 23:59:59')), 0);

// Überschneidungen, angrenzend erlaubt
foreach ([['+2 days', '+5 days'], ['-3 days', 'today'], ['+1 day', '+1 day'], ['-1 day', '+9 days']] as [$a, $b]) {
    pruefe("Überschneidung $a", str_starts_with(eintragen($m, tag($a), tag($b), 2), 'Da ist schon Urlaub'), true);
}
pruefe('angrenzend', eintragen($m, tag('+3 days'), tag('+4 days'), 2), '');
pruefe('Art verreist', $m->Art(strtotime(tag('+3 days') . ' 12:00')), 2);
pruefe('früher eingetragen, sortiert', eintragen($m, tag('-9 days'), tag('-8 days'), 2), '');
$von = array_column(json_decode($m->attribute['Urlaube'], true), 'von');
$sortiert = $von;
sort($sortiert);
pruefe('sortiert', $von, $sortiert);

// Ungültiges
$vorher = $m->attribute['Urlaube'];
foreach ([['2027-02-30', '2027-03-01', 1], ['27.12.2026', '28.12.2026', 1], ["2027-05-01\n", '2027-05-02', 1], [null, null, 1],
    [['x'], '2027-05-02', 1], ['2027-05-01', '2027-05-02', 0], ['2027-05-01', '2027-05-02', 3], ['2027-05-01', '2027-05-02', '1'],
    ['2027-05-02', '2027-05-01', 1], ['2027-05-01', '2028-05-10', 1]] as $i => [$a, $b, $c]) {
    pruefe("ungültig $i", eintragen($m, $a, $b, $c) !== '', true);
}
$m->RequestAction('Eintragen', 'kein json');
pruefe('kein JSON', end($m->kachel)['fehler'] !== '', true);
$m->RequestAction('Loeschen', '{"id":"gibtesnicht"}');
pruefe('unbekannte id', end($m->kachel)['fehler'] !== '', true);
$m->RequestAction('Loeschen', '{}');
pruefe('ohne id', end($m->kachel)['fehler'] !== '', true);
pruefe('nichts geändert', $m->attribute['Urlaube'], $vorher);

// Sperre
$gesperrt = true;
pruefe('gesperrt', eintragen($m, '2027-05-01', '2027-05-02', 1) !== '', true);
$gesperrt = false;
pruefe('gesperrt: nichts geändert', $m->attribute['Urlaube'], $vorher);
pruefe('Sperre immer freigegeben', $gehalten, 0);

// Löschen wirkt sofort
$id = array_values(array_filter(json_decode($vorher, true), fn ($u) => $u['von'] === tag('today')))[0]['id'];
$m->RequestAction('Loeschen', json_encode(['id' => $id]));
pruefe('gelöscht', [end($m->kachel)['fehler'], $m->werte['UrlaubHeute'], $m->werte['ArtHeute']], ['', false, 0]);

// Tageswechsel und Neustart: Zustand folgt der Liste, ohne Wechsel wird nicht geschrieben
$m->attribute['Urlaube'] = json_encode([['id' => 'a', 'von' => tag('today'), 'bis' => tag('today'), 'art' => 2]]);
$m->RequestAction('Tageswechsel', 0);
pruefe('Tageswechsel', [$m->werte['UrlaubHeute'], $m->werte['ArtHeute']], [true, 2]);
$n = $m->schreiben;
$m->RequestAction('Tageswechsel', 0);
pruefe('unverändert nicht geschrieben', $m->schreiben, $n);
$runlevel = 0;
$m->werte['ArtHeute'] = 0;
$m->ApplyChanges();
pruefe('vor dem Start nichts', $m->werte['ArtHeute'], 0);
$m->MessageSink(0, 0, IPS_KERNELMESSAGE, [KR_READY]);
pruefe('nach dem Start', $m->werte['ArtHeute'], 2);

// Jahreswechsel und Schalttag
$m->attribute['Urlaube'] = '[]';
pruefe('Jahreswechsel', eintragen($m, '2027-12-27', '2028-01-02', 1), '');
pruefe('Silvester', $m->Art(mktime(23, 59, 59, 12, 31, 2027)), 1);
pruefe('Neujahr', $m->Art(mktime(0, 0, 0, 1, 1, 2028)), 1);
pruefe('Schalttag', eintragen($m, '2028-02-29', '2028-02-29', 2), '');

// Grund und Vorrang
$m->attribute['Urlaube'] = '[{"id":"alt","von":"2027-03-01","bis":"2027-03-02","art":2}]'; // ohne Grund, aus Version 1.1
$karfreitag = ['von' => '2027-03-26', 'bis' => '2027-03-26', 'art' => 1, 'grund' => 'Feiertag: Karfreitag'];
$tu = function (string $ident, array $daten) use ($m): string {
    $m->RequestAction($ident, json_encode($daten));
    return end($m->kachel)['fehler'];
};
$liste = fn (): array => json_decode($m->attribute['Urlaube'], true);
$mittag = fn (string $tag): int => strtotime($tag . ' 12:00');
pruefe('alter Eintrag zählt', $m->Art($mittag('2027-03-01')), 2);
pruefe('Feiertag', $tu('Eintragen', $karfreitag), '');
pruefe('Grund gespeichert', $liste()[1]['grund'], 'Feiertag: Karfreitag');
pruefe('Feiertag nicht doppelt', $tu('Eintragen', $karfreitag) !== '', true);
pruefe('Grund zu lang', $tu('Eintragen', ['von' => '2027-06-01', 'bis' => '2027-06-01', 'grund' => str_repeat('x', 61), 'art' => 1]) !== '', true);
pruefe('Grund kein Text', $tu('Eintragen', ['von' => '2027-06-01', 'bis' => '2027-06-01', 'grund' => [1], 'art' => 1]) !== '', true);
pruefe('Urlaub über Feiertag', $tu('Eintragen', ['von' => '2027-03-20', 'bis' => '2027-04-02', 'art' => 2]), '');
pruefe('Urlaub hat Vorrang', $m->Art($mittag('2027-03-26')), 2);
$ostern = array_values(array_filter($liste(), fn ($u) => $u['von'] === '2027-03-20'))[0]['id'];

// Bearbeiten
pruefe('Art ändern', $tu('Bearbeiten', ['id' => $ostern, 'von' => '2027-03-20', 'bis' => '2027-04-02', 'art' => 1]), '');
pruefe('Art geändert', $m->Art($mittag('2027-03-20')), 1);
pruefe('Tage ändern', $tu('Bearbeiten', ['id' => $ostern, 'von' => '2027-02-10', 'bis' => '2027-02-12', 'art' => 2]), '');
pruefe('neue Tage, sortiert, gleiche id', [$liste()[0]['id'], $liste()[0]['von'], count($liste())], [$ostern, '2027-02-10', 3]);
pruefe('Feiertag gilt wieder', $m->Art($mittag('2027-03-26')), 1);
$vorher = $m->attribute['Urlaube'];
pruefe('Bearbeiten auf belegte Tage', str_starts_with($tu('Bearbeiten', ['id' => $ostern, 'von' => '2027-02-10', 'bis' => '2027-03-01', 'art' => 2]), 'Da ist schon Urlaub'), true);
pruefe('Bearbeiten unbekannt', $tu('Bearbeiten', ['id' => 'x', 'von' => '2027-07-01', 'bis' => '2027-07-02', 'art' => 2]) !== '', true);
pruefe('Bearbeiten ohne id', $tu('Bearbeiten', ['von' => '2027-07-01', 'bis' => '2027-07-02', 'art' => 2]) !== '', true);
pruefe('Bearbeiten ungültig', $tu('Bearbeiten', ['id' => $ostern, 'von' => '2027-07-03', 'bis' => '2027-07-02', 'art' => 2]) !== '', true);
pruefe('Fehler ändern nichts', $m->attribute['Urlaube'], $vorher);
$feiertag = array_values(array_filter($liste(), fn ($u) => ($u['grund'] ?? '') !== ''))[0]['id'];
pruefe('Feiertag bearbeiten', $tu('Bearbeiten', ['id' => $feiertag, 'von' => '2027-03-26', 'bis' => '2027-03-26', 'art' => 2, 'grund' => 'anders']), '');
pruefe('Grund bleibt', array_column($liste(), 'grund', 'id')[$feiertag], 'Feiertag: Karfreitag');

// Kachel
$links = [111 => 999, 222 => 12345];
pruefe('öffnet über den Link', str_contains($m->GetVisualizationTile(), 'zeige({"id":222,'), true);
$links = [];
$html = $m->GetVisualizationTile();
pruefe('Kachel mit Daten', str_contains($html, 'zeige({"id":12345,"heute":"' . date('Y-m-d')), true);
try {
    $m->RequestAction('Quatsch', 0);
    pruefe('unbekannter Ident', false, true);
} catch (Exception $e) {
    pruefe('unbekannter Ident', $e->getMessage(), 'Unbekannter Ident Quatsch');
}

echo $anzahl . ' Prüfungen, ' . $fehler . " Fehler\n";
exit($fehler > 0 ? 1 : 0);
