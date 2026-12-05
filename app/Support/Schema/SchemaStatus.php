<?php

namespace App\Support\Schema;

enum SchemaStatus: string
{
    /** No Kasmin tables yet in a database that answers – the installer has to run. */
    case NotInstalled = 'not_installed';

    /**
     * The database does not answer (no connection, wrong password, server down) – decision 26B: a page of its own (503), never
     * the installer; it is no empty database.
     */
    case Unreachable = 'unreachable';

    /** Database and code match. */
    case Ok = 'ok';

    /** The code contains migrations that have not run yet – an upgrade is required. */
    case UpgradeRequired = 'upgrade_required';

    /** The database was upgraded by a newer Kasmin version – this code must not run against it. */
    case DatabaseNewer = 'database_newer';
}
