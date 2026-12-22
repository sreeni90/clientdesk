<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DatabaseTables
{
    /**
     * Table names in the connection's own database. Without a schema, MySQL
     * and MariaDB list every database the user can see.
     *
     * @return list<string>
     */
    public static function of(?string $connection = null): array
    {
        $db = DB::connection($connection);
        $schema = in_array($db->getDriverName(), ['mysql', 'mariadb'], true) ? $db->getDatabaseName() : null;

        return Schema::connection($connection)->getTableListing($schema, schemaQualified: false);
    }
}
