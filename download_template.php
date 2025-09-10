<?php
require_once 'config.php';
checkLogin();

$type = $_GET['type'] ?? 'csv';

if ($type === 'csv') {
    // สร้างไฟล์ CSV Template
    $filename = 'asset_template_' . date('Y-m-d') . '.csv';
    
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Expires: 0');
    
    // เพิ่ม BOM สำหรับ UTF-8
    echo "\xEF\xBB\xBF";
    
    $output = fopen('php://output', 'w');
    
    // หัวตาราง
    $headers = [
        'รหัสทรัพสิน*',
        'ชื่อทรัพสิน*',
        'ประเภท',
        'ยี่ห้อ',
        'รุ่น',
        'Serial Number',
        'วันที่ซื้อ (dd/mm/yyyy)',
        'ราคาซื้อ',
        'หมายเหตุ'
    ];
    
    fputcsv($output, $headers);
    
    // ข้อมูลตัวอย่าง
    $sample_data = [
        ['COMP001', 'คอมพิวเตอร์ตั้งโต๊ะ', 'คอมพิวเตอร์', 'ASUS', 'VivoPC', 'ABC123456', '15/01/2024', '25000', 'คอมพิวเตอร์สำหรับงานทั่วไป'],
        ['LAPTOP001', 'โน๊ตบุ๊คสำนักงาน', 'โน๊ตบุ๊ค', 'Lenovo', 'ThinkPad E14', 'DEF789012', '20/02/2024', '35000', 'โน๊ตบุ๊คสำหรับเดินทาง'],
        ['PRINTER001', 'เครื่องพิมพ์เลเซอร์', 'เครื่องพิมพ์', 'HP', 'LaserJet Pro', 'GHI345678', '10/03/2024', '8500', 'เครื่องพิมพ์ขาวดำ'],
        ['MONITOR001', 'จอภาพ LED 24 นิ้ว', 'จอภาพ', 'Samsung', 'F24T450FQE', 'JKL901234', '25/03/2024', '4500', 'จอภาพสำหรับงานออฟฟิศ'],
        ['ROUTER001', 'เราเตอร์ Wi-Fi', 'เน็ตเวิร์ค', 'TP-Link', 'Archer AX73', 'MNO567890', '05/04/2024', '3200', 'เราเตอร์สำหรับอินเทอร์เน็ต']
    ];
    
    foreach ($sample_data as $row) {
        fputcsv($output, $row);
    }
    
    fclose($output);
    exit;
    
} elseif ($type === 'excel') {
    // สร้างไฟล์ Excel แบบง่าย (HTML Table)
    $filename = 'asset_template_' . date('Y-m-d') . '.xls';
    
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Expires: 0');
    
    echo "\xEF\xBB\xBF"; // BOM for UTF-8
    
    ?>
    <html>
    <head>
        <meta charset="UTF-8">
        <style>
            table { border-collapse: collapse; }
            th, td { border: 1px solid #000; padding: 5px; }
            th { background-color: #f0f0f0; font-weight: bold; }
            .required { color: red; }
        </style>
    </head>
    <body>
        <table>
            <tr>
                <th>รหัสทรัพสิน<span class="required">*</span></th>
                <th>ชื่อทรัพสิน<span class="required">*</span></th>
                <th>ประเภท</th>
                <th>ยี่ห้อ</th>
                <th>รุ่น</th>
                <th>Serial Number</th>
                <th>วันที่ซื้อ (dd/mm/yyyy)</th>
                <th>ราคาซื้อ</th>
                <th>หมายเหตุ</th>
            </tr>
            <tr>
                <td>COMP001</td>
                <td>คอมพิวเตอร์ตั้งโต๊ะ</td>
                <td>คอมพิวเตอร์</td>
                <td>ASUS</td>
                <td>VivoPC</td>
                <td>ABC123456</td>
                <td>15/01/2024</td>
                <td>25000</td>
                <td>คอมพิวเตอร์สำหรับงานทั่วไป</td>
            </tr>
            <tr>
                <td>LAPTOP001</td>
                <td>โน๊ตบุ๊คสำนักงาน</td>
                <td>โน๊ตบุ๊ค</td>
                <td>Lenovo</td>
                <td>ThinkPad E14</td>
                <td>DEF789012</td>
                <td>20/02/2024</td>
                <td>35000</td>
                <td>โน๊ตบุ๊คสำหรับเดินทาง</td>
            </tr>
            <tr>
                <td>PRINTER001</td>
                <td>เครื่องพิมพ์เลเซอร์</td>
                <td>เครื่องพิมพ์</td>
                <td>HP</td>
                <td>LaserJet Pro</td>
                <td>GHI345678</td>
                <td>10/03/2024</td>
                <td>8500</td>
                <td>เครื่องพิมพ์ขาวดำ</td>
            </tr>
            <tr>
                <td>MONITOR001</td>
                <td>จอภาพ LED 24 นิ้ว</td>
                <td>จอภาพ</td>
                <td>Samsung</td>
                <td>F24T450FQE</td>
                <td>JKL901234</td>
                <td>25/03/2024</td>
                <td>4500</td>
                <td>จอภาพสำหรับงานออฟฟิศ</td>
            </tr>
            <tr>
                <td>ROUTER001</td>
                <td>เราเตอร์ Wi-Fi</td>
                <td>เน็ตเวิร์ค</td>
                <td>TP-Link</td>
                <td>Archer AX73</td>
                <td>MNO567890</td>
                <td>05/04/2024</td>
                <td>3200</td>
                <td>เราเตอร์สำหรับอินเทอร์เน็ต</td>
            </tr>
        </table>
        
        <h3>คำแนะนำ:</h3>
        <ul>
            <li>ฟิลด์ที่มีเครื่องหมาย * เป็นฟิลด์ที่จำเป็นต้องกรอก</li>
            <li>รูปแบบวันที่: dd/mm/yyyy (เช่น 15/01/2024)</li>
            <li>ราคาไม่ต้องใส่เครื่องหมายจุลภาค</li>
            <li>ถ้าประเภททรัพสินยังไม่มีในระบบ จะสร้างให้อัตโนมัติ</li>
            <li>รหัสทรัพสินต้องไม่ซ้ำกับที่มีอยู่ในระบบ</li>
        </ul>
    </body>
    </html>
    <?php
    exit;
}

// หากไม่ใช่ type ที่รองรับ
header('Location: import_excel.php');
exit;
?>
