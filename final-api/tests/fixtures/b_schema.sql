-- CHỈ là fixture kiểm thử C, không thay phần SQL thật của Hiền/B.
CREATE TABLE companies (
 id INT UNSIGNED PRIMARY KEY, work_start TIME NOT NULL, work_end TIME NOT NULL,
 break_start TIME NULL, break_end TIME NULL, late_grace_minutes INT NOT NULL,
 work_days VARCHAR(20) NOT NULL
) ENGINE=InnoDB;
CREATE TABLE employees (
 id INT UNSIGNED PRIMARY KEY, company_id INT UNSIGNED NOT NULL,
 code VARCHAR(10) NOT NULL, password VARCHAR(255) NULL, status INT NOT NULL,
 join_date DATE NOT NULL, UNIQUE KEY uq_company_employee(company_id,id),
 FOREIGN KEY(company_id) REFERENCES companies(id)
) ENGINE=InnoDB;
