-- Phần C / Issue #3: chỉ dùng trong DB phát triển, sau seed A/B.
-- Không giả định ID/mã công ty/nhân viên. Lấy khóa từ bảng companies/employees.
-- File thành phần: transaction được bao ở seed.sql do assemble.php tạo.
SET time_zone = '+07:00';
SET @c_today = CURDATE();
SET @c_first_day = DATE_SUB(DATE_SUB(@c_today, INTERVAL DAYOFMONTH(@c_today) - 1 DAY), INTERVAL 1 MONTH);

-- Báo lỗi CHECK nếu chưa có NV hoạt động/đã đặt mật khẩu của ít nhất hai công ty.
CREATE TEMPORARY TABLE c_seed_ready (ready TINYINT NOT NULL CHECK (ready = 1));
INSERT INTO c_seed_ready
SELECT IF(COUNT(DISTINCT company_id) >= 2, 1, 0) FROM employees
WHERE status = 1 AND password IS NOT NULL AND join_date < @c_today;

CREATE TEMPORARY TABLE c_seed_offsets (n INT NOT NULL PRIMARY KEY);
INSERT INTO c_seed_offsets VALUES
(0),(1),(2),(3),(4),(5),(6),(7),(8),(9),
(10),(11),(12),(13),(14),(15),(16),(17),(18),(19),
(20),(21),(22),(23),(24),(25),(26),(27),(28),(29),
(30),(31),(32),(33),(34),(35),(36),(37),(38),(39),
(40),(41),(42),(43),(44),(45),(46),(47),(48),(49),
(50),(51),(52),(53),(54),(55),(56),(57),(58),(59),(60),(61);

INSERT INTO attendances
    (company_id, employee_id, work_date, check_in, check_out, check_in_ip, check_out_ip,
     late_minutes, early_minutes, work_minutes)
SELECT company_id, employee_id, day, entered, exited, '127.0.0.1',
    IF(exited IS NULL, NULL, '127.0.0.1'),
    IF(entered > DATE_ADD(scheduled_start, INTERVAL late_grace_minutes MINUTE),
        GREATEST(0, TIMESTAMPDIFF(MINUTE, scheduled_start, entered)), 0),
    IF(exited IS NULL, 0, GREATEST(0, TIMESTAMPDIFF(MINUTE, exited, scheduled_end))),
    IF(exited IS NULL, 0, GREATEST(0,
        TIMESTAMPDIFF(MINUTE, entered, exited) -
        IF(break_start_at IS NULL OR break_end_at IS NULL, 0,
            GREATEST(0, TIMESTAMPDIFF(MINUTE,
                GREATEST(entered, break_start_at), LEAST(exited, break_end_at))))))
FROM (
    SELECT e.company_id, e.id AS employee_id, d.day, c.late_grace_minutes,
        TIMESTAMP(d.day, c.work_start) AS scheduled_start,
        TIMESTAMP(d.day, c.work_end) AS scheduled_end,
        TIMESTAMP(d.day, c.break_start) AS break_start_at,
        TIMESTAMP(d.day, c.break_end) AS break_end_at,
        DATE_ADD(TIMESTAMP(d.day, c.work_start),
            INTERVAL IF(MOD(e.id + d.n, 7) = 0
                AND TIMESTAMPDIFF(MINUTE, TIMESTAMP(d.day, c.work_start), TIMESTAMP(d.day, c.work_end)) > c.late_grace_minutes + 27,
                c.late_grace_minutes + 7, 0) MINUTE) AS entered,
        CASE WHEN MOD(e.id + d.n, 23) = 0 THEN NULL
            ELSE DATE_SUB(TIMESTAMP(d.day, c.work_end),
                INTERVAL IF(MOD(e.id + d.n, 11) = 0
                    AND TIMESTAMPDIFF(MINUTE, TIMESTAMP(d.day, c.work_start), TIMESTAMP(d.day, c.work_end)) > 20,
                    20, 0) MINUTE) END AS exited
    FROM employees e JOIN companies c ON c.id = e.company_id
    CROSS JOIN (SELECT n, DATE_ADD(@c_first_day, INTERVAL n DAY) AS day FROM c_seed_offsets) d
    WHERE e.status = 1 AND e.password IS NOT NULL
        AND d.day >= e.join_date AND d.day < @c_today
        AND FIND_IN_SET(WEEKDAY(d.day) + 1, c.work_days) > 0
) sample;

DROP TEMPORARY TABLE c_seed_offsets;
DROP TEMPORARY TABLE c_seed_ready;
-- Không UPDATE/DELETE bản ghi có sẵn. Import lần hai sẽ lỗi khóa trùng, không ghi đè công.
