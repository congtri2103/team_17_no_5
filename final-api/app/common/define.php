<?php
declare(strict_types=1);

// Danh mục mã cố định theo đặc tả HRM (mục "Danh mục" và màn No9). DB chỉ lưu mã số;
// tên hiển thị chỉ nằm ở đây để PHP và Vue dùng chung một nguồn. Kỹ năng nằm trong bảng skills.
const JOB_TITLES = [
    1 => 'Developer', 2 => 'Tester / QA', 3 => 'BA', 4 => 'PM', 5 => 'Designer',
    6 => 'DevOps', 7 => 'HR', 8 => 'Kế toán', 9 => 'Khác',
];
const LEVELS = [
    1 => 'Intern', 2 => 'Fresher', 3 => 'Junior', 4 => 'Middle', 5 => 'Senior', 6 => 'Lead', 7 => 'Manager',
];
const CONTRACT_TYPES = [1 => 'Thử việc', 2 => 'Chính thức', 3 => 'Part-time', 4 => 'Freelance'];
const EMPLOYEE_STATUSES = [1 => 'Đang làm', 2 => 'Đã nghỉ việc'];

/** Tên hiển thị của một mã; mã không có trong danh mục trả về "—" thay vì làm hỏng trang. */
function catalog_label(array $catalog, mixed $code): string
{
    return is_int($code) && isset($catalog[$code]) ? $catalog[$code] : '—';
}

const LEAVE_TYPES = [1 => 'Phép năm', 2 => 'Nghỉ ốm', 3 => 'Nghỉ không lương', 4 => 'Việc riêng có lương'];
const LEAVE_STATUSES = [1 => 'Chờ duyệt', 2 => 'Đã duyệt', 3 => 'Từ chối', 4 => 'Đã hủy'];
const LEAVE_SESSIONS = [0 => 'Cả ngày', 1 => 'Buổi sáng', 2 => 'Buổi chiều'];
