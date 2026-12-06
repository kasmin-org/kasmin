<?php

namespace Tests\Feature\Schema;

use App\Support\Backup\DatabaseRestore;
use Tests\TestCase;

/**
 * P10 (0.46.2): the restore runs only the statements a backup of Kasmin consists of. Checked without a database here;
 * DatabaseRestoreTest restores real backups on MariaDB and MySQL.
 */
class RestoreAllowListTest extends TestCase
{
    public function test_the_statements_of_a_backup_are_allowed(): void
    {
        foreach ([
            'SET NAMES utf8mb4;',
            'SET FOREIGN_KEY_CHECKS=0;',
            "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';",
            "SET time_zone='+00:00';", // 0.64.2: a backup with TIMESTAMP columns says it was read in UTC
            'DROP TABLE IF EXISTS `people`;',
            "CREATE TABLE `people` (\n  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,\n  `first_name` varchar(255) NOT NULL COMMENT 'SELECT; DROP',\n  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`data`)),\n  `created_at` timestamp NULL DEFAULT NULL,\n  PRIMARY KEY (`id`),\n  KEY `people_family_id_foreign` (`family_id`),\n  CONSTRAINT `people_family_id_foreign` FOREIGN KEY (`family_id`) REFERENCES `families` (`id`) ON DELETE SET NULL\n) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",
            'CREATE TABLE `legacy` (`id` int NOT NULL) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;',
            "INSERT INTO `people` (`id`,`first_name`,`note`) VALUES ('1','Nüß\\'\"; DROP TABLE people; -- \\\\ \n zweite Zeile;',NULL);",
            "INSERT INTO `select` (`select`,`grant`) VALUES ('SELECT * INTO OUTFILE','GRANT ALL');",
        ] as $statement) {
            $this->assertTrue(DatabaseRestore::allowed($statement), $statement);
        }
    }

    public function test_anything_else_is_refused(): void
    {
        foreach ([
            "GRANT ALL PRIVILEGES ON *.* TO 'kasmin'@'%';",
            'CREATE TRIGGER `t` BEFORE INSERT ON `people` FOR EACH ROW SET NEW.first_name = 1;',
            "SELECT * FROM `people` INTO OUTFILE '/var/www/html/public/x.txt';",
            'CREATE TABLE `copy` (`id` int) ENGINE=InnoDB SELECT * FROM mysql.user;',
            "CREATE TABLE `files` (`line` text) ENGINE=CONNECT TABLE_TYPE=DOS FILE_NAME='/etc/passwd';",
            "CREATE TABLE `files` (`id` int) ENGINE=InnoDB DATA DIRECTORY='/tmp';",
            "CREATE TABLE `remote` (`id` int) ENGINE=FEDERATED CONNECTION='mysql://u:p@host/db/t';",
            "INSERT INTO `people` (`first_name`) VALUES (LOAD_FILE('/etc/passwd'));",
            'INSERT INTO `people` (`first_name`) SELECT `user` FROM mysql.user;',
            "INSERT INTO `people` (`first_name`) VALUES ('x') ON DUPLICATE KEY UPDATE `first_name`='y';",
            "INSERT INTO other.`people` (`first_name`) VALUES ('x');",
            "INSERT INTO `people` (`first_name`) VALUES ('x'); DROP TABLE `roles`;",
            'DROP DATABASE `kasmin`;',
            'DROP TABLE `people`;',
            'SET GLOBAL general_log = 1;',
            "SET @x = 'y';",
            "SET time_zone='+03:00';",
            "SET time_zone='+00:00', GLOBAL general_log = 1;",
            'CREATE USER `x`;',
            'CREATE PROCEDURE `p`() SELECT 1;',
            'LOAD DATA INFILE "/etc/passwd" INTO TABLE `people`;',
            "INSERT INTO `people` (`first_name`) VALUES ('unterminated);",
        ] as $statement) {
            $this->assertFalse(DatabaseRestore::allowed($statement), $statement);
        }
    }

