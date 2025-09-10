<?php
require_once 'config.php';
checkLogin();

$database = new Database();
$db = $database->getConnection();

$message = '';
$error = '';
$import_results = [];

// ดึงข้อมูลประเภททรัพสิน
$stmt = $db->query("SELECT * FROM asset_types ORDER BY name");
$asset_types = $stmt->fetchAll();

// ดึงข้อมูลตู้จัดเก็บ
$stmt = $db->query("SELECT * FROM storage_cabinets ORDER BY cabinet_name");
$storage_cabinets = $stmt->fetchAll();

// จัดการการอัพโหลดไฟล์
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['excel_file'])) {
    $upload_dir = 'uploads/';
    
    // สร้างโฟลเดอร์ uploads หากไม่มี
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $file = $_FILES['excel_file'];
    $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    // ตรวจสอบไฟล์
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'เกิดข้อผิดพลาดในการอัพโหลดไฟล์';
    } elseif (!in_array($file_ext, ['xlsx', 'xls', 'csv'])) {
        $error = 'รองรับเฉพาะไฟล์ .xlsx, .xls, .csv เท่านั้น';
    } elseif ($file['size'] > 5 * 1024 * 1024) { // 5MB
        $error = 'ไฟล์มีขนาดใหญ่เกิน 5MB';
    } else {
        $upload_file = $upload_dir . uniqid() . '.' . $file_ext;
        
        if (move_uploaded_file($file['tmp_name'], $upload_file)) {
            // ประมวลผลไฟล์
            $import_results = processExcelFile($upload_file, $db);
            
            // ลบไฟล์หลังประมวลผล
            unlink($upload_file);
            
            if (isset($import_results['error'])) {
                $error = $import_results['error'];
            } else {
                $message = "นำเข้าข้อมูลสำเร็จ: {$import_results['success']} รายการ";
                if ($import_results['failed'] > 0) {
                    $message .= ", ล้มเหลว: {$import_results['failed']} รายการ";
                }
            }
        } else {
            $error = 'ไม่สามารถบันทึกไฟล์ได้';
        }
    }
}

function processExcelFile($file_path, $db) {
    $file_ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
    
    try {
        if ($file_ext === 'csv') {
            return processCSVFile($file_path, $db);
        } else {
            // สำหรับ .xlsx, .xls ต้องใช้ PhpSpreadsheet
            // หากไม่มีไลบรารี จะใช้วิธีอื่น
            return processSimpleExcelFile($file_path, $db);
        }
    } catch (Exception $e) {
        return ['error' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()];
    }
}

