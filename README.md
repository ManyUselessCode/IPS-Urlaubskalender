# IPS-Urlaubskalender

Symcon-Modul **Urlaubskalender** (Präfix `URLAUB`): ein Urlaubskalender für die ganze Wohnung mit eigener Kachel für die Kachel-Visualisierung. Das Modul steuert selbst nichts, andere Funktionen lesen aus, ob Urlaub ist und welcher.

- Eintragen in der Kachel: ersten und letzten Tag antippen, dann „Zu Hause“ oder „Verreist“ wählen. Einen eingetragenen Urlaub antippen, um ihn zu löschen. Überschneidungen lehnt das Modul ab.
- In einer kleinen Kachel (bis 300 Pixel Höhe) steht nur, ob heute Urlaub ist und wann der nächste kommt.
- Variablen: „Urlaub heute“ (Ident `UrlaubHeute`) und „Art heute“ (Ident `ArtHeute`: 0 kein Urlaub, 1 zu Hause, 2 verreist). Sie wechseln eine Sekunde nach Mitternacht und sofort, wenn sich ein Eintrag für heute ändert.
- `URLAUB_Art(int $ID, int $Zeitpunkt)`: Art des Urlaubs am Tag des Zeitpunkts (Unix-Zeit, 0 = jetzt).

Eine Instanz für die ganze Wohnung, Einstellungen gibt es nicht. Die Kachel braucht Symcon ab 7.1.

Tests: `php tests/test.php`
