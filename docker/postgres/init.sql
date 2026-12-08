-- Runs once, when the postgres volume is first created.
-- The main database comes from POSTGRES_DB; this adds a separate one for Pest
-- so running tests never wipes development data.
CREATE DATABASE paydesk_test;
