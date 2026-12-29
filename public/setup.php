<?php

/*
 * Kasmin set-up for the ZIP way (N2 A): the package was unpacked into the folder of the domain by hand. Open
 * https://<your domain>/setup.php – the set-up script (installer/kasmin-setup.php) finds the files, checks them against the
 * checksums of the package, asks for the database and hands over to the installation wizard /install. Once Kasmin is configured
 * (the file .env exists) or in a container, this page opens nothing.
 */

declare(strict_types=1);

define('KASMIN_SETUP_TARGET', dirname(__DIR__));
define('KASMIN_SETUP_SCRIPT', __FILE__);

require dirname(__DIR__).'/installer/kasmin-setup.php';
