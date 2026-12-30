SELECT "a"."b", "t".*, "a""b", "a\" FROM "s"."t"
;
SELECT a "b", a AS "c", 'text' "d", "e" 'f' FROM "t" "u" JOIN "v" AS "w" USING ("id")
;
SELECT "f"(1), "s"."g"(1) FROM t
;
SELECT x"41", N"a", DATE "2026-01-01", {d "a"} FROM t
;
SELECT MATCH ("a", "b") AGAINST ('x') FROM t LIMIT "count"
;
SELECT "a"->'$.x', "a"->>'$.y' FROM t
;
SELECT * FROM t WHERE "a" = 'a "quoted" text' AND `b` = "c"
;
WITH "c" ("a") AS (SELECT 1) SELECT "a" FROM "c"
;
INSERT INTO "t" ("a", "b") VALUES ('x', "a") ON DUPLICATE KEY UPDATE "b" = "a"
;
CREATE TABLE "order" ("select" INT, "a b" CHAR(1) DEFAULT 'x' COMMENT 'y', PRIMARY KEY ("select"), KEY "i" ("a b" (1)), CONSTRAINT "fk" FOREIGN KEY ("select") REFERENCES "u" ("id"))
;
ALTER TABLE "t" ADD COLUMN "a" INT AFTER "b", ALGORITHM = "INPLACE"
;
CREATE DEFINER = "u"@"h" VIEW "v" AS SELECT "a" FROM "t"
;
CREATE PROCEDURE "p"("a" INT) "l": BEGIN DECLARE "b" INT; SET "b" = "a"; LEAVE "l"; END "l"
;
SET SESSION "sql_mode" = 'ANSI', @"a" = "b"
