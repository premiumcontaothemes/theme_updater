<?php

/**
 * Eclipse X theme updater for Contao
 *
 * @copyright   Seamedia GmbH
 * @license     Proprietary. Use only as part of a licensed Eclipse X installation.
 * @author      Seamedia GmbH
 * @package     pct_theme_updater
 */

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['notice']['version_conflict'] = array('Contao version not supported', 'The theme updater requires Contao 5.3 or later and PHP 8.1 or later. Please update Contao first.');
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['notice']['incomplete'] = array('Theme updater incomplete', 'The module files are incomplete. Please run the self-update again or reinstall the module.');

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['navigation']['overview'] = 'Overview';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['navigation']['label'] = 'Update navigation';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['steps']['loading'] = 'Load data';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['steps']['unzip'] = 'Unpack';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['steps']['copy_files'] = 'Copy files';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['steps']['clear_cache'] = 'Clear cache';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['steps']['db_update_modules'] = 'Database and migration';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['steps']['manual_adjustment'] = 'Manual adjustments';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['start_update'] = 'Start update';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['choose_product'] = 'Use this product';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['save_license'] = 'Check and save license';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['reset'] = 'Reset and start over';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['show_log'] = 'Open system log';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['settings'] = 'Open system settings';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['open_changelog'] = 'Show changes';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['customer_area'] = 'Go to customer area';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['install_version'] = 'Install version %s now';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['headline'] = 'Ready to update';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['theme'] = 'Theme';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['installed'] = 'Installed version';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['available'] = 'Available version';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['release'] = 'Released on';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['changelog'] = 'Changelog';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['up_to_date'] = 'Your installation is already up to date.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['customer_files'] = 'The update overwrites package files of the same name in the templates folder, even if you have changed them. Your own files with other names are kept. customize.css, customize.js and the favicon folder are backed up and restored.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['backup_confirm'] = 'I have created a complete backup of the files and the database.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['ready']['backup_hint'] = 'The update cannot be started without this confirmation.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['choose_product']['headline'] = 'Choose a product';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['choose_product']['intro'] = 'Your order contains several products. Please choose which theme to update.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['enter_theme_license']['headline'] = 'Enter your order number';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['enter_theme_license']['intro'] = 'No order number is stored for this installation yet. You will find the order number and the e-mail address in your order confirmation.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['enter_theme_license']['order_number'] = 'Order number';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['enter_theme_license']['email'] = 'E-mail address of the order';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['headline'] = 'The update cannot continue';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['unknown'] = 'An unknown error occurred. Details are in the system log.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['manifest'] = 'The update server is currently not reachable. Please try again later.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['license_file_unreadable'] = 'The file var/pct_license cannot be read (link, folder or missing read permission). Please check the file on the server.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['license_not_confirmed'] = 'Order number and e-mail address do not belong to a license for this domain.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['field_required'] = 'Please fill in this field.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['order_number_invalid'] = 'The order number is not valid.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['email_invalid'] = 'Please enter a valid e-mail address.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['license_invalid'] = 'The theme license or the updater license is invalid.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['updater_license_invalid'] = 'The updater license is invalid.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['elapsed'] = 'The updater license has expired. Please extend the care package in the customer area.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['api'] = 'The license server did not answer. Please try again later.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['access_denied'] = 'The license server denied access.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['no_file'] = 'The update server did not provide a theme package for this order.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['product_invalid'] = 'Please choose one of the offered products.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['memory_limit'] = 'The PHP memory limit (memory_limit) is %s, at least %s MB are required.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['changelog_missing'] = 'The installed theme version could not be determined (templates/changelog.txt is missing).';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['filesystem'] = 'A file could not be written or deleted. Please check the write permissions; details are in the system log.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['tmp_folder'] = 'The temporary folder of the updater could not be emptied. Please check the tmpFolder setting and the write permissions; details are in the system log.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['backup_required'] = 'Please confirm first that a backup exists.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['hint']['recommended_start'] = 'Version %s is installed. Updating from Eclipse X 4.0 or later is recommended.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['hint']['registration'] = 'The domain of this installation differs from the registered licensee domain. Please check the registration in the customer area or open the back end on the "update" subdomain of your domain.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['hint']['symlinks_failed'] = 'The public symlinks could not be recreated. Until they are, files from the files folder and from module folders may be missing in the front end. Please recreate them in the Contao Manager under "System maintenance" or with the contao:symlinks command; details are in the system log.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['access_denied']['headline'] = 'Access denied';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['access_denied']['hint'] = 'Please check in the customer area that the order number is correct and that this domain is registered as the licensee domain.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['subdomain']['headline'] = 'Subdomain detected';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['subdomain']['message'] = 'The updater runs on the subdomain %s. Updates are only possible on the registered main domain or on the "update" subdomain.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['subdomain']['hint'] = 'Open the back end on the registered main domain or on the update.<your-domain> subdomain. If this subdomain is your registered licensee domain, please contact support.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['version_conflict']['headline'] = 'Contao version not approved';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['version_conflict']['message'] = 'The installed Contao version %s is not approved for this theme update. Please use Contao LTS 5.3 or later.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['version_conflict']['allowed'] = 'Approved: %s';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['headline'] = 'Update the theme updater';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['outdated'] = 'Theme updater %s is outdated. Theme updates require at least version %s.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['manager_hint'] = 'This module is managed by Composer. Please update it through the Contao Manager.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['install_hint'] = 'The new version is downloaded and copied over the existing module files. Please wait until the process has finished.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['no_package'] = 'The update server does not name a package for the self-update.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['run_step'] = 'Run step "%s"';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['progress']['running'] = 'The step "%s" is running. Please wait.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['progress']['wait_hint'] = 'Please do not close this window or reload the page until the next step appears.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['progress']['manual_start'] = 'If the step does not start by itself (for example because JavaScript is disabled or could not be loaded), please start it with the button.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['progress']['network_error'] = 'The connection to the server was lost. Check the system log and reset the updater if necessary.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['progress']['error_link'] = 'Open the error page';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['token_invalid'] = 'The session has expired or the request token is invalid. Please reload the page.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['download_failed'] = 'The theme package could not be downloaded.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['file_missing'] = 'The downloaded theme package was not found. Please reset the updater and start the update again.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['unzip_failed'] = 'The theme package could not be unpacked.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['unpacked_missing'] = 'The unpacked folder of the theme package is missing. Please reset the updater and start the update again.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['schema_failed'] = 'The database tables could not be extended.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['data_migration_failed'] = 'The data migration failed.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['template_operations_failed'] = 'The template files could not be backed up or moved.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['template_hierarchy_failed'] = 'Contao\'s template hierarchy could not be rebuilt.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['database_step_failed'] = 'The step "Database and migration" finished with errors. Details are listed above and in the system log.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['cache_failed'] = 'The cache directory could not be removed. Please clear the cache in the Contao Manager and continue the update.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['session_failed'] = 'The progress could not be stored in the user session. Details are in the system log where possible; please reset the theme updater and start the update again.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['prepare_failed'] = 'The step could not be prepared. Details are in the system log where possible; please reset the theme updater and start the update again.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['progress']['http_error'] = 'The server answered with HTTP %s instead of the expected result. Please reload the page or check the system log.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['headline'] = 'Manual adjustments';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['installed'] = 'Files and database have been updated.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['not_installed'] = 'The installation is not complete yet. Use “Overview” to return to the update preparation.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['skipped_modules'] = 'These modules are managed by Composer and were not replaced. Please update them in the Contao Manager:';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['intro'] = 'These tasks were added since your start version %s. Tick what you have done; the update can be finished without all ticks.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['mandatory'] = 'Required';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['details'] = 'Show instructions';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['no_tasks'] = 'This update requires no manual adjustments.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['finish_hint'] = '"Finish update" stores the task state, removes the cached theme version and empties the temporary folder of the updater.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['saved'] = 'The task state has been saved.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['manual_adjustment']['completed_by'] = 'Done by %s on %s';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['open_link'] = 'More information';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['save_tasks'] = 'Save task state';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['finish_update'] = 'Finish update';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['back_to_module'] = 'Back to the theme updater';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['done']['headline'] = 'Update finished';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['done']['completed'] = 'The theme update has been finished.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['done']['no_manifest_entry'] = 'The update server has no entry for the installed theme. The summary cannot be shown.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['current'] = 'Theme updater %s is up to date.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['repair'] = 'The files of theme updater %s are incomplete or come from different versions (for example after an interrupted self-update). Please install the current package again.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['buttons']['repair_module'] = 'Reinstall the theme updater';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['self_update']['running'] = 'The theme updater is being updated. Please wait.';

$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['step_order'] = 'This step can only run after "%s". Please start the update with "Start update".';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['log_file'] = 'The logFile setting of the updater is invalid. Please check localconfig.php; details are in the system log.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['self_update_download'] = 'The self-update package could not be downloaded.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['self_update_not_newer'] = 'The self-update package (version %s) is not newer than the installed version %s and was not installed.';
$GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['error']['self_update_layout'] = 'The self-update package does not have the expected layout (theme_updater-<version>/system/modules/pct_theme_updater).';
