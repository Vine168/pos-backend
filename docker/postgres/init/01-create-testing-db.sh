#!/bin/sh
# Creates the database the Pest suite runs against (see phpunit.xml).
set -e
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<-SQL
    CREATE DATABASE pos_testing OWNER "$POSTGRES_USER";
SQL
