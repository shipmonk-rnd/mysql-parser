SELECT a || b, 'x' || a || 'y', a || b COLLATE utf8mb4_bin, -a || !b FROM t
;
SELECT a * b || c, a || b ^ c, a || b OR c, NOT a || b, a || b IS NULL FROM t
;
SELECT a FROM t WHERE a LIKE '%' || b || '%' ESCAPE '|' || '' AND a || b = 'x' AND a NOT LIKE b || '%'
;
SELECT 1 MEMBER OF ('[' || a || ']') FROM t
;
SELECT NTH_VALUE(a, 1 || 2) OVER w, JSON_VALUE(a || b, '$.x'), INTERVAL 1 DAY + a || b FROM t WINDOW w AS ()
;
CREATE TABLE t (a CHAR(1), b CHAR(2) GENERATED ALWAYS AS (a || 'x'), CHECK (a || b <> ''))
