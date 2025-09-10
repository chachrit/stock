-- อัพเดตฐานข้อมูลสำหรับเพิ่มสถานะ "ready" (พร้อมใช้งาน)
-- ไฟล์นี้จะเพิ่มสถานะใหม่โดยไม่ทำให้ข้อมูลเดิมหาย

USE it_asset_management;

-- เพิ่มสถานะ "ready" ในตาราง assets
ALTER TABLE assets 
MODIFY COLUMN status ENUM('available', 'ready', 'in_use', 'maintenance', 'disposed') DEFAULT 'available';

-- แสดงผลลัพธ์
SELECT 'สถานะใหม่ถูกเพิ่มเรียบร้อยแล้ว - ข้อมูลเดิมไม่หาย' AS result;

-- ตรวจสอบข้อมูลในตาราง assets
SELECT 
    COUNT(*) as total_assets,
    COUNT(CASE WHEN status = 'available' THEN 1 END) as available_count,
    COUNT(CASE WHEN status = 'ready' THEN 1 END) as ready_count,
    COUNT(CASE WHEN status = 'in_use' THEN 1 END) as in_use_count,
    COUNT(CASE WHEN status = 'maintenance' THEN 1 END) as maintenance_count,
    COUNT(CASE WHEN status = 'disposed' THEN 1 END) as disposed_count
FROM assets;
