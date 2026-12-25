# IPS-Urlaubskalender

Symcon-Modul **Urlaubskalender** (Präfix `URLAUB`): ein Urlaubskalender für die ganze Wohnung mit eigener Kachel für die Kachel-Visualisierung. Das Modul steuert selbst nichts, andere Funktionen lesen aus, ob Urlaub ist und welcher.

- Eintragen in der Kachel: ersten und letzten Tag antippen, dann „Zu Hause“ oder „Verreist“ wählen. Einen eingetragenen Urlaub antippen, um ihn zu bearbeiten (Tage und Art) oder zu löschen. Überschneidungen lehnt das Modul ab.
- Feiertage: Einträge mit einem Grund, aus einem Skript mit `IPS_RequestAction($ID, 'Eintragen', '{"von":"2027-03-26","bis":"2027-03-26","art":1,"grund":"Feiertag: Karfreitag"}')`. Ein eigener Urlaub darf darüber liegen und hat Vorrang. Feiertage zeigt die Kachel mit einem Stern.
- Eine kleine Kachel (bis 300 Pixel Höhe) zeigt mit Icon, ob heute Urlaub ist und wann der nächste kommt. Antippen öffnet den Kalender in der großen Ansicht.
- In der Visualisierung muss für die Kachel die „Instanzspezifische Darstellung“ gewählt sein.
- Variablen: „Urlaub heute“ (Ident `UrlaubHeute`) und „Art heute“ (Ident `ArtHeute`: 0 kein Urlaub, 1 zu Hause, 2 verreist). Sie wechseln eine Sekunde nach Mitternacht und sofort, wenn sich ein Eintrag für heute ändert.
- `URLAUB_Art(int $ID, int $Zeitpunkt)`: Art des Urlaubs am Tag des Zeitpunkts (Unix-Zeit, 0 = jetzt).

Eine Instanz für die ganze Wohnung, Einstellungen gibt es nicht. Das Modul braucht Symcon ab 9.1.

Tests: `php tests/test.php`