function processCSVFile($file_path, $db) {
    $success = 0;
    $failed = 0;
    $errors = [];
    
    if (($handle = fopen($file_path, "r")) !== FALSE) {
        $header = fgetcsv($handle); // อ่านแถวหัวตาราง
        
        // ตรวจสอบหัวตาราง
        $expected_headers = ['asset_code', 'asset_name', 'asset_type', 'brand', 'model', 'serial_number', 'purchase_date', 'purchase_price'];
        
        $row_number = 2; // เริ่มจากแถวที่ 2
        
        while (($data = fgetcsv($handle)) !== FALSE) {
            try {
                if (count($data) < 3) {
                    $failed++;
                    $errors[] = "แถว $row_number: ข้อมูลไม่ครบ";
                    $row_number++;
                    continue;
                }
                
                // แมปข้อมูล
                $asset_data = [
                    'asset_code' => trim($data[0] ?? ''),
                    'asset_name' => trim($data[1] ?? ''),
                    'asset_type' => trim($data[2] ?? ''),
                    'brand' => trim($data[3] ?? ''),
                    'model' => trim($data[4] ?? ''),
                    'serial_number' => trim($data[5] ?? ''),
                    'purchase_date' => trim($data[6] ?? ''),
                    'purchase_price' => trim($data[7] ?? ''),
                    'description' => trim($data[8] ?? '')
                ];
                
                // ตรวจสอบข้อมูลจำเป็น
                if (empty($asset_data['asset_code']) || empty($asset_data['asset_name'])) {
                    $failed++;
                    $errors[] = "แถว $row_number: รหัสทรัพสินและชื่อทรัพสินจำเป็น";
                    $row_number++;
                    continue;
                }
                
                // ตรวจสอบรหัสทรัพสินซ้ำ
                $stmt = $db->prepare("SELECT COUNT(*) FROM assets WHERE asset_code = ?");
                $stmt->execute([$asset_data['asset_code']]);
                if ($stmt->fetchColumn() > 0) {
                    $failed++;
                    $errors[] = "แถว $row_number: รหัสทรัพสิน {$asset_data['asset_code']} มีอยู่แล้ว";
                    $row_number++;
                    continue;
                }
                
                // หาประเภททรัพสิน
                $asset_type_id = null;
                if (!empty($asset_data['asset_type'])) {
                    $stmt = $db->prepare("SELECT id FROM asset_types WHERE name LIKE ?");
                    $stmt->execute(['%' . $asset_data['asset_type'] . '%']);
                    $type = $stmt->fetch();
                    if ($type) {
                        $asset_type_id = $type['id'];
                    } else {
                        // สร้างประเภทใหม่
                        $stmt = $db->prepare("INSERT INTO asset_types (name) VALUES (?)");
                        $stmt->execute([$asset_data['asset_type']]);
                        $asset_type_id = $db->lastInsertId();
                    }
                }
                
                // จัดการวันที่
                $purchase_date = null;
                if (!empty($asset_data['purchase_date'])) {
                    $date = DateTime::createFromFormat('d/m/Y', $asset_data['purchase_date']);
                    if (!$date) {
                        $date = DateTime::createFromFormat('Y-m-d', $asset_data['purchase_date']);
                    }
                    if ($date) {
                        $purchase_date = $date->format('Y-m-d');
                    }
                }
                
                // จัดการราคา
                $purchase_price = null;
                if (!empty($asset_data['purchase_price'])) {
                    $price = str_replace(',', '', $asset_data['purchase_price']);
                    if (is_numeric($price)) {
                        $purchase_price = $price;
                    }
                }
                
                // บันทึกข้อมูล
                $stmt = $db->prepare("
                    INSERT INTO assets (asset_code, asset_name, asset_type_id, brand, model, serial_number, 
                                      purchase_date, purchase_price, status, description)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'available', ?)
                ");
                
                $result = $stmt->execute([
                    $asset_data['asset_code'],
                    $asset_data['asset_name'],
                    $asset_type_id,
                    $asset_data['brand'],
                    $asset_data['model'],
                    $asset_data['serial_number'],
                    $purchase_date,
                    $purchase_price,
                    $asset_data['description']
                ]);
                
                if ($result) {
                    $success++;
                } else {
                    $failed++;
                    $errors[] = "แถว $row_number: ไม่สามารถบันทึกข้อมูลได้";
                }
                
            } catch (Exception $e) {
                $failed++;
                $errors[] = "แถว $row_number: " . $e->getMessage();
            }
            
            $row_number++;
        }
        
        fclose($handle);
    }
    
    return [
        'success' => $success,
        'failed' => $failed,
        'errors' => $errors
    ];
}

function processSimpleExcelFile($file_path, $db) {
    // สำหรับไฟล์ Excel แบบง่าย (ต้องแปลงเป็น CSV ก่อน)
    return ['error' => 'กรุณาแปลงไฟล์ Excel เป็น CSV ก่อนนำเข้า หรือติดตั้ง PhpSpreadsheet library'];
}

$page_title = 'นำเข้าข้อมูลจาก Excel';
ob_start();
?>

