#  Installieren


Installieren der aktuellen Version des neuen CommonsBooking (Version 2.x.x)

###  CommonsBooking installieren

  * Gehe zu **WordPress** -> **Plugins** -> **Installieren** und Suche nach “ **CommonsBooking** “.
  * Nach Klick auf “ **Installieren** ” und “ **Aktivieren** ” ist es einsatzbereit.

###  WordPress-Einstellungen für Datum und Zeit prüfen

CommonsBooking arbeitet mit den Zeit- und Datumseinstellungen, die du in
WordPress unter “Einstellungen -> Allgemein -> Zeitzone” eingestellt hast.
Auch die Formatierungen für die Zeitanzeige (24h-Format etc.) und die
Datumsformatierung übernimmt CommonsBooking aus den allgemeinen WordPress-
Einstellungen.

Daher prüfe bitte, dass du die richtige Zeitzone in WordPress konfiguriert
hast. Wenn du das noch nicht getan hast, hole unter “Einstellungen / Allgemein
/ Zeitzone” nach.

###  CommonsBooking konfigurieren

In den WordPress-Einstellungen findest Du nun einen neuen Punkt
“CommonsBooking”. Hier kannst Du einige Voreinstellungen vornehmen. Bitte
mindestens den Absender-Namen und E-Mail im Tab “Vorlagen” eintragen. Weitere
Informationen zur [ Konfiguration ](../settings/) .

###  Standorte, Artikel und Zeitrahmen anlegen

  * **Artikel** unter “CommonsBooking -> Artikel” anlegen
  * **Standorte** unter “CommonsBooking -> Standorte” anlegen
  * Anschließend kannst du im Menüpunkt “ **Zeitrahmen** ” festlegen, wann ein Artikel an einem bestimmten Standort für die Ausleihe verfügbar sein soll.

Detailliierte Informationen dazu findest du unter [Erste Schritte](../first-steps/).

###  Inhalte auf der Website einbinden

  * Eine Seite anlegen, auf der deine Artikel erscheinen sollen. Den Textbaustein (Shortocde) ` [cb_items] ` in die Seite einbinden.
  * Mit dem klassischen WordPress-Editor fügst du `[cb_items]` inklusive der Klammern einfach in das Textfeld ein.
  * Mit dem neuen Editor klickst du auf das schwarze **\+ Plus im Kasten** , wählst “Shortcode” und fügst `[cb_items]` inklusive der Klammern ein.
  * Weitere [ Shortcodes für Karten, Tabellen, etc ](../administration/shortcodes) . Fertig!
  * Im Frontend stehen die Artikel nun zur Buchung zur Verfügung.

###  **Hinweis** :

Wenn auf der Artikel- oder Standortliste (die Seiten mit dem cb_items oder
cb_locations-Shortcode) nach Klick auf “Jetzt Buchen” keine gültige Seite
angezeigt wird, müsst ihr einmal in den WordPress Einstellungen auf die Seite
“Permalinks” gehen und dort auf speichern klicken.

## Migration von CB1

:::tip
Seit 2.12.0 (Januar 2027)
:::

Die Migration von CB1 wurde abgelöst und ein manueller Migrationspfad dokumentiert, die bisher nur in deutsch verfügbare Dokumentation für CB1 (0.9) wurde abgelöst und wird ebenso nicht weiter unterstützt.
Mehr Information findest du dazu im weiter bestehenden [Migrations-Pfad in der Doku](../setup/migration-from-cb1.md).
