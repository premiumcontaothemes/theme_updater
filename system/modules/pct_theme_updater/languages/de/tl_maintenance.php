<?php

/**
 * Eclipse X theme updater for Contao
 *
 * @copyright   Seamedia GmbH
 * @license     Proprietary. Use only as part of a licensed Eclipse X installation.
 * @author      Seamedia GmbH
 * @package     pct_theme_updater
 */

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['headline'] = 'Theme-Updater: Datenbereinigung';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['intro'] = 'Diese Aufgaben passen Bestandsdaten an geänderte Vorgaben des Themes an. Bitte legen Sie vorher eine Datenbanksicherung an.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['job'] = 'Aufgabe';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['description'] = 'Beschreibung';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['run'] = 'Ausgewählte Aufgaben ausführen';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['done'] = 'Die Aufgaben wurden ausgeführt (geänderte Datensätze):';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['nothing_selected'] = 'Es wurde keine Aufgabe ausgewählt.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['jobs']['news_order'] = 'Sortierung der Nachrichtenlisten';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['jobs']['center_center_to_crop'] = 'Bildgrößen-Modus „center_center“ ersetzen';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['jobs']['form_textfield_form_text'] = 'Formular-Templates „form_textfield“ umbenennen';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['jobs_help']['news_order'] = 'Setzt in Nachrichtenmodulen die nicht mehr vorhandene Sortierung „date DESC“ auf „order_date_desc“.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['jobs_help']['center_center_to_crop'] = 'Ersetzt in den Bildgrößen von Modulen, Inhaltselementen, CustomElement-Attributen und CustomElement-Werten den Modus „center_center“ durch „crop“.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['jobs_help']['form_textfield_form_text'] = 'Benennt in Formularfeldern die Templates „form_textfield…“ in „form_text…“ um.';
