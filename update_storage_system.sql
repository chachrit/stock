-- ปรับปรุงระบบตู้เก็บให้ไม่แยกช่อง
-- ไฟล์นี้จะอัปเดตโครงสร้างฐานข้อมูลโดยไม่ทำให้ข้อมูลหาย

USE it_asset_management;

-- ขั้นตอนที่ 1: สำรองข้อมูลตำแหน่งปัจจุบันในตาราง assets
-- โดยนำข้อมูล cabinet_name มาใส่ในฟิลด์ใหม่ชั่วคราว
ALTER TABLE assets ADD COLUMN temp_location VARCHAR(255);

UPDATE assets a 
SET temp_location = (
    SELECT sc.cabinet_name 
    FROM storage_cabinets sc 
    WHERE sc.id = a.current_location_cabinet_id
)
WHERE a.current_location_cabinet_id IS NOT NULL;

-- ขั้นตอนที่ 2: ลบการอ้างอิงถึง storage_slots
ALTER TABLE assets DROP FOREIGN KEY assets_ibfk_3;
ALTER TABLE assets DROP COLUMN current_location_slot_id;

-- ขั้นตอนที่ 3: ลบตาราง storage_slots ทั้งหมด
DROP TABLE IF EXISTS storage_slots;

-- ขั้นตอนที่ 4: ปรับปรุงตาราง storage_cabinets
-- ลบฟิลด์ total_slots ที่ไม่ใช้แล้ว
ALTER TABLE storage_cabinets DROP COLUMN total_slots;

-- ขั้นตอนที่ 5: เพิ่มฟิลด์ข้อมูลเพิ่มเติมสำหรับตู้เก็บ
ALTER TABLE storage_cabinets ADD COLUMN capacity INT DEFAULT 0 COMMENT 'ความจุสูงสุด (จำนวนชิ้น)';
ALTER TABLE storage_cabinets ADD COLUMN current_count INT DEFAULT 0 COMMENT 'จำนวนที่ใช้งานอยู่';

-- ขั้นตอนที่ 6: อัปเดตจำนวนทรัพสินในแต่ละตู้
UPDATE storage_cabinets sc
SET current_count = (
    SELECT COUNT(*)
    FROM assets a
    WHERE a.current_location_cabinet_id = sc.id
);

-- ขั้นตอนที่ 7: ลบฟิลด์ชั่วคราว
ALTER TABLE assets DROP COLUMN temp_location;

-- แสดงผลลัพธ์
SELECT 'ปรับปรุงระบบตู้เก็บเสร็จสิ้น - ไม่แยกช่องแล้ว' AS result;

-- ตรวจสอบข้อมูลหลังปรับปรุง
SELECT 
    sc.cabinet_name,
    sc.location,
    sc.current_count,
    sc.capacity,
    COUNT(a.id) as actual_assets
FROM storage_cabinets sc
LEFT JOIN assets a ON sc.id = a.current_location_cabinet_id
GROUP BY sc.id, sc.cabinet_name, sc.location, sc.current_count, sc.capacity
ORDER BY sc.cabinet_name;
