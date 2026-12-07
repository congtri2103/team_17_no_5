-- CHỈ là fixture kiểm thử C, không thay phần SQL thật của Mạnh/A.
CREATE TABLE users (
 id INT UNSIGNED PRIMARY KEY, company_id INT UNSIGNED NOT NULL,
 UNIQUE KEY uq_company_user(company_id,id),
 FOREIGN KEY(company_id) REFERENCES companies(id)
) ENGINE=InnoDB;
