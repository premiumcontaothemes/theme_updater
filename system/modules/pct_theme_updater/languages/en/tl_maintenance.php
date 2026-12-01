<?php

/**
 * Eclipse X theme updater for Contao
 *
 * @copyright   Seamedia GmbH
 * @license     Proprietary. Use only as part of a licensed Eclipse X installation.
 * @author      Seamedia GmbH
 * @package     pct_theme_updater
 */

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['headline'] = 'Theme updater: data cleanup';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['intro'] = 'These jobs adapt existing data to changed theme conventions. Please create a database backup first.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['job'] = 'Job';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['description'] = 'Description';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['run'] = 'Run the selected jobs';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['done'] = 'The jobs have been run (changed records):';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['maintenance']['nothing_selected'] = 'No job was selected.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['jobs']['news_order'] = 'Sort order of news lists';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['jobs']['center_center_to_crop'] = 'Replace the image size mode "center_center"';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['jobs']['form_textfield_form_text'] = 'Rename the form templates "form_textfield"';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['jobs_help']['news_order'] = 'Sets the removed sort order "date DESC" of news modules to "order_date_desc".';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['jobs_help']['center_center_to_crop'] = 'Replaces the mode "center_center" with "crop" in the image sizes of modules, content elements, CustomElement attributes and CustomElement values.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['jobs_help']['form_textfield_form_text'] = 'Renames the templates "form_textfield…" of form fields to "form_text…".';
