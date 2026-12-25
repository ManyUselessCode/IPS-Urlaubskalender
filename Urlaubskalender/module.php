<?php

declare(strict_types=1);

/**
 * Urlaubskalender für die ganze Wohnung. Eingetragen wird in der Kachel, je Urlaub mit
 * erstem Tag, letztem Tag und Art (zu Hause oder verreist). Das Modul steuert selbst
 * nichts. Es stellt bereit, ob heute Urlaub ist und welcher, und beantwortet das mit
 * URLAUB_Art auch für jeden anderen Tag.
 */
class Urlaubskalender extends IPSModule
{
    public const ART_KEIN = 0;
    public const ART_ZUHAUSE = 1;
    public const ART_VERREIST = 2;

    private const MAX_TAGE = 366; // längster Urlaub, fängt Tippfehler beim Jahr ab
    private const MAX_GRUND = 60;
    private const SPERRE_MS = 5000;

    public function Create()
    {
        parent::Create();

        // Liste von {id, von, bis, art, grund}, Tage als JJJJ-MM-TT, nach "von" sortiert.
        // Einträge mit Grund sind Feiertage: Ein Urlaub ohne Grund darf darüber liegen und hat Vorrang.
        $this->RegisterAttributeString('Urlaube', '[]');

        $this->RegisterTimer('Tageswechsel', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'Tageswechsel\', 0);');

        $this->RegisterVariableBoolean('UrlaubHeute', 'Urlaub heute', [
            'PRESENTATION'   => VARIABLE_PRESENTATION_SWITCH,
            'USE_ICON_FALSE' => true,
            'ICON_TRUE'      => 'umbrella-beach',
            'ICON_FALSE'     => 'briefcase',
            'USAGE_TYPE'     => 0
        ], 1);
        $this->RegisterVariableInteger('ArtHeute', 'Art heute', [
            'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
            'LAYOUT'       => 1, // Reihe
            'OPTIONS'      => json_encode([
                ['Value' => self::ART_KEIN, 'Caption' => 'Kein Urlaub', 'IconActive' => true, 'IconValue' => 'briefcase'],
                ['Value' => self::ART_ZUHAUSE, 'Caption' => 'Zu Hause', 'IconActive' => true, 'IconValue' => 'house'],
                ['Value' => self::ART_VERREIST, 'Caption' => 'Verreist', 'IconActive' => true, 'IconValue' => 'plane']
            ])
        ], 2);

        $this->SetVisualizationType(2); // eigene HTML-Kachel, auch in der großen Ansicht (ab Symcon 9.1)
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $this->RegisterMessage(0, IPS_KERNELMESSAGE);
        if (IPS_GetKernelRunlevel() == KR_READY) {
            $this->HeuteSetzen();
        }
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($Message == IPS_KERNELMESSAGE && $Data[0] == KR_READY) {
            $this->HeuteSetzen();
        }
    }

    public function RequestAction($Ident, $Value)
    {
        switch ($Ident) {
            case 'Tageswechsel':
                $this->HeuteSetzen();
                $this->KachelAktualisieren();
                return;
            case 'Eintragen': // {"von":"2026-12-27","bis":"2027-01-02","art":1}, für Feiertage dazu "grund"
            case 'Bearbeiten': // aus der Kachel: wie Eintragen, dazu "id"
            case 'Loeschen':  // aus der Kachel: {"id":"…"}
                $daten = json_decode((string) $Value, true);
                $daten = is_array($daten) ? $daten : [];
                $fehler = match ($Ident) {
                    'Eintragen'  => $this->Eintragen($daten),
                    'Bearbeiten' => $this->Bearbeiten($daten),
                    'Loeschen'   => $this->Entfernen($daten)
                };
                if ($fehler == '') {
                    $this->HeuteSetzen();
                }
                $this->KachelAktualisieren($fehler);
                return;
        }
        throw new Exception('Unbekannter Ident ' . $Ident);
    }

