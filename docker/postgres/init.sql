SELECT 'CREATE DATABASE notifications_test OWNER notify'
WHERE NOT EXISTS (
    SELECT FROM pg_database WHERE datname = 'notifications_test'
)\gexec
