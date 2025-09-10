# การติดตั้ง PhpSpreadsheet สำหรับการจัดการไฟล์ Excel

## วิธีที่ 1: ใช้ Composer (แนะนำ)

หากมี Composer ติดตั้งอยู่แล้ว:

```bash
composer require phpoffice/phpspreadsheet
```

## วิธีที่ 2: ดาวน์โหลดและติดตั้งด้วยตนเอง

1. ดาวน์โหลด PhpSpreadsheet จาก: https://github.com/PHPOffice/PhpSpreadsheet/releases
2. แตกไฟล์และคัดลอกโฟลเดอร์ `src` ไปยัง `c:\xampp\htdocs\stock\vendor\phpoffice\phpspreadsheet\src\`
3. สร้างไฟล์ autoloader หรือใช้ require_once

## วิธีที่ 3: ใช้ CDN หรือ Simple Reader (ใช้ได้แล้ว)

ระบบปัจจุบันรองรับไฟล์ CSV และ Excel พื้นฐานโดยไม่ต้องติดตั้งเพิ่ม

## หลังจากติดตั้ง PhpSpreadsheet แล้ว

แก้ไขไฟล์ `import_excel.php` ในฟังก์ชัน `processSimpleExcelFile()`:

```php
function processExcelFile($file_path, $db) {
    require_once 'vendor/autoload.php';
    
    use PhpOffice\PhpSpreadsheet\IOFactory;
    
    try {
        $spreadsheet = IOFactory::load($file_path);
        $worksheet = $spreadsheet->getActiveSheet();
        $rows = $worksheet->toArray();
        
        // ประมวลผลข้อมูล...
        
    } catch (Exception $e) {
        return ['error' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()];
    }
}
```

## การใช้งานปัจจุบัน

ระบบปัจจุบันรองรับ:
- ✅ ไฟล์ CSV (.csv)
- ✅ ไฟล์ Excel แบบง่าย (แปลงเป็น CSV)
- ✅ การดาวน์โหลดเทมเพลต
- ✅ การตรวจสอบข้อมูล
- ✅ รายงานผลการนำเข้า