    public function GetVisualizationTile()
    {
        $daten = json_encode($this->Daten(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
        return file_get_contents(__DIR__ . '/kachel.html') . '<script>zeige(' . $daten . ');</script>';
    }

    /**
     * Art des Urlaubs am Tag des Zeitpunkts (Unix-Zeit, 0 = jetzt):
     * 0 kein Urlaub, 1 zu Hause, 2 verreist.
     */
    public function Art(int $Zeitpunkt): int
    {
        $tag = date('Y-m-d', $Zeitpunkt > 0 ? $Zeitpunkt : time());
        $art = self::ART_KEIN;
        foreach ($this->Urlaube() as $urlaub) {
            if ($urlaub['von'] <= $tag && $tag <= $urlaub['bis']) {
                if ($this->Grund($urlaub) == '') {
                    return $urlaub['art'];
                }
                $art = $urlaub['art'];
            }
        }
        return $art;
    }

    private function HeuteSetzen(): void
    {
        $art = $this->Art(0);
        foreach (['UrlaubHeute' => $art != self::ART_KEIN, 'ArtHeute' => $art] as $ident => $wert) {
            if ($this->GetValue($ident) !== $wert) {
                $this->SetValue($ident, $wert);
            }
        }
        // eine Sekunde nach Mitternacht, auch an Tagen mit Zeitumstellung
        $this->SetTimerInterval('Tageswechsel', (strtotime('tomorrow') + 1 - time()) * 1000);
    }

    private function Eintragen(array $daten): string
    {
        $grund = $daten['grund'] ?? '';
        if (!is_string($grund) || mb_strlen($grund) > self::MAX_GRUND) {
            return 'Die Angaben sind ungültig.';
        }
        return $this->Speichern($daten, null, trim($grund));
    }

    /** Ändert Tage und Art eines Eintrags, der Grund bleibt. */
    private function Bearbeiten(array $daten): string
    {
        $id = $daten['id'] ?? null;
        return is_string($id) ? $this->Speichern($daten, $id, '') : 'Die Angaben sind ungültig.';
    }

    /** Legt einen Eintrag an ($id null) oder ersetzt den mit dieser id. */
    private function Speichern(array $daten, ?string $id, string $grund): string
    {
        $von = $daten['von'] ?? null;
        $bis = $daten['bis'] ?? null;
        $art = $daten['art'] ?? null;
        if (!$this->IstTag($von) || !$this->IstTag($bis) || !in_array($art, [self::ART_ZUHAUSE, self::ART_VERREIST], true)) {
            return 'Die Angaben sind ungültig.';
        }
        if ($bis < $von) {
            return 'Der letzte Tag liegt vor dem ersten.';
        }
        if ((new DateTime($von))->diff(new DateTime($bis))->days >= self::MAX_TAGE) {
            return 'Ein Urlaub darf höchstens ein Jahr dauern.';
        }
        return $this->Aendern(function (array $liste) use ($von, $bis, $art, $id, $grund) {
            if ($id !== null) {
                $stelle = array_search($id, array_column($liste, 'id'), true);
                if ($stelle === false) {
                    return 'Diesen Urlaub gibt es nicht mehr.';
                }
                $grund = $this->Grund($liste[$stelle]);
                array_splice($liste, $stelle, 1);
            }
            foreach ($liste as $urlaub) {
                if ($von <= $urlaub['bis'] && $urlaub['von'] <= $bis && ($this->Grund($urlaub) == '') == ($grund == '')) {
                    return 'Da ist schon Urlaub eingetragen: ' . $this->Spanne($urlaub) . '.';
                }
            }
            $liste[] = ['id' => $id ?? bin2hex(random_bytes(6)), 'von' => $von, 'bis' => $bis, 'art' => $art, 'grund' => $grund];
            usort($liste, fn ($a, $b) => strcmp($a['von'], $b['von']));
            return $liste;
        });
    }

    private function Entfernen(array $daten): string
    {
        $id = $daten['id'] ?? null;
        return $this->Aendern(function (array $liste) use ($id) {
            $rest = array_values(array_filter($liste, fn ($urlaub) => $urlaub['id'] !== $id));
            return count($rest) < count($liste) ? $rest : 'Diesen Urlaub gibt es nicht mehr.';
        });
    }

    /**
     * Ändert die Liste unter einer Sperre, damit zwei Geräte sich nicht überschreiben.
     * $wie bekommt die Liste und gibt die neue Liste oder einen Fehlertext zurück.
     */
    private function Aendern(callable $wie): string
    {
        $sperre = 'Urlaubskalender' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($sperre, self::SPERRE_MS)) {
            return 'Der Kalender ist gerade beschäftigt, bitte noch einmal.';
        }
        try {
            $ergebnis = $wie($this->Urlaube());
            if (is_string($ergebnis)) {
                return $ergebnis;
            }
            $this->WriteAttributeString('Urlaube', json_encode($ergebnis));
            return '';
        } finally {
            IPS_SemaphoreLeave($sperre);
        }
    }

    private function KachelAktualisieren(string $fehler = ''): void
    {
        $this->UpdateVisualizationValue(json_encode($this->Daten() + ['fehler' => $fehler], JSON_UNESCAPED_UNICODE));
    }

    private function Daten(): array
    {
        return ['id' => $this->Anzeige(), 'heute' => date('Y-m-d'), 'urlaube' => $this->Urlaube()];
    }

    /**
     * Objekt, das die Kachel groß öffnet: der Link auf diese Instanz, falls es einen gibt.
     * Die gewählte Darstellung hängt am Link, die Instanz selbst zeigt sonst nur ihre Werte.
     */
    private function Anzeige(): int
    {
        foreach (IPS_GetLinkList() as $link) {
            if (IPS_GetLink($link)['TargetID'] == $this->InstanceID) {
                return $link;
            }
        }
        return $this->InstanceID;
    }

    private function Urlaube(): array
    {
        return json_decode($this->ReadAttributeString('Urlaube'), true) ?: [];
    }

    private function Grund(array $urlaub): string
    {
        return $urlaub['grund'] ?? ''; // Einträge aus Version 1.1 haben keinen Grund
    }

    private function IstTag(mixed $tag): bool
    {
        return is_string($tag) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $tag, $t) === 1
            && checkdate((int) $t[2], (int) $t[3], (int) $t[1]);
    }

    private function Spanne(array $urlaub): string
    {
        $von = date('d.m.Y', strtotime($urlaub['von']));
        $bis = date('d.m.Y', strtotime($urlaub['bis']));
        return $von == $bis ? $von : $von . ' bis ' . $bis;
    }
}
