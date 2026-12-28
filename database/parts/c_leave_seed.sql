-- Thứ Hai tuần trước và tuần sau đều là ngày làm việc của hai công ty mẫu.
SET @monday = DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY);
INSERT INTO leave_requests (company_id, employee_id, leave_type, start_date, end_date,
    half_day, days, reason, status, approved_by, approved_at, reject_reason)
SELECT e.company_id, e.id, s.kind, s.day_off, s.day_off,
    s.half, IF(s.half = 0, 1, 0.5), s.reason, s.state,
    IF(s.state IN (2,3), u.id, NULL), IF(s.state IN (2,3), NOW(), NULL),
    IF(s.state = 3, 'Cần bàn giao trước khi nghỉ', NULL)
FROM employees e JOIN users u ON u.company_id = e.company_id
JOIN (
    SELECT 'NV0001' code, 1 kind, @monday + INTERVAL 7 DAY day_off, 0 half, 'Về quê' reason, 1 state
    UNION ALL SELECT 'NV0002', 2, @monday - INTERVAL 7 DAY, 1, 'Khám bệnh', 2
    UNION ALL SELECT 'NV0003', 3, @monday - INTERVAL 7 DAY, 0, 'Việc gia đình', 2
    UNION ALL SELECT 'NV0004', 4, @monday + INTERVAL 7 DAY, 2, 'Việc riêng', 3
    UNION ALL SELECT 'NV0005', 1, @monday + INTERVAL 7 DAY, 0, 'Đổi lịch đi lại', 4
) s ON s.code = e.code;
