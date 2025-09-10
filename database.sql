-- ฐานข้อมูลระบบจัดการทรัพสินไอที
CREATE DATABASE IF NOT EXISTS it_asset_management;
USE it_asset_management;

-- ตารางประเภททรัพสิน
CREATE TABLE asset_types (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ตารางตู้จัดเก็บ
CREATE TABLE storage_cabinets (
    id INT PRIMARY KEY AUTO_INCREMENT,
    cabinet_code VARCHAR(20) NOT NULL UNIQUE,
    cabinet_name VARCHAR(100) NOT NULL,
    location VARCHAR(255),
    total_slots INT DEFAULT 0,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ตารางช่องจัดเก็บ
CREATE TABLE storage_slots (
    id INT PRIMARY KEY AUTO_INCREMENT,
    cabinet_id INT,
    slot_number VARCHAR(10) NOT NULL,
    slot_name VARCHAR(100),
    is_occupied BOOLEAN DEFAULT FALSE,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (cabinet_id) REFERENCES storage_cabinets(id) ON DELETE CASCADE,
    UNIQUE KEY unique_slot (cabinet_id, slot_number)
);

-- ตารางแผนก
CREATE TABLE departments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    dept_code VARCHAR(10) NOT NULL UNIQUE,
    dept_name VARCHAR(100) NOT NULL,
    manager VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ตารางทรัพสิน
CREATE TABLE assets (
    id INT PRIMARY KEY AUTO_INCREMENT,
    asset_code VARCHAR(50) NOT NULL UNIQUE,
    asset_name VARCHAR(255) NOT NULL,
    asset_type_id INT,
    brand VARCHAR(100),
    model VARCHAR(100),
    serial_number VARCHAR(100),
    purchase_date DATE,
    purchase_price DECIMAL(10,2),
    warranty_end_date DATE,
    status ENUM('available', 'ready', 'in_use', 'maintenance', 'disposed') DEFAULT 'available',
    current_location_cabinet_id INT,
    current_location_slot_id INT,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (asset_type_id) REFERENCES asset_types(id),
    FOREIGN KEY (current_location_cabinet_id) REFERENCES storage_cabinets(id),
    FOREIGN KEY (current_location_slot_id) REFERENCES storage_slots(id)
);

-- ตารางการเบิก-คืนทรัพสิน
CREATE TABLE asset_transactions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    asset_id INT NOT NULL,
    transaction_type ENUM('checkout', 'checkin') NOT NULL,
    employee_name VARCHAR(100),
    employee_id VARCHAR(20),
    department_id INT,
    purpose TEXT,
    checkout_date DATE,
    expected_return_date DATE,
    actual_return_date DATE,
    checkout_condition TEXT,
    return_condition TEXT,
    notes TEXT,
    created_by VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (asset_id) REFERENCES assets(id),
    FOREIGN KEY (department_id) REFERENCES departments(id)
);

-- ตารางผู้ใช้งานระบบ
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100),
    role ENUM('admin', 'staff', 'viewer') DEFAULT 'staff',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ข้อมูลเริ่มต้น
INSERT INTO asset_types (name, description) VALUES
('คอมพิวเตอร์', 'เครื่องคอมพิวเตอร์ตั้งโต๊ะ'),
('โน๊ตบุ๊ค', 'คอมพิวเตอร์พกพา'),
('จอภาพ', 'จอแสดงผลคอมพิวเตอร์'),
('เครื่องพิมพ์', 'เครื่องพิมพ์และอุปกรณ์พิมพ์'),
('เน็ตเวิร์ค', 'อุปกรณ์เครือข่าย Router, Switch'),
('อุปกรณ์เสียง', 'ลำโพง, หูฟัง, ไมโครโฟน'),
('อุปกรณ์อื่นๆ', 'อุปกรณ์ไอทีอื่นๆ');

INSERT INTO departments (dept_code, dept_name, manager) VALUES
('IT', 'แผนกเทคโนโลยีสารสนเทศ', 'ผู้จัดการไอที'),
('ACC', 'แผนกบัญชี', 'ผู้จัดการบัญชี'),
('HR', 'แผนกทรัพยากรบุคคล', 'ผู้จัดการทรัพยากรบุคคล'),
('MKT', 'แผนกการตลาด', 'ผู้จัดการการตลาด'),
('SALE', 'แผนกขาย', 'ผู้จัดการขาย');

INSERT INTO storage_cabinets (cabinet_code, cabinet_name, location, total_slots, description) VALUES
('CAB001', 'ตู้เก็บอุปกรณ์ไอที 1', 'ห้องคลังอุปกรณ์ ชั้น 1', 20, 'ตู้เก็บอุปกรณ์ไอทีหลัก'),
('CAB002', 'ตู้เก็บอุปกรณ์ไอที 2', 'ห้องคลังอุปกรณ์ ชั้น 1', 15, 'ตู้เก็บอุปกรณ์สำรอง'),
('CAB003', 'ตู้เก็บโน๊ตบุ๊ค', 'ห้องคลังอุปกรณ์ ชั้น 2', 10, 'ตู้เก็บโน๊ตบุ๊คและอุปกรณ์พกพา');

-- สร้างช่องในตู้ CAB001 (20 ช่อง)
INSERT INTO storage_slots (cabinet_id, slot_number, slot_name) 
SELECT 1, CONCAT('A', LPAD(n, 2, '0')), CONCAT('ช่อง A', LPAD(n, 2, '0'))
FROM (
    SELECT 1 as n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION 
    SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9 UNION SELECT 10 UNION
    SELECT 11 UNION SELECT 12 UNION SELECT 13 UNION SELECT 14 UNION SELECT 15 UNION
    SELECT 16 UNION SELECT 17 UNION SELECT 18 UNION SELECT 19 UNION SELECT 20
) numbers;

-- สร้างช่องในตู้ CAB002 (15 ช่อง)
INSERT INTO storage_slots (cabinet_id, slot_number, slot_name) 
SELECT 2, CONCAT('B', LPAD(n, 2, '0')), CONCAT('ช่อง B', LPAD(n, 2, '0'))
FROM (
    SELECT 1 as n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION 
    SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9 UNION SELECT 10 UNION
    SELECT 11 UNION SELECT 12 UNION SELECT 13 UNION SELECT 14 UNION SELECT 15
) numbers;

-- สร้างช่องในตู้ CAB003 (10 ช่อง)
INSERT INTO storage_slots (cabinet_id, slot_number, slot_name) 
SELECT 3, CONCAT('C', LPAD(n, 2, '0')), CONCAT('ช่อง C', LPAD(n, 2, '0'))
FROM (
    SELECT 1 as n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION 
    SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9 UNION SELECT 10
) numbers;

-- สร้างผู้ใช้งานเริ่มต้น (รหัสผ่าน: admin123)
INSERT INTO users (username, password, full_name, email, role) VALUES
('admin', '$2y$10$9O8N7X5K6L2M3Q4R5S6T7U.fE8wPxZqLkNmJhGvCdBf1AeXyWz098', 'ผู้ดูแลระบบ', 'admin@company.com', 'admin');