<div class="space-y-6">
    <!-- ส่วนหัว -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">นำเข้าข้อมูลทรัพสินจาก Excel</h1>
                <p class="text-gray-600">อัพโหลดไฟล์ Excel หรือ CSV เพื่อนำเข้าข้อมูลทรัพสินจำนวนมาก</p>
            </div>
            <a href="assets.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-md font-medium transition duration-150">
                <i class="fas fa-arrow-left mr-2"></i>กลับ
            </a>
        </div>
    </div>

    <!-- แสดงข้อความ -->
    <?php if ($message): ?>
    <div class="bg-green-50 border border-green-200 rounded-md p-4 alert-auto-hide">
        <div class="flex">
            <div class="flex-shrink-0">
                <i class="fas fa-check-circle text-green-400"></i>
            </div>
            <div class="ml-3">
                <p class="text-sm text-green-800"><?php echo $message; ?></p>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="bg-red-50 border border-red-200 rounded-md p-4">
        <div class="flex">
            <div class="flex-shrink-0">
                <i class="fas fa-exclamation-circle text-red-400"></i>
            </div>
            <div class="ml-3">
                <p class="text-sm text-red-800"><?php echo $error; ?></p>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- คำแนะนำการใช้งาน -->
    <div class="bg-blue-50 border border-blue-200 rounded-md p-6">
        <h3 class="text-lg font-medium text-blue-900 mb-4">
            <i class="fas fa-info-circle mr-2"></i>คำแนะนำการใช้งาน
        </h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <h4 class="font-medium text-blue-800 mb-2">รูปแบบไฟล์ที่รองรับ:</h4>
                <ul class="text-sm text-blue-700 space-y-1">
                    <li>• ไฟล์ CSV (.csv)</li>
                    <li>• ไฟล์ Excel (.xlsx, .xls)</li>
                    <li>• ขนาดไฟล์สูงสุด 5MB</li>
                </ul>
            </div>
            <div>
                <h4 class="font-medium text-blue-800 mb-2">รูปแบบข้อมูลในไฟล์:</h4>
                <ul class="text-sm text-blue-700 space-y-1">
                    <li>• คอลัมน์ 1: รหัสทรัพสิน (จำเป็น)</li>
                    <li>• คอลัมน์ 2: ชื่อทรัพสิน (จำเป็น)</li>
                    <li>• คอลัมน์ 3: ประเภททรัพสิน</li>
                    <li>• คอลัมน์ 4: ยี่ห้อ</li>
                    <li>• คอลัมน์ 5: รุ่น</li>
                    <li>• คอลัมน์ 6: Serial Number</li>
                    <li>• คอลัมน์ 7: วันที่ซื้อ (dd/mm/yyyy)</li>
                    <li>• คอลัมน์ 8: ราคาซื้อ</li>
                    <li>• คอลัมน์ 9: หมายเหตุ</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- ดาวน์โหลดตัวอย่าง -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <h3 class="text-lg font-medium text-gray-900 mb-4">ดาวน์โหลดไฟล์ตัวอย่าง</h3>
        <div class="flex space-x-4">
            <a href="download_template.php?type=csv" class="inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white rounded-md transition duration-150">
                <i class="fas fa-file-csv mr-2"></i>ดาวน์โหลด CSV Template
            </a>
            <a href="download_template.php?type=excel" class="inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-md transition duration-150">
                <i class="fas fa-file-excel mr-2"></i>ดาวน์โหลด Excel Template
            </a>
        </div>
    </div>

    <!-- ฟอร์มอัพโหลด -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <h3 class="text-lg font-medium text-gray-900 mb-4">อัพโหลดไฟล์</h3>
        
        <form method="POST" enctype="multipart/form-data" class="space-y-6">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">เลือกไฟล์ Excel หรือ CSV</label>
                <div class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-gray-300 border-dashed rounded-md hover:border-gray-400 transition duration-150">
                    <div class="space-y-1 text-center">
                        <svg class="mx-auto h-12 w-12 text-gray-400" stroke="currentColor" fill="none" viewBox="0 0 48 48">
                            <path d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <div class="flex text-sm text-gray-600">
                            <label for="excel_file" class="relative cursor-pointer bg-white rounded-md font-medium text-indigo-600 hover:text-indigo-500 focus-within:outline-none focus-within:ring-2 focus-within:ring-offset-2 focus-within:ring-indigo-500">
                                <span>อัพโหลดไฟล์</span>
                                <input id="excel_file" name="excel_file" type="file" accept=".csv,.xlsx,.xls" required class="sr-only">
                            </label>
                            <p class="pl-1">หรือลากวางไฟล์ที่นี่</p>
                        </div>
                        <p class="text-xs text-gray-500">CSV, XLSX, XLS สูงสุด 5MB</p>
                    </div>
                </div>
            </div>

            <div class="flex justify-end space-x-4">
                <button type="button" onclick="history.back()" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50 transition duration-150">
                    ยกเลิก
                </button>
                <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-md transition duration-150">
                    <i class="fas fa-upload mr-2"></i>นำเข้าข้อมูล
                </button>
            </div>
        </form>
    </div>

    <!-- แสดงผลลัพธ์การนำเข้า -->
    <?php if (!empty($import_results) && !isset($import_results['error'])): ?>
    <div class="bg-white rounded-lg shadow-sm p-6">
        <h3 class="text-lg font-medium text-gray-900 mb-4">ผลลัพธ์การนำเข้า</h3>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div class="bg-green-50 p-4 rounded-lg">
                <div class="flex items-center">
                    <i class="fas fa-check-circle text-green-500 text-xl mr-3"></i>
                    <div>
                        <p class="text-sm font-medium text-green-800">นำเข้าสำเร็จ</p>
                        <p class="text-2xl font-bold text-green-900"><?php echo $import_results['success']; ?> รายการ</p>
                    </div>
                </div>
            </div>
            
            <?php if ($import_results['failed'] > 0): ?>
            <div class="bg-red-50 p-4 rounded-lg">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle text-red-500 text-xl mr-3"></i>
                    <div>
                        <p class="text-sm font-medium text-red-800">นำเข้าล้มเหลว</p>
                        <p class="text-2xl font-bold text-red-900"><?php echo $import_results['failed']; ?> รายการ</p>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($import_results['errors'])): ?>
        <div class="bg-yellow-50 border border-yellow-200 rounded-md p-4">
            <h4 class="text-sm font-medium text-yellow-800 mb-2">รายละเอียดข้อผิดพลาด:</h4>
            <div class="max-h-40 overflow-y-auto">
                <ul class="text-sm text-yellow-700 space-y-1">
                    <?php foreach (array_slice($import_results['errors'], 0, 20) as $error): ?>
                    <li>• <?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                    <?php if (count($import_results['errors']) > 20): ?>
                    <li>... และอีก <?php echo count($import_results['errors']) - 20; ?> ข้อผิดพลาด</li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<script>
