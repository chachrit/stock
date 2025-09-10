<?php
require_once 'config.php';
checkLogin();

$database = new Database();
$db = $database->getConnection();

$action = $_POST['action'] ?? $_GET['action'] ?? 'list';
$message = '';
$error = '';

// ดึงข้อมูลแผนก
$stmt = $db->query("SELECT * FROM departments ORDER BY dept_name");
$departments = $stmt->fetchAll();

// จัดการการเบิกทรัพสิน
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'checkout') {
    $asset_id = $_POST['asset_id'];
    $employee_name = sanitize($_POST['employee_name']);
    $employee_id = sanitize($_POST['employee_id']);
    $department_id = $_POST['department_id'];
    $purpose = sanitize($_POST['purpose']);
    $checkout_date = $_POST['checkout_date'];
    $expected_return_date = $_POST['expected_return_date'] ?: null;
    $checkout_condition = sanitize($_POST['checkout_condition']);
    $notes = sanitize($_POST['notes']);
    
    try {
        $db->beginTransaction();
        
        // ตรวจสอบสถานะทรัพสิน
        $stmt = $db->prepare("SELECT status FROM assets WHERE id = ? AND status IN ('available', 'ready')");
        $stmt->execute([$asset_id]);
        if (!$stmt->fetch()) {
            throw new Exception('ทรัพสินนี้ไม่สามารถเบิกได้');
        }
        
        // บันทึกการเบิก
        $stmt = $db->prepare("
            INSERT INTO asset_transactions (asset_id, transaction_type, employee_name, employee_id, 
                                          department_id, purpose, checkout_date, expected_return_date, 
                                          checkout_condition, notes, created_by)
            VALUES (?, 'checkout', ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$asset_id, $employee_name, $employee_id, $department_id, $purpose, 
                       $checkout_date, $expected_return_date, $checkout_condition, $notes, $_SESSION['full_name']]);
        
        // อัพเดทสถานะทรัพสิน
        $stmt = $db->prepare("UPDATE assets SET status = 'in_use' WHERE id = ?");
        $stmt->execute([$asset_id]);
        
        // อัพเดทสถานะช่องจัดเก็บ
        $stmt = $db->prepare("UPDATE storage_slots SET is_occupied = 0 WHERE id = (SELECT current_location_slot_id FROM assets WHERE id = ?)");
        $stmt->execute([$asset_id]);
        
        // ลบข้อมูลตำแหน่งจากทรัพสิน
        $stmt = $db->prepare("UPDATE assets SET current_location_cabinet_id = NULL, current_location_slot_id = NULL WHERE id = ?");
        $stmt->execute([$asset_id]);
        
        $db->commit();
        $message = 'เบิกทรัพสินสำเร็จ';
        $action = 'list';
    } catch (Exception $e) {
        $db->rollBack();
        $error = $e->getMessage();
    }
}

