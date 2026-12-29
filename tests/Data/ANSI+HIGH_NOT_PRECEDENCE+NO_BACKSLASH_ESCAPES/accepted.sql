SELECT NOT "a" || '\' BETWEEN '\' AND NOT "b\" || COUNT (*) FROM "t"
;
CREATE TABLE "t" ("a\" CHAR(9) DEFAULT '\' COMMENT '\n', CHECK (NOT "a\" || '\' = '0\'))
