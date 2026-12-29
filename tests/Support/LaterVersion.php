<?php

namespace Tests\Support;

use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use Illuminate\Database\Migrations\Migrator;

/**
 * For the tests of an update: the files of a later version of Kasmin are installed, and the database does not have their
 * migration yet (tests/Fixtures/migrations).
 */
trait LaterVersion
{
    protected const string LATER_MIGRATION = '2990_01_01_000000_a_change_of_a_later_version';

    protected function newFilesInstalled(): void
    {
        app(Migrator::class)->path(base_path('tests/Fixtures/migrations'));
        $this->assertSame(SchemaStatus::UpgradeRequired, app(SchemaGuard::class)->status(fresh: true));
    }
}
