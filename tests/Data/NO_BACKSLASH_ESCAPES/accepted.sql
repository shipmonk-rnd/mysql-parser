SELECT '\', 'a\\b', 'a\n', 'it''s\', N'\', _utf8mb4'\', "\", "a""\"
;
SELECT a FROM t WHERE a LIKE 'x\%' ESCAPE '\' AND b = '\' 'x'
;
SELECT @'a\', @`a\`, @"a\"
;
CREATE USER 'u\'@'h\' IDENTIFIED BY '\'
;
CREATE TABLE t (a CHAR(1) DEFAULT '\' COMMENT 'C:\dir\', b ENUM('\', '/'))
