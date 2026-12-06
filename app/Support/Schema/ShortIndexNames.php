<?php

namespace App\Support\Schema;

use Illuminate\Database\Schema\Blueprint;

/**
 * The blueprint of every migration (96A): an index or foreign key whose generated name would be longer than MariaDB and
 * MySQL allow (64 characters) gets a shortened name with a hash of the long one.
 *
 * Laravel names an index after the table with its prefix, the columns and the type
 * (kasmin_system_notification_user_system_notification_id_user_id_unique). Without a prefix every name of Kasmin fits –
 * and stays exactly as it was, so installations without a prefix keep their names. With a prefix a few would be too long;
 * they become the first 55 characters, "_" and 8 characters of the SHA-256 of the full name. The same columns always give
 * the same name, so dropping an index by its columns (dropIndex(['…'])) finds it.
 */
class ShortIndexNames extends Blueprint
{
    public const MAX = 64;

    /**
     * @param  string  $type
     * @param  array<int, string>  $columns
     */
    protected function createIndexName($type, array $columns): string
    {
        return self::shorten(parent::createIndexName($type, $columns));
    }

    public static function shorten(string $name): string
    {
        return strlen($name) <= self::MAX ? $name : substr($name, 0, 55).'_'.substr(hash('sha256', $name), 0, 8);
    }
}
