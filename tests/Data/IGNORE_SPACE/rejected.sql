CREATE TABLE count (a INT)
;
CREATE TABLE t (count CHAR(9), KEY (count (1)))
;
CREATE TABLE t (a INT, KEY max (a))
;
CREATE TABLE t (a INT REFERENCES count (a))
;
CREATE VIEW count (a) AS SELECT 1
;
CREATE PROCEDURE count () SELECT 1
;
CALL count (1)
;
INSERT INTO count (a) VALUES (1)
;
WITH count (a) AS (SELECT 1) SELECT 1
