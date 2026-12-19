<?php

namespace App\Support\Schema;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Grammars\MySqlGrammar;
use Illuminate\Database\Schema\Grammars\SQLiteGrammar;
use Illuminate\Support\Fluent;

/**
 * The blueprint of every migration.
 *
 * Names (96A): an index or foreign key whose generated name would be longer than MariaDB and MySQL allow (64 characters) gets
 * a shortened name with a hash of the long one. Laravel names an index after the table with its prefix, the columns and the
 * type (kasmin_system_notification_person_system_notification_id_person_id_unique). Without a prefix every name of Kasmin
 * fits; with a prefix a few would be too long; they become the first 55 characters, "_" and 8 characters of the SHA-256 of the
 * full name. The same columns always give the same name, so dropping an index by its columns (dropIndex(['…'])) finds it.
 *
 * One statement per new table (N11, 51): on MariaDB and MySQL, Laravel creates a table and then adds every index and every
 * foreign key with a statement of its own. Each of them waits for the disk of the server, and a foreign key copies the
 * table: on shared hosting the installation took minutes. Here they are part of CREATE TABLE. What the migration says and
 * what the database holds afterwards stay the same.
 *
 * Foreign keys on SQLite: MariaDB and MySQL index the columns of every foreign key by themselves, SQLite does not – deleting a
 * person would read every table that refers to people from start to end. Here it gets the same indexes; they go with the
 * foreign key or its column, as on MariaDB and MySQL.
 */
class TableBlueprint extends Blueprint
{
    public const int MAX = 64;

    /**
     * @param  string  $type
     * @param  array<mixed>  $columns
     */
    protected function createIndexName($type, array $columns): string
    {
        return self::shorten(parent::createIndexName($type, $columns));
    }

    public static function shorten(string $name): string
    {
        return strlen($name) <= self::MAX ? $name : substr($name, 0, 55).'_'.substr(hash('sha256', $name), 0, 8);
    }

    /** @return list<string> */
    public function toSql(): array
    {
        /** @var list<string> $statements */
        $statements = array_values(parent::toSql());
        if ($this->grammar instanceof SQLiteGrammar) {
            return [...$this->withoutIndexesOfDropped($this->grammar), ...$statements, ...$this->indexesOfForeignKeys($this->grammar)];
        }

        return $this->creating() && $this->grammar instanceof MySqlGrammar ? $this->inOneStatement($statements, $this->grammar) : $statements;
    }

    /**
     * @param  list<string>  $statements  CREATE TABLE, then ALTER TABLE … ADD for every index and foreign key
     * @return list<string>
     */
    private function inOneStatement(array $statements, MySqlGrammar $grammar): array
    {
        $table = $grammar->wrapTable($this);
        $add = "alter table {$table} add ";
        $create = null;
        $parts = [];
        $others = [];
        foreach ($statements as $statement) {
            if ($create === null && str_starts_with($statement, "create table {$table} (")) {
                $create = $statement;
            } elseif ($create !== null && str_starts_with($statement, $add) && preg_match('/, (algorithm|lock)=\w+$/', $statement) !== 1) {
                // "alter table `x` add index `n`(`a`)" and "index `n`(`a`)" inside CREATE TABLE: the same definition.
                $parts[] = substr($statement, strlen($add));
            } else {
                $others[] = $statement;
            }
        }
        if ($create === null) {
            return $statements;
        }
        $end = (int) strrpos($create, ')'); // after the columns only the character set, the collation and the engine follow

        return [substr($create, 0, $end).($parts === [] ? '' : ', '.implode(', ', $parts)).substr($create, $end), ...$others];
    }

    /**
     * An index for the columns of every foreign key of this blueprint that no other index of it begins with.
     *
     * @return list<string>
     */
    private function indexesOfForeignKeys(SQLiteGrammar $grammar): array
    {
        $indexed = [];
        foreach ($this->commands as $command) {
            if (in_array($command->get('name'), ['index', 'unique', 'primary'], true)) {
                $indexed[] = array_values((array) $command->get('columns'));
            }
        }
        $statements = [];
        foreach ($this->commands as $command) {
            if ($command->get('name') !== 'foreign') {
                continue;
            }
            $columns = array_values((array) $command->get('columns'));
            if (array_filter($indexed, fn (array $index): bool => array_slice($index, 0, count($columns)) === $columns) !== []) {
                continue;
            }
            $indexed[] = $columns;
            $index = new Fluent(['index' => $this->createIndexName('foreign', $columns), 'columns' => $columns]);
            $statements[] = (string) preg_replace('/^create index /', 'create index if not exists ', $grammar->compileIndex($this, $index));
        }

        return $statements;
    }

    /**
     * SQLite refuses to drop a column an index still refers to: the index of a foreign key (above) goes first.
     *
     * @return list<string>
     */
    private function withoutIndexesOfDropped(SQLiteGrammar $grammar): array
    {
        $names = [];
        foreach ($this->commands as $command) {
            $index = $command->get('index');
            if ($command->get('name') === 'dropForeign' && is_string($index)) {
                $names[] = $index;
            } elseif ($command->get('name') === 'dropColumn') {
                foreach ((array) $command->get('columns') as $column) {
                    $names[] = $this->createIndexName('foreign', [$column]);
                }
            }
        }

        return array_map(fn (string $name): string => 'drop index if exists '.$grammar->wrap($name), array_values(array_unique($names)));
    }
}
