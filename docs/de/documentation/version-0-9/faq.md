#  Häufige Fragen (Version 0.9.x)

:::warning Nicht mehr unterstützt
Seit (Januar 2027) wird dieser Teil der Dokumentation nicht mehr unterstützt. Siehe [Migration von CB1](../setup/migration-from-cb1.md).
:::

###  **Es werden keine Emails (Registrierung, Buchung) versendet**

  * **Siehe in deinem SPAM-Ordner nach** . Vielleicht sind die Mails dort gelandet. Versuche in den E-Mail-Templates weniger Auszeichnungen (o.ä.) zu verwenden.

  * **Stelle sicher, dass WordPress E-Mails verschickt** . Deaktiviere “Commons Booking” und alle anderen Plugins und registriere dich. Falls du keine E-Mail bekommst, liegt es an der Konfiguration deines Hosting Providers. Versuche das das Plugin [ WP Mail SMTP ](https://wordpress.org/plugins/wp-mail-smtp) zu verwenden.
  * Stelle sicher, dass die EMail-Adresse, die du unter “Einstellungen->Commons Booking->E-Mails” eingetragen hast, existiert.

###  **Ich habe eine Problem mit Spam/Bot-Registrierung.**

Du solltest ein Plugin verwenden, das beim Registrierungsprozess ein Captcha
einfügt. Getestet ist Commons Booking mit den folgenden Plugins:

  * [ Theme my Login ](https://de.wordpress.org/plugins/theme-my-login)
  * [ WM Simple Captcha ](https://srd.wordpress.org/plugins/wm-simple-captcha)
  * [ Google Captcha (reCAPTCHA) by BestWebSoft ](https://wordpress.org/plugins/google-captcha)

