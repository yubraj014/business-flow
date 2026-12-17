#!/bin/bash
set -euo pipefail

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname postgres <<-SQL
    \c template1
    CREATE EXTENSION IF NOT EXISTS citext;
    CREATE EXTENSION IF NOT EXISTS pg_trgm;
    \c postgres

    CREATE ROLE ${BF_APP_USER} WITH LOGIN PASSWORD '${BF_APP_PASSWORD}' CREATEDB;

    CREATE DATABASE bf_central OWNER ${BF_APP_USER};
    CREATE DATABASE bf_testing OWNER ${BF_APP_USER};
SQL