// ปรับปรุงการแสดงชื่อไฟล์เมื่อเลือก
document.getElementById('excel_file').addEventListener('change', function(e) {
    const fileName = e.target.files[0]?.name;
    if (fileName) {
        const label = e.target.previousElementSibling;
        label.textContent = fileName;
    }
});

// Drag and drop functionality
const dropZone = document.querySelector('.border-dashed');
const fileInput = document.getElementById('excel_file');

['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
    dropZone.addEventListener(eventName, preventDefaults, false);
});

function preventDefaults(e) {
    e.preventDefault();
    e.stopPropagation();
}

['dragenter', 'dragover'].forEach(eventName => {
    dropZone.addEventListener(eventName, highlight, false);
});

['dragleave', 'drop'].forEach(eventName => {
    dropZone.addEventListener(eventName, unhighlight, false);
});

function highlight(e) {
    dropZone.classList.add('border-indigo-500', 'bg-indigo-50');
}

function unhighlight(e) {
    dropZone.classList.remove('border-indigo-500', 'bg-indigo-50');
}

dropZone.addEventListener('drop', handleDrop, false);

function handleDrop(e) {
    const dt = e.dataTransfer;
    const files = dt.files;
    
    if (files.length > 0) {
        fileInput.files = files;
        const fileName = files[0].name;
        const label = fileInput.previousElementSibling;
        label.textContent = fileName;
    }
}
</script>

<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
