# Amanva - Silent Mode Alert for FluentSMTP

Amanva - Silent Mode Alert for FluentSMTP überwacht den stillen Modus von FluentSMTP und sendet wiederkehrende Erinnerungen über die bereits in FluentSMTP eingerichteten Benachrichtigungskanäle.

Unterstützt werden Telegram, Slack, Discord und Pushover. Das Plugin benötigt WordPress 6.5 oder neuer, PHP 7.4 oder neuer sowie eine aktive FluentSMTP-Installation.

## Development

Die WordPress.org-Readme liegt unter [amanva-silent-mode-alert-for-fluentsmtp/readme.txt](amanva-silent-mode-alert-for-fluentsmtp/readme.txt). Die Verzeichnisgrafiken liegen in [assets/](assets/).

Before opening a pull request, run:

```sh
php -l amanva-silent-mode-alert-for-fluentsmtp/amanva-silent-mode-alert-for-fluentsmtp.php
php -l amanva-silent-mode-alert-for-fluentsmtp/includes/class-amanva-silent-mode-alert-for-fluentsmtp.php
```

Teste Änderungen mit installiertem und aktivem WordPress sowie FluentSMTP. Prüfe Aktivierung, Deaktivierung, Cron-Planung, Benachrichtigungszustellung, Testbenachrichtigung, Ablauf der Benachrichtigungspause, Berechtigungen und die Dashboard-Warnung.

## Support

Nutze für Support und Fehlerberichte das [WordPress.org-Supportforum](https://wordpress.org/support/plugin/amanva-silent-mode-alert-for-fluentsmtp/). Sicherheitsprobleme sollten über den privaten Meldeprozess des Repositorys gemeldet werden.

## License

This plugin is licensed under the [GNU General Public License, version 2 or later](LICENSE).
