<?php
declare(strict_types=1);

function return_trips_ensure_schema():void {
    static $ready=false;
    if($ready)return;
    db()->exec("CREATE TABLE IF NOT EXISTS mg_employee_return_trips (
      id INT UNSIGNED NOT NULL AUTO_INCREMENT,
      employee_id INT UNSIGNED NOT NULL,
      company_id INT UNSIGNED NOT NULL,
      employee_name VARCHAR(200) NOT NULL,
      company_name VARCHAR(200) NOT NULL,
      departure_date DATE NOT NULL,
      departure_airport VARCHAR(24) NOT NULL,
      return_date DATE NULL,
      return_airport VARCHAR(24) NULL,
      purpose VARCHAR(32) NOT NULL,
      purpose_other VARCHAR(300) NULL,
      ticket_booked TINYINT(1) NOT NULL DEFAULT 0,
      note TEXT NULL,
      created_by INT UNSIGNED NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      KEY idx_employee_return_trip_employee (employee_id),
      KEY idx_employee_return_trip_company (company_id),
      KEY idx_employee_return_trip_departure (departure_date),
      KEY idx_employee_return_trip_employee_date (employee_id, departure_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready=true;
}
