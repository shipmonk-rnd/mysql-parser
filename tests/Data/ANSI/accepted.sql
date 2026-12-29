SELECT "a" || "b" || 'c', COUNT (*) FROM "t" WHERE "a" || 'x' LIKE "b" || '%'
;
CREATE TABLE "count" ("a" CHAR(9) DEFAULT (CAST ("b" AS CHAR) || 'x'))
