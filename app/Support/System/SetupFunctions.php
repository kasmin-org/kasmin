<?php

namespace App\Support\System;

/**
 * N2 (3, 4): the set-up script installer/kasmin-setup.php is also a library – its download in stages (ks_job_new(),
 * ks_job_step()), the check of a database server (ks_check_database_server()) and the bar of the steps are used by Kasmin itself,
 * one implementation for the set-up script, the self-update and the web installer. Loaded once, without its page.
 */
final class SetupFunctions
{
    public static function load(): void
    {
        if (function_exists('ks_job_step')) {
            return;
        }
        if (! defined('KASMIN_SETUP_FUNCTIONS_ONLY')) {
            define('KASMIN_SETUP_FUNCTIONS_ONLY', true);
        }
        require_once base_path('installer/kasmin-setup.php');
    }
}