// จัดการการแก้ไขรายการเบิก
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'update') {
    $transaction_id = $_POST['transaction_id'];
    $employee_name = sanitize($_POST['employee_name']);
    $employee_id = sanitize($_POST['employee_id']);
    $department_id = $_POST['department_id'];
    $purpose = sanitize($_POST['purpose']);
    $checkout_date = $_POST['checkout_date'];
    $expected_return_date = $_POST['expected_return_date'] ?: null;
    $checkout_condition = sanitize($_POST['checkout_condition']);
    $notes = sanitize($_POST['notes']);
    
    try {
        // ตรวจสอบว่ารายการมีอยู่จริงและยังไม่ถูกคืน
        $check_stmt = $db->prepare("SELECT id, employee_name FROM asset_transactions WHERE id = ? AND transaction_type = 'checkout' AND actual_return_date IS NULL");
        $check_stmt->execute([$transaction_id]);
        $existing = $check_stmt->fetch();
        
        if (!$existing) {
            $error = 'ไม่พบรายการเบิกที่ต้องการแก้ไข หรือรายการนี้ถูกคืนแล้ว';
        } else {
            $stmt = $db->prepare("
                UPDATE asset_transactions 
                SET employee_name = ?, employee_id = ?, department_id = ?, purpose = ?, 
                    checkout_date = ?, expected_return_date = ?, checkout_condition = ?, notes = ?
                WHERE id = ? AND transaction_type = 'checkout' AND actual_return_date IS NULL
            ");
            $result = $stmt->execute([
                $employee_name, $employee_id, $department_id, $purpose,
                $checkout_date, $expected_return_date, $checkout_condition, $notes,
                $transaction_id
            ]);
            
            if ($stmt->rowCount() > 0) {
                $message = 'แก้ไขรายการเบิกสำเร็จ';
            } else {
                $error = 'ไม่มีการเปลี่ยนแปลงข้อมูล (ข้อมูลเหมือนเดิม)';
            }
        }
        $action = 'list';
    } catch (Exception $e) {
        $error = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
    }
}

// จัดการการคืนทรัพสิน
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'checkin') {
    $transaction_id = $_POST['transaction_id'];
    $return_condition = sanitize($_POST['return_condition']);
    $return_notes = sanitize($_POST['return_notes']);
    $cabinet_id = $_POST['cabinet_id'] ?: null;
    $slot_id = $_POST['slot_id'] ?: null;
    $asset_status = $_POST['asset_status'];
    
    try {
        $db->beginTransaction();
        
        // ดึงข้อมูลการเบิก
        $stmt = $db->prepare("SELECT asset_id FROM asset_transactions WHERE id = ? AND transaction_type = 'checkout' AND actual_return_date IS NULL");
        $stmt->execute([$transaction_id]);
        $transaction = $stmt->fetch();
        
        if (!$transaction) {
            throw new Exception('ไม่พบข้อมูลการเบิกหรือได้คืนแล้ว');
        }
        
        // บันทึกการคืน
        $stmt = $db->prepare("
            INSERT INTO asset_transactions (asset_id, transaction_type, return_condition, notes, created_by)
            VALUES (?, 'checkin', ?, ?, ?)
        ");
        $stmt->execute([$transaction['asset_id'], $return_condition, $return_notes, $_SESSION['full_name']]);
        
        // อัพเดทการเบิกเดิม
        $stmt = $db->prepare("
            UPDATE asset_transactions 
            SET actual_return_date = CURRENT_DATE, return_condition = ?
            WHERE id = ?
        ");
        $stmt->execute([$return_condition, $transaction_id]);
        
        // อัพเดทสถานะทรัพสิน
        $stmt = $db->prepare("UPDATE assets SET status = ?, current_location_cabinet_id = ?, current_location_slot_id = ? WHERE id = ?");
        $stmt->execute([$asset_status, $cabinet_id, $slot_id, $transaction['asset_id']]);
        
        // อัพเดทสถานะช่องจัดเก็บ
        if ($slot_id && $asset_status === 'available') {
            $stmt = $db->prepare("UPDATE storage_slots SET is_occupied = 1 WHERE id = ?");
            $stmt->execute([$slot_id]);
        }
        
        $db->commit();
        $message = 'คืนทรัพสินสำเร็จ';
        $action = 'list';
    } catch (Exception $e) {
        $db->rollBack();
        $error = $e->getMessage();
    }
}

// ดึงข้อมูลทรัพสินที่สามารถเบิกได้
$available_assets = [];
if ($action === 'checkout') {
    $stmt = $db->prepare("
        SELECT a.id, a.asset_code, a.asset_name, at.name as type_name, a.brand, a.model, a.serial_number
        FROM assets a
        LEFT JOIN asset_types at ON a.asset_type_id = at.id
        WHERE a.status IN ('available', 'ready')
        ORDER BY a.asset_code
    ");
    $stmt->execute();
    $available_assets = $stmt->fetchAll();
}

// ดึงข้อมูลรายการเบิกสำหรับแก้ไข
$edit_transaction = null;
if ($action === 'edit' && isset($_GET['id'])) {
    $transaction_id = $_GET['id'];
    $stmt = $db->prepare("
        SELECT at.*, a.asset_code, a.asset_name, atype.name as type_name, d.dept_name
        FROM asset_transactions at
        JOIN assets a ON at.asset_id = a.id
        LEFT JOIN asset_types atype ON a.asset_type_id = atype.id
        LEFT JOIN departments d ON at.department_id = d.id
        WHERE at.id = ? AND at.transaction_type = 'checkout' AND at.actual_return_date IS NULL
    ");
    $stmt->execute([$transaction_id]);
    $edit_transaction = $stmt->fetch();
    
    if (!$edit_transaction) {
        $error = 'ไม่พบรายการเบิกที่ต้องการแก้ไข หรือรายการนี้ถูกคืนแล้ว';
        $action = 'list';
    }
}

// ดึงข้อมูลการเบิกที่ยังไม่คืน
$pending_checkouts = [];
if ($action === 'checkin') {
    $stmt = $db->prepare("
        SELECT at.id as transaction_id, at.asset_id, a.asset_code, a.asset_name, 
               atype.name as type_name, at.employee_name, at.checkout_date, at.expected_return_date,
               d.dept_name
        FROM asset_transactions at
        JOIN assets a ON at.asset_id = a.id
        LEFT JOIN asset_types atype ON a.asset_type_id = atype.id
        LEFT JOIN departments d ON at.department_id = d.id
        WHERE at.transaction_type = 'checkout' AND at.actual_return_date IS NULL
        ORDER BY at.checkout_date DESC
    ");
    $stmt->execute();
    $pending_checkouts = $stmt->fetchAll();
}

// ดึงรายการธุรกรรม
$search = $_GET['search'] ?? '';
$type_filter = $_GET['type'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

$where_conditions = ['1=1'];
$params = [];

if ($search) {
    $where_conditions[] = "(a.asset_code LIKE ? OR a.asset_name LIKE ? OR at.employee_name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($type_filter === 'checkout') {
    $where_conditions[] = "at.transaction_type = 'checkout'";
} elseif ($type_filter === 'checkin') {
    $where_conditions[] = "at.transaction_type = 'checkin'";
} elseif ($type_filter === 'pending') {
    $where_conditions[] = "at.transaction_type = 'checkout' AND at.actual_return_date IS NULL";
}

if ($date_from) {
    $where_conditions[] = "at.checkout_date >= ?";
    $params[] = $date_from;
}

if ($date_to) {
    $where_conditions[] = "at.checkout_date <= ?";
    $params[] = $date_to;
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

$stmt = $db->prepare("
    SELECT at.*, a.asset_code, a.asset_name, atype.name as type_name, d.dept_name,
           CASE 
               WHEN at.transaction_type = 'checkout' AND at.actual_return_date IS NULL THEN 'pending'
               WHEN at.transaction_type = 'checkout' AND at.actual_return_date IS NOT NULL THEN 'returned'
               ELSE 'checkin'
           END as status
    FROM asset_transactions at
    JOIN assets a ON at.asset_id = a.id
    LEFT JOIN asset_types atype ON a.asset_type_id = atype.id
    LEFT JOIN departments d ON at.department_id = d.id
    $where_clause
    ORDER BY at.created_at DESC
    LIMIT 100
");
$stmt->execute($params);
$transactions = $stmt->fetchAll();

// ดึงข้อมูลตู้จัดเก็บ
$storage_cabinets = [];
if ($action === 'checkin') {
    $stmt = $db->query("SELECT * FROM storage_cabinets ORDER BY cabinet_name");
    $storage_cabinets = $stmt->fetchAll();
}

$page_title = 'จัดการการเบิก-คืน';
ob_start();
?>

<div class="space-y-6">
    <!-- ส่วนหัว -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">จัดการการเบิก-คืน</h1>
                <p class="text-gray-600">บันทึกการเบิกและคืนทรัพสิน</p>
            </div>
            <?php if ($action === 'list'): ?>
            <div class="flex space-x-3">
                <a href="?action=checkout" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-md font-medium transition duration-150">
                    <i class="fas fa-sign-out-alt mr-2"></i>เบิกทรัพสิน
                </a>
                <a href="?action=checkin" class="bg-orange-600 hover:bg-orange-700 text-white px-4 py-2 rounded-md font-medium transition duration-150">
                    <i class="fas fa-sign-in-alt mr-2"></i>คืนทรัพสิน
                </a>
            </div>
            <?php else: ?>
            <a href="transactions.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-md font-medium transition duration-150">
                <i class="fas fa-arrow-left mr-2"></i>กลับ
            </a>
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
        <form method="GET" class="grid grid-cols-1 md:grid-cols-5 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">ค้นหา</label>
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                       placeholder="รหัส, ชื่อ, ผู้เบิก" 
                       class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">ประเภท</label>
                <select name="type" class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">ทั้งหมด</option>
                    <option value="checkout" <?php echo $type_filter === 'checkout' ? 'selected' : ''; ?>>การเบิก</option>
                    <option value="checkin" <?php echo $type_filter === 'checkin' ? 'selected' : ''; ?>>การคืน</option>
                    <option value="pending" <?php echo $type_filter === 'pending' ? 'selected' : ''; ?>>ยังไม่คืน</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">วันที่เริ่มต้น</label>
                <input type="date" name="date_from" value="<?php echo htmlspecialchars($date_from); ?>" 
                       class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">วันที่สิ้นสุด</label>
                <input type="date" name="date_to" value="<?php echo htmlspecialchars($date_to); ?>" 
                       class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full bg-gray-800 hover:bg-gray-900 text-white px-4 py-2 rounded-md font-medium transition duration-150">
                    <i class="fas fa-search mr-2"></i>ค้นหา
                </button>
            </div>
        </form>
    </div>

    <!-- ตารางธุรกรรม -->
    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ทรัพสิน</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ผู้เบิก</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">วันที่เบิก</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">วัตถุประสงค์</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">สภาพ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">หมายเหตุ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">สถานะ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">การจัดการ</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php if (empty($transactions)): ?>
                    <tr>
                        <td colspan="8" class="px-6 py-4 text-center text-gray-500">ไม่พบข้อมูลธุรกรรม</td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($transactions as $transaction): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div>
                                <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($transaction['asset_code']); ?></div>
                                <div class="text-sm text-gray-500"><?php echo htmlspecialchars($transaction['asset_name']); ?></div>
                                <div class="text-xs text-gray-400"><?php echo htmlspecialchars($transaction['type_name']); ?></div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm text-gray-900"><?php echo htmlspecialchars($transaction['employee_name']); ?></div>
                            <?php if ($transaction['employee_id']): ?>
                            <div class="text-sm text-gray-500">รหัส: <?php echo htmlspecialchars($transaction['employee_id']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo formatDate($transaction['checkout_date']); ?>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-500 max-w-xs">
                            <div class="truncate" title="<?php echo htmlspecialchars($transaction['purpose']); ?>">
                                <?php echo htmlspecialchars($transaction['purpose']) ?: '-'; ?>
                            </div>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-500 max-w-xs">
                            <div class="truncate" title="<?php echo htmlspecialchars($transaction['checkout_condition']); ?>">
                                <?php echo htmlspecialchars($transaction['checkout_condition']) ?: '-'; ?>
                            </div>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-500 max-w-xs">
                            <div class="truncate" title="<?php echo htmlspecialchars($transaction['notes']); ?>">
                                <?php echo htmlspecialchars($transaction['notes']) ?: '-'; ?>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <?php
                            $status_colors = [
                                'pending' => 'bg-yellow-100 text-yellow-800',
                                'returned' => 'bg-green-100 text-green-800',
                                'checkin' => 'bg-blue-100 text-blue-800'
                            ];
                            $status_labels = [
                                'pending' => 'ยังไม่คืน',
                                'returned' => 'คืนแล้ว',
                                'checkin' => 'การคืน'
                            ];
                            ?>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $status_colors[$transaction['status']]; ?>">
                                <?php echo $status_labels[$transaction['status']]; ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                            <?php if ($transaction['status'] === 'pending'): ?>
                            <a href="?action=edit&id=<?php echo $transaction['id']; ?>" class="text-blue-600 hover:text-blue-900 mr-3">
                                <i class="fas fa-edit mr-1"></i>แก้ไข
                            </a>
                            <a href="?action=checkin" class="text-orange-600 hover:text-orange-900">
                                <i class="fas fa-sign-in-alt mr-1"></i>คืน
                            </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif ($action === 'checkout'): ?>
    <!-- ฟอร์มเบิกทรัพสิน -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="mb-6">
            <h2 class="text-xl font-bold text-gray-900">เบิกทรัพสิน</h2>
        </div>

        <form method="POST" class="space-y-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ทรัพสิน *</label>
                    <select name="asset_id" required class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">เลือกทรัพสิน</option>
                        <?php foreach ($available_assets as $asset): ?>
                        <option value="<?php echo $asset['id']; ?>">
                            <?php 
                            $display_text = $asset['asset_code'] . ' - ' . $asset['asset_name'];
                            if (!empty($asset['brand']) || !empty($asset['model'])) {
                                $display_text .= ' (' . trim($asset['brand'] . ' ' . $asset['model']) . ')';
                            }
                            if (!empty($asset['serial_number'])) {
                                $display_text .= ' | S/N: ' . $asset['serial_number'];
                            }
                            echo htmlspecialchars($display_text);
                            ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ชื่อผู้เบิก *</label>
                    <input type="text" name="employee_name" required 
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">รหัสพนักงาน</label>
                    <input type="text" name="employee_id" 
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">แผนก *</label>
                    <select name="department_id" required class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">เลือกแผนก</option>
                        <?php foreach ($departments as $dept): ?>
                        <option value="<?php echo $dept['id']; ?>">
                            <?php echo htmlspecialchars($dept['dept_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">วันที่เบิก *</label>
                    <input type="date" name="checkout_date" required value="<?php echo date('Y-m-d'); ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">กำหนดคืน</label>
                    <input type="date" name="expected_return_date" 
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">วัตถุประสงค์</label>
                <textarea name="purpose" rows="3" 
                          class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                          placeholder="ระบุวัตถุประสงค์การใช้งาน"></textarea>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">สภาพขณะเบิก</label>
                <textarea name="checkout_condition" rows="2" 
                          class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                          placeholder="บันทึกสภาพของทรัพสินขณะเบิก"></textarea>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">หมายเหตุ</label>
                <textarea name="notes" rows="2" 
                          class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"></textarea>
            </div>

            <div class="flex justify-end space-x-4">
                <a href="transactions.php" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50 transition duration-150">
                    ยกเลิก
                </a>
                <button type="submit" class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white rounded-md transition duration-150">
                    <i class="fas fa-sign-out-alt mr-2"></i>เบิกทรัพสิน
                </button>
            </div>
        </form>
    </div>

    <?php elseif ($action === 'edit' && $edit_transaction): ?>
    <!-- ฟอร์มแก้ไขรายการเบิก -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="mb-6">
            <h2 class="text-xl font-bold text-gray-900">แก้ไขรายการเบิกทรัพสิน</h2>
            <p class="text-sm text-gray-600 mt-1">
                ทรัพสิน: <?php echo htmlspecialchars($edit_transaction['asset_code'] . ' - ' . $edit_transaction['asset_name']); ?>
            </p>
        </div>

        <form method="POST" class="space-y-6">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="transaction_id" value="<?php echo $edit_transaction['id']; ?>">
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ชื่อผู้เบิก *</label>
                    <input type="text" name="employee_name" required 
                           value="<?php echo htmlspecialchars($edit_transaction['employee_name']); ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">รหัสพนักงาน</label>
                    <input type="text" name="employee_id" 
                           value="<?php echo htmlspecialchars($edit_transaction['employee_id']); ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">แผนก *</label>
                    <select name="department_id" required class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">เลือกแผนก</option>
                        <?php foreach ($departments as $dept): ?>
                        <option value="<?php echo $dept['id']; ?>" 
                                <?php echo ($dept['id'] == $edit_transaction['department_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($dept['dept_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">วันที่เบิก *</label>
                    <input type="date" name="checkout_date" required 
                           value="<?php echo $edit_transaction['checkout_date']; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">กำหนดคืน</label>
                    <input type="date" name="expected_return_date" 
                           value="<?php echo $edit_transaction['expected_return_date']; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">วัตถุประสงค์</label>
                <textarea name="purpose" rows="3" 
                          class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                          placeholder="ระบุวัตถุประสงค์การใช้งาน"><?php echo htmlspecialchars($edit_transaction['purpose']); ?></textarea>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">สภาพขณะเบิก</label>
                <textarea name="checkout_condition" rows="2" 
                          class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                          placeholder="บันทึกสภาพของทรัพสินขณะเบิก"><?php echo htmlspecialchars($edit_transaction['checkout_condition']); ?></textarea>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">หมายเหตุ</label>
                <textarea name="notes" rows="2" 
                          class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"><?php echo htmlspecialchars($edit_transaction['notes']); ?></textarea>
            </div>

            <div class="flex justify-end space-x-4">
                <a href="transactions.php" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50 transition duration-150">
                    ยกเลิก
                </a>
                <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-md transition duration-150">
                    <i class="fas fa-save mr-2"></i>บันทึกการแก้ไข
                </button>
            </div>
        </form>
    </div>

    <?php elseif ($action === 'checkin'): ?>
    <!-- ฟอร์มคืนทรัพสิน -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="mb-6">
            <h2 class="text-xl font-bold text-gray-900">คืนทรัพสิน</h2>
        </div>

        <?php if (empty($pending_checkouts)): ?>
        <div class="text-center py-8">
            <i class="fas fa-inbox text-gray-400 text-4xl mb-4"></i>
            <p class="text-gray-500">ไม่มีทรัพสินที่ต้องคืน</p>
            <a href="transactions.php" class="mt-4 inline-flex items-center px-4 py-2 bg-gray-600 hover:bg-gray-700 text-white rounded-md transition duration-150">
                กลับไปหน้ารายการ
            </a>
        </div>
        <?php else: ?>
        <form method="POST" class="space-y-6">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">เลือกทรัพสินที่ต้องการคืน *</label>
                <select name="transaction_id" required class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">เลือกทรัพสิน</option>
                    <?php foreach ($pending_checkouts as $checkout): ?>
                    <option value="<?php echo $checkout['transaction_id']; ?>">
                        <?php echo htmlspecialchars($checkout['asset_code'] . ' - ' . $checkout['asset_name'] . ' (เบิกโดย: ' . $checkout['employee_name'] . ' - ' . formatDate($checkout['checkout_date']) . ')'); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">สถานะทรัพสินหลังคืน</label>
                    <select name="asset_status" class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="available">ใช้งานได้</option>
                        <option value="ready">พร้อมใช้งาน</option>
                        <option value="maintenance">ต้องซ่อมบำรุง</option>
                        <option value="disposed">ชำรุด/จำหน่าย</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ตู้จัดเก็บ</label>
                    <select name="cabinet_id" id="cabinet_id" class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">เลือกตู้จัดเก็บ</option>
                        <?php foreach ($storage_cabinets as $cabinet): ?>
                        <option value="<?php echo $cabinet['id']; ?>">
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
                <label class="block text-sm font-medium text-gray-700 mb-1">สภาพขณะคืน</label>
                <textarea name="return_condition" rows="3" 
                          class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                          placeholder="บันทึกสภาพของทรัพสินขณะคืน"></textarea>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">หมายเหตุ</label>
                <textarea name="return_notes" rows="2" 
                          class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"></textarea>
            </div>

            <div class="flex justify-end space-x-4">
                <a href="transactions.php" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50 transition duration-150">
                    ยกเลิก
                </a>
                <button type="submit" class="px-4 py-2 bg-orange-600 hover:bg-orange-700 text-white rounded-md transition duration-150">
                    <i class="fas fa-sign-in-alt mr-2"></i>คืนทรัพสิน
                </button>
            </div>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<script>
// โหลดช่องจัดเก็บเมื่อเลือกตู้ (สำหรับการคืน)
document.getElementById('cabinet_id')?.addEventListener('change', function() {
    const cabinetId = this.value;
    const slotSelect = document.getElementById('slot_id');
    
    slotSelect.innerHTML = '<option value="">เลือกช่องจัดเก็บ</option>';
    
    if (cabinetId) {
        fetch(`get_slots.php?cabinet_id=${cabinetId}`)
            .then(response => response.json())
            .then(data => {
                data.forEach(slot => {
                    if (!slot.is_occupied) {
                        const option = document.createElement('option');
                        option.value = slot.id;
                        option.textContent = slot.slot_name;
                        slotSelect.appendChild(option);
                    }
                });
            });
    }
});
</script>

<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
