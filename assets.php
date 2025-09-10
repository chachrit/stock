<?php
require_once 'config.php';
checkLogin();

$database = new Database();
$db = $database->getConnection();

$action = $_GET['action'] ?? 'list';
$message = '';
$error = '';

// ดึงข้อมูลประเภททรัพสิน
$stmt = $db->query("SELECT * FROM asset_types ORDER BY name");
$asset_types = $stmt->fetchAll();

// ดึงข้อมูลตู้จัดเก็บ
$stmt = $db->query("SELECT * FROM storage_cabinets ORDER BY cabinet_name");
$storage_cabinets = $stmt->fetchAll();

// จัดการการเพิ่ม/แก้ไขทรัพสิน
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add' || $action === 'edit') {
        $asset_code = sanitize($_POST['asset_code']);
        $asset_name = sanitize($_POST['asset_name']);
        $asset_type_id = $_POST['asset_type_id'];
        $brand = sanitize($_POST['brand']);
        $model = sanitize($_POST['model']);
        $serial_number = sanitize($_POST['serial_number']);
        $purchase_date = $_POST['purchase_date'] ?: null;
        $purchase_price = $_POST['purchase_price'] ?: null;
        $warranty_end_date = $_POST['warranty_end_date'] ?: null;
        $status = $_POST['status'];
        $cabinet_id = $_POST['cabinet_id'] ?: null;
        $slot_id = $_POST['slot_id'] ?: null;
        $description = sanitize($_POST['description']);
        
        try {
            if ($action === 'add') {
                // ตรวจสอบรหัสทรัพสินซ้ำ
                $stmt = $db->prepare("SELECT COUNT(*) FROM assets WHERE asset_code = ?");
                $stmt->execute([$asset_code]);
                if ($stmt->fetchColumn() > 0) {
                    throw new Exception('รหัสทรัพสินนี้มีอยู่แล้ว');
                }
                
                $stmt = $db->prepare("
                    INSERT INTO assets (asset_code, asset_name, asset_type_id, brand, model, serial_number, 
                                      purchase_date, purchase_price, warranty_end_date, status, 
                                      current_location_cabinet_id, current_location_slot_id, description)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$asset_code, $asset_name, $asset_type_id, $brand, $model, $serial_number, 
                               $purchase_date, $purchase_price, $warranty_end_date, $status, 
                               $cabinet_id, $slot_id, $description]);
                
                // อัพเดทสถานะช่องจัดเก็บ
                if ($slot_id && $status === 'available') {
                    $stmt = $db->prepare("UPDATE storage_slots SET is_occupied = 1 WHERE id = ?");
                    $stmt->execute([$slot_id]);
                }
                
                $message = 'เพิ่มทรัพสินสำเร็จ';
                $action = 'list';
            } else {
                $id = $_POST['id'];
                
                // ดึงข้อมูลเดิม
                $stmt = $db->prepare("SELECT current_location_slot_id FROM assets WHERE id = ?");
                $stmt->execute([$id]);
                $old_asset = $stmt->fetch();
                
                $stmt = $db->prepare("
                    UPDATE assets SET asset_code = ?, asset_name = ?, asset_type_id = ?, brand = ?, model = ?, 
                                    serial_number = ?, purchase_date = ?, purchase_price = ?, warranty_end_date = ?, 
                                    status = ?, current_location_cabinet_id = ?, current_location_slot_id = ?, 
                                    description = ?, updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");
                $stmt->execute([$asset_code, $asset_name, $asset_type_id, $brand, $model, $serial_number, 
                               $purchase_date, $purchase_price, $warranty_end_date, $status, 
                               $cabinet_id, $slot_id, $description, $id]);
                
                // อัพเดทสถานะช่องเดิม
                if ($old_asset['current_location_slot_id']) {
                    $stmt = $db->prepare("UPDATE storage_slots SET is_occupied = 0 WHERE id = ?");
                    $stmt->execute([$old_asset['current_location_slot_id']]);
                }
                
                // อัพเดทสถานะช่องใหม่
                if ($slot_id && $status === 'available') {
                    $stmt = $db->prepare("UPDATE storage_slots SET is_occupied = 1 WHERE id = ?");
                    $stmt->execute([$slot_id]);
                }
                
                $message = 'แก้ไขทรัพสินสำเร็จ';
                $action = 'list';
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}

// จัดการการลบ
if ($action === 'delete' && isset($_GET['id'])) {
    try {
        $id = $_GET['id'];
        
        // ดึงข้อมูลทรัพสิน
        $stmt = $db->prepare("SELECT current_location_slot_id FROM assets WHERE id = ?");
        $stmt->execute([$id]);
        $asset = $stmt->fetch();
        
        // ลบทรัพสิน
        $stmt = $db->prepare("DELETE FROM assets WHERE id = ?");
        $stmt->execute([$id]);
        
        // อัพเดทสถานะช่องจัดเก็บ
        if ($asset['current_location_slot_id']) {
            $stmt = $db->prepare("UPDATE storage_slots SET is_occupied = 0 WHERE id = ?");
            $stmt->execute([$asset['current_location_slot_id']]);
        }
        
        $message = 'ลบทรัพสินสำเร็จ';
        $action = 'list';
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// ดึงข้อมูลสำหรับแก้ไข
$edit_asset = null;
if ($action === 'edit' && isset($_GET['id'])) {
    $stmt = $db->prepare("
        SELECT a.*, at.name as type_name, sc.cabinet_name, ss.slot_name
        FROM assets a
        LEFT JOIN asset_types at ON a.asset_type_id = at.id
        LEFT JOIN storage_cabinets sc ON a.current_location_cabinet_id = sc.id
        LEFT JOIN storage_slots ss ON a.current_location_slot_id = ss.id
        WHERE a.id = ?
    ");
    $stmt->execute([$_GET['id']]);
    $edit_asset = $stmt->fetch();
}

// ดึงรายการทรัพสิน
$search = $_GET['search'] ?? '';
$type_filter = $_GET['type'] ?? '';
$status_filter = $_GET['status'] ?? '';

$where_conditions = [];
$params = [];

if ($search) {
    $where_conditions[] = "(a.asset_code LIKE ? OR a.asset_name LIKE ? OR a.serial_number LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($type_filter) {
    $where_conditions[] = "a.asset_type_id = ?";
    $params[] = $type_filter;
}

if ($status_filter) {
    $where_conditions[] = "a.status = ?";
    $params[] = $status_filter;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

$stmt = $db->prepare("
    SELECT a.*, at.name as type_name, sc.cabinet_name, ss.slot_name,
           atr.employee_name as borrower_name
    FROM assets a
    LEFT JOIN asset_types at ON a.asset_type_id = at.id
    LEFT JOIN storage_cabinets sc ON a.current_location_cabinet_id = sc.id
    LEFT JOIN storage_slots ss ON a.current_location_slot_id = ss.id
    LEFT JOIN asset_transactions atr ON a.id = atr.asset_id 
        AND atr.transaction_type = 'checkout' 
        AND atr.actual_return_date IS NULL
    $where_clause
    ORDER BY a.created_at DESC
");
$stmt->execute($params);
$assets = $stmt->fetchAll();

$page_title = 'จัดการทรัพสิน';
ob_start();
?>

<div class="space-y-6">
    <!-- ส่วนหัว -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">จัดการทรัพสิน</h1>
                <p class="text-gray-600">เพิ่ม แก้ไข และจัดการทรัพสินไอที</p>
            </div>
            <?php if ($action === 'list'): ?>
            <div class="flex space-x-3">
                <a href="import_excel.php" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-md font-medium transition duration-150">
                    <i class="fas fa-file-excel mr-2"></i>นำเข้า Excel
                </a>
                <a href="?action=add" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-md font-medium transition duration-150">
                    <i class="fas fa-plus mr-2"></i>เพิ่มทรัพสินใหม่
                </a>
            </div>
            <?php endif; ?>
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

    <?php if ($action === 'list'): ?>
    <!-- ส่วนค้นหาและกรอง -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">ค้นหา</label>
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                       placeholder="รหัส, ชื่อ, หรือ S/N" 
                       class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">ประเภท</label>
                <select name="type" class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">ทั้งหมด</option>
                    <?php foreach ($asset_types as $type): ?>
                    <option value="<?php echo $type['id']; ?>" <?php echo $type_filter == $type['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($type['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">สถานะ</label>
                <select name="status" class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">ทั้งหมด</option>
                    <option value="available" <?php echo $status_filter === 'available' ? 'selected' : ''; ?>>ว่าง</option>
                    <option value="ready" <?php echo $status_filter === 'ready' ? 'selected' : ''; ?>>พร้อมใช้งาน</option>
                    <option value="in_use" <?php echo $status_filter === 'in_use' ? 'selected' : ''; ?>>กำลังใช้งาน</option>
                    <option value="maintenance" <?php echo $status_filter === 'maintenance' ? 'selected' : ''; ?>>ซ่อมบำรุง</option>
                    <option value="disposed" <?php echo $status_filter === 'disposed' ? 'selected' : ''; ?>>จำหน่าย</option>
                </select>
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full bg-gray-800 hover:bg-gray-900 text-white px-4 py-2 rounded-md font-medium transition duration-150">
                    <i class="fas fa-search mr-2"></i>ค้นหา
                </button>
            </div>
        </form>
    </div>

    <!-- ตารางทรัพสิน -->
    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">รหัส/ชื่อ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ประเภท/ยี่ห้อ/รุ่น</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">S/N</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ชื่อผู้เบิก</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ตำแหน่ง</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">สถานะ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">หมายเหตุ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">การจัดการ</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php if (empty($assets)): ?>
                    <tr>
                        <td colspan="8" class="px-6 py-4 text-center text-gray-500">ไม่พบข้อมูลทรัพสิน</td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($assets as $asset): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div>
                                <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($asset['asset_code']); ?></div>
                                <div class="text-sm text-gray-500"><?php echo htmlspecialchars($asset['asset_name']); ?></div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm text-gray-900"><?php echo htmlspecialchars($asset['type_name']); ?></div>
                            <div class="text-sm text-gray-500">
                                <?php 
                                $brand_model = trim($asset['brand'] . ' ' . $asset['model']);
                                echo htmlspecialchars($brand_model ?: '-');
                                ?>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo htmlspecialchars($asset['serial_number']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php if ($asset['borrower_name']): ?>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                    <?php echo htmlspecialchars($asset['borrower_name']); ?>
                                </span>
                            <?php else: ?>
                                <span class="text-gray-400">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <?php if ($asset['cabinet_name']): ?>
                            <div class="text-sm text-gray-900"><?php echo htmlspecialchars($asset['cabinet_name']); ?></div>
                            <div class="text-sm text-gray-500"><?php echo htmlspecialchars($asset['slot_name']); ?></div>
                            <?php else: ?>
                            <span class="text-sm text-gray-500">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <?php
                            $status_colors = [
                                'available' => 'bg-green-100 text-green-800',
                                'ready' => 'bg-blue-100 text-blue-800',
                                'in_use' => 'bg-yellow-100 text-yellow-800',
                                'maintenance' => 'bg-orange-100 text-orange-800',
                                'disposed' => 'bg-red-100 text-red-800'
                            ];
                            $status_labels = [
                                'available' => 'ว่าง',
                                'ready' => 'พร้อมใช้งาน',
                                'in_use' => 'กำลังใช้งาน',
                                'maintenance' => 'ซ่อมบำรุง',
                                'disposed' => 'จำหน่าย'
                            ];
                            
                            $current_status = $asset['status'] ?? 'available';
                            $status_color = $status_colors[$current_status] ?? 'bg-gray-100 text-gray-800';
                            $status_label = $status_labels[$current_status] ?? 'ไม่ระบุ';
                            ?>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $status_color; ?>">
                                <?php echo $status_label; ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-500 max-w-xs">
                            <div class="truncate" title="<?php echo htmlspecialchars($asset['description']); ?>">
                                <?php echo htmlspecialchars($asset['description']) ?: '-'; ?>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                            <div class="flex space-x-2">
                                <a href="?action=edit&id=<?php echo $asset['id']; ?>" 
                                   class="text-indigo-600 hover:text-indigo-900">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <?php if (canEdit()): ?>
                                <a href="?action=delete&id=<?php echo $asset['id']; ?>" 
                                   class="text-red-600 hover:text-red-900 confirm-delete">
                                    <i class="fas fa-trash"></i>
                                </a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif ($action === 'add' || $action === 'edit'): ?>
    <!-- ฟอร์มเพิ่ม/แก้ไขทรัพสิน -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="mb-6">
            <h2 class="text-xl font-bold text-gray-900">
                <?php echo $action === 'add' ? 'เพิ่มทรัพสินใหม่' : 'แก้ไขทรัพสิน'; ?>
            </h2>
        </div>

        <form method="POST" class="space-y-6">
            <?php if ($action === 'edit'): ?>
            <input type="hidden" name="id" value="<?php echo $edit_asset['id']; ?>">
            <?php endif; ?>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">รหัสทรัพสิน *</label>
                    <input type="text" name="asset_code" required 
                           value="<?php echo $edit_asset ? htmlspecialchars($edit_asset['asset_code']) : ''; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ชื่อทรัพสิน *</label>
                    <input type="text" name="asset_name" required 
                           value="<?php echo $edit_asset ? htmlspecialchars($edit_asset['asset_name']) : ''; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ประเภท *</label>
                    <select name="asset_type_id" required class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">เลือกประเภท</option>
                        <?php foreach ($asset_types as $type): ?>
                        <option value="<?php echo $type['id']; ?>" 
                                <?php echo ($edit_asset && $edit_asset['asset_type_id'] == $type['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($type['name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ยี่ห้อ</label>
                    <input type="text" name="brand" 
                           value="<?php echo $edit_asset ? htmlspecialchars($edit_asset['brand']) : ''; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">รุ่น</label>
                    <input type="text" name="model" 
                           value="<?php echo $edit_asset ? htmlspecialchars($edit_asset['model']) : ''; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Serial Number</label>
                    <input type="text" name="serial_number" 
                           value="<?php echo $edit_asset ? htmlspecialchars($edit_asset['serial_number']) : ''; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">วันที่ซื้อ</label>
                    <input type="date" name="purchase_date" 
                           value="<?php echo $edit_asset ? $edit_asset['purchase_date'] : ''; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ราคาซื้อ</label>
                    <input type="number" step="0.01" name="purchase_price" 
                           value="<?php echo $edit_asset ? $edit_asset['purchase_price'] : ''; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">วันหมดประกัน</label>
                    <input type="date" name="warranty_end_date" 
                           value="<?php echo $edit_asset ? $edit_asset['warranty_end_date'] : ''; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">สถานะ</label>
                    <select name="status" class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="available" <?php echo ($edit_asset && $edit_asset['status'] === 'available') ? 'selected' : ''; ?>>ว่าง</option>
                        <option value="ready" <?php echo ($edit_asset && $edit_asset['status'] === 'ready') ? 'selected' : ''; ?>>พร้อมใช้งาน</option>
                        <option value="in_use" <?php echo ($edit_asset && $edit_asset['status'] === 'in_use') ? 'selected' : ''; ?>>กำลังใช้งาน</option>
                        <option value="maintenance" <?php echo ($edit_asset && $edit_asset['status'] === 'maintenance') ? 'selected' : ''; ?>>ซ่อมบำรุง</option>
                        <option value="disposed" <?php echo ($edit_asset && $edit_asset['status'] === 'disposed') ? 'selected' : ''; ?>>จำหน่าย</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ตู้จัดเก็บ</label>
                    <select name="cabinet_id" id="cabinet_id" class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">เลือกตู้จัดเก็บ</option>
                        <?php foreach ($storage_cabinets as $cabinet): ?>
                        <option value="<?php echo $cabinet['id']; ?>" 
                                <?php echo ($edit_asset && $edit_asset['current_location_cabinet_id'] == $cabinet['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cabinet['cabinet_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ช่องจัดเก็บ</label>
                    <select name="slot_id" id="slot_id" class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">เลือกช่องจัดเก็บ</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">หมายเหตุ</label>
                <textarea name="description" rows="3" 
                          class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"><?php echo $edit_asset ? htmlspecialchars($edit_asset['description']) : ''; ?></textarea>
            </div>

            <div class="flex justify-end space-x-4">
                <a href="assets.php" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50 transition duration-150">
                    ยกเลิก
                </a>
                <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-md transition duration-150">
                    <?php echo $action === 'add' ? 'เพิ่มทรัพสิน' : 'บันทึกการแก้ไข'; ?>
                </button>
            </div>
        </form>
    </div>
    <?php endif; ?>
</div>

<script>
// โหลดช่องจัดเก็บเมื่อเลือกตู้
document.getElementById('cabinet_id').addEventListener('change', function() {
    const cabinetId = this.value;
    const slotSelect = document.getElementById('slot_id');
    
    slotSelect.innerHTML = '<option value="">เลือกช่องจัดเก็บ</option>';
    
    if (cabinetId) {
        fetch(`get_slots.php?cabinet_id=${cabinetId}`)
            .then(response => response.json())
            .then(data => {
                data.forEach(slot => {
                    if (!slot.is_occupied || slot.id == <?php echo $edit_asset ? $edit_asset['current_location_slot_id'] : 0; ?>) {
                        const option = document.createElement('option');
                        option.value = slot.id;
                        option.textContent = slot.slot_name;
                        if (slot.id == <?php echo $edit_asset ? $edit_asset['current_location_slot_id'] : 0; ?>) {
                            option.selected = true;
                        }
                        slotSelect.appendChild(option);
                    }
                });
            });
    }
});

// โหลดช่องเมื่อเริ่มต้น (สำหรับการแก้ไข)
<?php if ($edit_asset && $edit_asset['current_location_cabinet_id']): ?>
document.getElementById('cabinet_id').dispatchEvent(new Event('change'));
<?php endif; ?>
</script>

<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