    /**
     * Review of 0.46.2: the check has to read a statement exactly as the server does. Each of these passed it and ran the
     * CREATE TABLE in the middle on MariaDB 10.11 (it could as well have been a GRANT): a text in double quotes or a comment
     * hid a quote from the check, NO_BACKSLASH_ESCAPES ended a text earlier for the server than for the check, and a second
     * ENGINE overrode the first.
     */
    public function test_sql_hidden_from_the_check_is_refused(): void
    {
        foreach ([
            "CREATE TABLE `a` (`a` varchar(5) DEFAULT \"'\") ENGINE=InnoDB; GRANT ALL ON *.* TO `x`; CREATE TABLE `b` (`b` varchar(5) DEFAULT \"'\") ENGINE=InnoDB;",
            "CREATE TABLE `a` (`a` int /* ' */) ENGINE=InnoDB; GRANT ALL ON *.* TO `x`; CREATE TABLE `b` (`b` int /* ' */) ENGINE=InnoDB;",
            "CREATE TABLE `a` (`a` int # '\n) ENGINE=InnoDB; GRANT ALL ON *.* TO `x`; -- '\n;",
            "SET SQL_MODE='NO_BACKSLASH_ESCAPES';",
            "SET SQL_MODE='ANSI_QUOTES';",
            "SET SQL_MODE='';",
            'INSERT INTO `people` (`first_name`) VALUES ("x");',
            'CREATE TABLE `files` (`id` int) ENGINE=InnoDB ENGINE=CONNECT;',
            "CREATE TABLE `files` (`a` text DEFAULT (LOAD_FILE('/etc/passwd'))) ENGINE=InnoDB;",
        ] as $statement) {
            $this->assertFalse(DatabaseRestore::allowed($statement), $statement);
        }
        // The text of a value may hold all of that: it stays a text.
        $this->assertTrue(DatabaseRestore::allowed("INSERT INTO `people` (`note`) VALUES ('\" /* # -- ENGINE=CONNECT \\' \"');"));
    }

    /**
     * Review after 0.46.2: the server takes the last engine named, and the second one may be written without "=", in
     * quotes or in backticks (on MariaDB 10.11 and MySQL 8.4 each of these created a table of the second engine – with
     * CONNECT, one that reads and writes files of the server). A NUL byte outside a text is refused, too.
     */
    public function test_a_second_engine_in_any_spelling_is_refused(): void
    {
        foreach ([
            "CREATE TABLE `files` (`line` text) ENGINE=InnoDB ENGINE CONNECT TABLE_TYPE=DOS FILE_NAME='/etc/passwd';",
            "CREATE TABLE `files` (`line` text) ENGINE=InnoDB ENGINE 'CONNECT';",
            'CREATE TABLE `files` (`line` text) ENGINE=InnoDB ENGINE `CONNECT`;',
            "CREATE TABLE `files` (`line` text) ENGINE=InnoDB\tengine connect;",
            "CREATE TABLE `files` (`line` text) ENGINE=InnoDB,\nENGINE 'MyISAM';",
            "CREATE TABLE `files` (`line` text) ENGINE=InnoDB\x00;",
        ] as $statement) {
            $this->assertFalse(DatabaseRestore::allowed($statement), $statement);
        }
        // A name or a text that says ENGINE is no engine.
        $this->assertTrue(DatabaseRestore::allowed("CREATE TABLE `engine` (`engine` varchar(20) DEFAULT 'ENGINE CONNECT') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"));
    }

    public function test_a_long_text_does_not_hit_the_limits_of_regular_expressions(): void
    {
        $text = str_repeat("Lorem ipsum \\' dolor; sit '' amet\n", 200000); // about 7 MB
        $this->assertTrue(DatabaseRestore::allowed("INSERT INTO `mail_templates` (`html`) VALUES ('".$text."');"));
    }
}
