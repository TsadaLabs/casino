CREATE ROLE casino_reader LOGIN;
CREATE ROLE casino_writer LOGIN;
CREATE DATABASE casino_slots_test;
CREATE DATABASE occupied_test;
\connect occupied_test
CREATE TABLE sentinel(id bigint primary key);
INSERT INTO sentinel VALUES (1);
