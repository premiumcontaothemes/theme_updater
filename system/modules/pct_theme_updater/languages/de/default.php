<?php

/**
 * Eclipse X theme updater for Contao
 *
 * @copyright   Seamedia GmbH
 * @license     Proprietary. Use only as part of a licensed Eclipse X installation.
 * @author      Seamedia GmbH
 * @package     pct_theme_updater
 */

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['notice']['version_conflict'] = array('Contao-Version wird nicht unterstützt', 'Der Theme-Updater benötigt Contao 5.3 oder neuer sowie PHP 8.1 oder neuer. Bitte aktualisieren Sie zuerst Contao.');
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['notice']['incomplete'] = array('Theme-Updater unvollständig', 'Die Moduldateien sind unvollständig. Bitte führen Sie die Selbstaktualisierung erneut aus oder installieren Sie das Modul neu.');

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['navigation']['overview'] = 'Übersicht';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['navigation']['label'] = 'Update-Navigation';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['steps']['loading'] = 'Daten laden';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['steps']['unzip'] = 'Entpacken';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['steps']['copy_files'] = 'Dateien kopieren';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['steps']['clear_cache'] = 'Cache leeren';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['steps']['db_update_modules'] = 'Datenbank und Migration';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['steps']['manual_adjustment'] = 'Manuelle Anpassungen';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['start_update'] = 'Update starten';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['choose_product'] = 'Produkt übernehmen';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['save_license'] = 'Lizenz prüfen und speichern';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['reset'] = 'Zurücksetzen und neu beginnen';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['show_log'] = 'System-Log öffnen';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['settings'] = 'Systemeinstellungen öffnen';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['open_changelog'] = 'Änderungen anzeigen';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['customer_area'] = 'Zum Kundenbereich';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['install_version'] = 'Version %s jetzt installieren';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['headline'] = 'Bereit für das Update';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['theme'] = 'Theme';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['installed'] = 'Installierte Version';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['available'] = 'Verfügbare Version';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['release'] = 'Veröffentlicht am';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['changelog'] = 'Änderungsprotokoll';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['up_to_date'] = 'Ihre Installation ist bereits auf dem aktuellen Stand.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['customer_files'] = 'Das Update überschreibt gleichnamige Paketdateien im Ordner templates, auch wenn Sie diese verändert haben. Eigene Dateien mit anderen Namen bleiben erhalten. customize.css, customize.js und der Favicon-Ordner werden gesichert und zurückgespielt.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['backup_confirm'] = 'Ich habe eine vollständige Sicherung der Dateien und der Datenbank angelegt.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['backup_hint'] = 'Ohne diese Bestätigung kann das Update nicht gestartet werden.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['choose_product']['headline'] = 'Produkt auswählen';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['choose_product']['intro'] = 'Ihre Bestellung enthält mehrere Produkte. Bitte wählen Sie, welches Theme aktualisiert werden soll.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['enter_theme_license']['headline'] = 'Bestellnummer eingeben';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['enter_theme_license']['intro'] = 'Für diese Installation ist noch keine Bestellnummer gespeichert. Die Bestellnummer und die E-Mail-Adresse finden Sie in Ihrer Bestellbestätigung.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['enter_theme_license']['order_number'] = 'Bestellnummer';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['enter_theme_license']['email'] = 'E-Mail-Adresse der Bestellung';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['headline'] = 'Das Update kann nicht fortgesetzt werden';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['unknown'] = 'Es ist ein unbekannter Fehler aufgetreten. Details stehen im System-Log.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['manifest'] = 'Der Update-Server ist derzeit nicht erreichbar. Bitte versuchen Sie es später erneut.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['license_file_unreadable'] = 'Die Datei var/pct_license kann nicht gelesen werden (Verknüpfung, Ordner oder fehlende Leserechte). Bitte prüfen Sie die Datei auf dem Server.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['license_not_confirmed'] = 'Bestellnummer und E-Mail-Adresse gehören nicht zu einer Lizenz für diese Domain.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['field_required'] = 'Bitte füllen Sie dieses Feld aus.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['order_number_invalid'] = 'Die Bestellnummer ist ungültig.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['email_invalid'] = 'Bitte geben Sie eine gültige E-Mail-Adresse ein.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['license_invalid'] = 'Die Theme-Lizenz oder die Updater-Lizenz ist ungültig.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['updater_license_invalid'] = 'Die Updater-Lizenz ist ungültig.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['elapsed'] = 'Die Laufzeit der Updater-Lizenz ist abgelaufen. Bitte verlängern Sie das Care-Paket im Kundenbereich.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['api'] = 'Der Lizenzserver hat nicht geantwortet. Bitte versuchen Sie es später erneut.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['access_denied'] = 'Der Zugriff wurde vom Lizenzserver abgelehnt.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['no_file'] = 'Der Update-Server hat kein Theme-Paket für diese Bestellung geliefert.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['product_invalid'] = 'Bitte wählen Sie eines der angebotenen Produkte.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['memory_limit'] = 'Das PHP-Speicherlimit (memory_limit) beträgt %s, benötigt werden mindestens %s MB.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['changelog_missing'] = 'Die installierte Theme-Version konnte nicht ermittelt werden (templates/changelog.txt fehlt).';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['filesystem'] = 'Eine Datei konnte nicht geschrieben oder gelöscht werden. Bitte prüfen Sie die Schreibrechte; Details stehen im System-Log.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['tmp_folder'] = 'Der temporäre Ordner des Updaters konnte nicht geleert werden. Bitte prüfen Sie die Einstellung tmpFolder und die Schreibrechte; Details stehen im System-Log.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['backup_required'] = 'Bitte bestätigen Sie zuerst, dass eine Sicherung vorliegt.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['hint']['recommended_start'] = 'Installiert ist Version %s. Empfohlen wird ein Update ab Eclipse X 4.0.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['hint']['registration'] = 'Die Domain dieser Installation weicht von der registrierten Lizenznehmer-Domain ab. Bitte prüfen Sie die Registrierung im Kundenbereich oder rufen Sie das Backend über die Subdomain „update“ Ihrer Domain auf.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['hint']['symlinks_failed'] = 'Die öffentlichen Symlinks konnten nicht neu erstellt werden. Bis sie neu erstellt sind, können Dateien aus dem Dateiordner und aus Modulordnern im Frontend fehlen. Bitte erstellen Sie die Symlinks im Contao Manager unter „Systemwartung“ oder mit dem Befehl contao:symlinks neu; Details stehen im System-Log.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['access_denied']['headline'] = 'Zugriff verweigert';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['access_denied']['hint'] = 'Bitte prüfen Sie im Kundenbereich, ob die Bestellnummer stimmt und diese Domain als Lizenznehmer-Domain registriert ist.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['subdomain']['headline'] = 'Subdomain erkannt';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['subdomain']['message'] = 'Der Updater läuft unter der Subdomain %s. Updates sind nur über die registrierte Hauptdomain oder über die Subdomain „update“ möglich.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['subdomain']['hint'] = 'Rufen Sie das Backend über die registrierte Hauptdomain oder über die Subdomain update.<Ihre-Domain> auf. Ist diese Subdomain Ihre registrierte Lizenznehmer-Domain, wenden Sie sich bitte an den Support.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['version_conflict']['headline'] = 'Contao-Version nicht freigegeben';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['version_conflict']['message'] = 'Die installierte Contao-Version %s ist für dieses Theme-Update nicht freigegeben. Bitte verwenden Sie Contao LTS ab 5.3.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['version_conflict']['allowed'] = 'Freigegeben: %s';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['headline'] = 'Theme-Updater aktualisieren';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['outdated'] = 'Der Theme-Updater %s ist veraltet. Für Theme-Updates wird mindestens Version %s benötigt.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['manager_hint'] = 'Dieses Modul wird über Composer verwaltet. Bitte aktualisieren Sie es über den Contao Manager.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['install_hint'] = 'Die neue Version wird heruntergeladen und über die vorhandenen Moduldateien kopiert. Bitte warten Sie, bis der Vorgang abgeschlossen ist.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['no_package'] = 'Der Update-Server nennt kein Paket für die Selbstaktualisierung.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['run_step'] = 'Schritt „%s“ ausführen';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['progress']['running'] = 'Der Schritt „%s“ wird ausgeführt. Bitte warten.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['progress']['wait_hint'] = 'Bitte schließen Sie dieses Fenster nicht und laden Sie die Seite nicht neu, bis der nächste Schritt angezeigt wird.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['progress']['manual_start'] = 'Startet der Schritt nicht von selbst (etwa weil JavaScript deaktiviert ist oder nicht geladen werden konnte), starten Sie ihn bitte mit der Schaltfläche.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['progress']['network_error'] = 'Die Verbindung zum Server ist abgebrochen. Prüfen Sie das System-Log und setzen Sie den Updater bei Bedarf zurück.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['progress']['error_link'] = 'Zur Fehlerseite';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['token_invalid'] = 'Die Sitzung ist abgelaufen oder das Anfrage-Token ist ungültig. Bitte laden Sie die Seite neu.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['download_failed'] = 'Das Theme-Paket konnte nicht heruntergeladen werden.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['file_missing'] = 'Das heruntergeladene Theme-Paket wurde nicht gefunden. Bitte setzen Sie den Updater zurück und starten Sie das Update erneut.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['unzip_failed'] = 'Das Theme-Paket konnte nicht entpackt werden.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['unpacked_missing'] = 'Der entpackte Ordner des Theme-Pakets fehlt. Bitte setzen Sie den Updater zurück und starten Sie das Update erneut.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['schema_failed'] = 'Die Datenbanktabellen konnten nicht ergänzt werden.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['data_migration_failed'] = 'Die Datenmigration ist fehlgeschlagen.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['template_operations_failed'] = 'Die Template-Dateien konnten nicht gesichert oder verschoben werden.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['template_hierarchy_failed'] = 'Die Template-Übersicht von Contao konnte nicht neu aufgebaut werden.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['database_step_failed'] = 'Der Schritt „Datenbank und Migration“ wurde mit Fehlern beendet. Details stehen oben und im System-Log.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['cache_failed'] = 'Der Cache-Ordner konnte nicht gelöscht werden. Bitte leeren Sie den Cache über den Contao Manager und setzen Sie das Update fort.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['session_failed'] = 'Der Fortschritt konnte nicht in der Benutzersitzung gespeichert werden. Einzelheiten stehen, soweit möglich, im System-Log; bitte setzen Sie den Theme-Updater zurück und starten Sie das Update erneut.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['prepare_failed'] = 'Der Schritt konnte nicht vorbereitet werden. Einzelheiten stehen, soweit möglich, im System-Log; bitte setzen Sie den Theme-Updater zurück und starten Sie das Update erneut.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['progress']['http_error'] = 'Der Server hat mit HTTP %s statt mit dem erwarteten Ergebnis geantwortet. Bitte laden Sie die Seite neu oder prüfen Sie das System-Log.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['headline'] = 'Manuelle Anpassungen';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['installed'] = 'Dateien und Datenbank wurden aktualisiert.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['not_installed'] = 'Die Installation ist noch nicht abgeschlossen. Über „Übersicht“ gelangen Sie zurück zur Vorbereitung des Updates.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['skipped_modules'] = 'Diese Module werden über Composer verwaltet und wurden nicht ersetzt. Bitte aktualisieren Sie sie über den Contao Manager:';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['intro'] = 'Diese Aufgaben sind seit Ihrer Ausgangsversion %s hinzugekommen. Haken Sie ab, was Sie erledigt haben; der Abschluss ist auch ohne alle Häkchen möglich.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['mandatory'] = 'Pflicht';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['details'] = 'Anleitung anzeigen';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['no_tasks'] = 'Für dieses Update sind keine manuellen Anpassungen erforderlich.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['finish_hint'] = '„Update abschließen“ speichert den Stand der Aufgaben, entfernt die zwischengespeicherte Theme-Version und leert den temporären Ordner des Updaters.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['saved'] = 'Der Zwischenstand der Aufgaben wurde gespeichert.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['completed_by'] = 'Erledigt von %s am %s';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['open_link'] = 'Weitere Informationen';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['save_tasks'] = 'Zwischenstand speichern';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['finish_update'] = 'Update abschließen';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['back_to_module'] = 'Zurück zum Theme-Updater';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['done']['headline'] = 'Update abgeschlossen';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['done']['completed'] = 'Das Theme-Update wurde abgeschlossen.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['done']['no_manifest_entry'] = 'Für das installierte Theme liegt auf dem Update-Server kein Eintrag vor. Die Zusammenfassung kann nicht angezeigt werden.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['current'] = 'Der Theme-Updater %s ist aktuell.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['repair'] = 'Die Dateien des Theme-Updaters %s sind unvollständig oder stammen aus verschiedenen Versionen (zum Beispiel nach einer abgebrochenen Selbstaktualisierung). Bitte installieren Sie das aktuelle Paket erneut.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['repair_module'] = 'Theme-Updater erneut installieren';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['running'] = 'Der Theme-Updater wird aktualisiert. Bitte warten.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['step_order'] = 'Dieser Schritt kann erst nach „%s“ ausgeführt werden. Bitte starten Sie das Update über „Update starten“.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['log_file'] = 'Die Einstellung logFile des Updaters ist ungültig. Bitte prüfen Sie die localconfig.php; Details stehen im System-Log.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['self_update_download'] = 'Das Paket für die Selbstaktualisierung konnte nicht heruntergeladen werden.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['self_update_not_newer'] = 'Das Paket für die Selbstaktualisierung (Version %s) ist nicht neuer als die installierte Version %s und wurde nicht installiert.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['self_update_layout'] = 'Das Paket für die Selbstaktualisierung hat nicht den erwarteten Aufbau (theme_updater-<Version>/system/modules/pct_theme_updater).';
