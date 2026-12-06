SELECT 'CREATE DATABASE tsada_test_slotegrator OWNER tsada_test'
WHERE NOT EXISTS (
    SELECT FROM pg_database WHERE datname = 'tsada_test_slotegrator'
)\gexec
