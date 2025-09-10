<?php
require_once 'config.php';
checkLogin();

$database = new Database();
$db = $database->getConnection();

$action = $_GET['action'] ?? 'list';
$message = '';
$error = '';

// จัดการการเพิ่ม/แก้ไขตู้จัดเก็บ
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add_cabinet' || $action === 'edit_cabinet') {
        $cabinet_code = sanitize($_POST['cabinet_code']);
        $cabinet_name = sanitize($_POST['cabinet_name']);
        $location = sanitize($_POST['location']);
        $total_slots = intval($_POST['total_slots']);
        $description = sanitize($_POST['description']);
        
        try {
            if ($action === 'add_cabinet') {
                // ตรวจสอบรหัสตู้ซ้ำ
                $stmt = $db->prepare("SELECT COUNT(*) FROM storage_cabinets WHERE cabinet_code = ?");
                $stmt->execute([$cabinet_code]);
                if ($stmt->fetchColumn() > 0) {
                    throw new Exception('รหัสตู้นี้มีอยู่แล้ว');
                }
                
                $stmt = $db->prepare("
                    INSERT INTO storage_cabinets (cabinet_code, cabinet_name, location, total_slots, description)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$cabinet_code, $cabinet_name, $location, $total_slots, $description]);
                
                $cabinet_id = $db->lastInsertId();
                
                // สร้างช่องจัดเก็บ
                for ($i = 1; $i <= $total_slots; $i++) {
                    $slot_number = str_pad($i, 2, '0', STR_PAD_LEFT);
                    $slot_name = "ช่อง $slot_number";
                    
                    $stmt = $db->prepare("
                        INSERT INTO storage_slots (cabinet_id, slot_number, slot_name)
                        VALUES (?, ?, ?)
                    ");
                    $stmt->execute([$cabinet_id, $slot_number, $slot_name]);
                }
                
                $message = 'เพิ่มตู้จัดเก็บสำเร็จ';
                $action = 'list';
            } else {
                $id = $_POST['id'];
                
                $stmt = $db->prepare("
                    UPDATE storage_cabinets 
                    SET cabinet_code = ?, cabinet_name = ?, location = ?, total_slots = ?, description = ?
                    WHERE id = ?
                ");
                $stmt->execute([$cabinet_code, $cabinet_name, $location, $total_slots, $description, $id]);
                
                $message = 'แก้ไขตู้จัดเก็บสำเร็จ';
                $action = 'list';
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}

// จัดการการลบตู้
if ($action === 'delete_cabinet' && isset($_GET['id'])) {
    try {
        $id = $_GET['id'];
        
        // ตรวจสอบว่ามีทรัพสินในตู้หรือไม่
        $stmt = $db->prepare("SELECT COUNT(*) FROM assets WHERE current_location_cabinet_id = ?");
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() > 0) {
            throw new Exception('ไม่สามารถลบตู้ได้ เนื่องจากมีทรัพสินอยู่ในตู้');
        }
        
        // ลบตู้ (ช่องจะถูกลบตาม CASCADE)
        $stmt = $db->prepare("DELETE FROM storage_cabinets WHERE id = ?");
        $stmt->execute([$id]);
        
        $message = 'ลบตู้จัดเก็บสำเร็จ';
        $action = 'list';
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// ดึงข้อมูลสำหรับแก้ไข
$edit_cabinet = null;
if ($action === 'edit_cabinet' && isset($_GET['id'])) {
    $stmt = $db->prepare("SELECT * FROM storage_cabinets WHERE id = ?");
    $stmt->execute([$_GET['id']]);
    $edit_cabinet = $stmt->fetch();
}

// ดึงรายการตู้จัดเก็บพร้อมข้อมูลช่อง
$stmt = $db->prepare("
    SELECT sc.*, 
           COUNT(ss.id) as total_slots_count,
           SUM(CASE WHEN ss.is_occupied = 1 THEN 1 ELSE 0 END) as occupied_slots
    FROM storage_cabinets sc
    LEFT JOIN storage_slots ss ON sc.id = ss.cabinet_id
    GROUP BY sc.id
    ORDER BY sc.cabinet_code
");
$stmt->execute();
$cabinets = $stmt->fetchAll();

// ดึงรายละเอียดช่องสำหรับตู้ที่เลือก
$cabinet_details = null;
if ($action === 'view' && isset($_GET['id'])) {
    $cabinet_id = $_GET['id'];
    
    // ข้อมูลตู้
    $stmt = $db->prepare("SELECT * FROM storage_cabinets WHERE id = ?");
    $stmt->execute([$cabinet_id]);
    $cabinet_details = $stmt->fetch();
    
    // ข้อมูลช่องพร้อมทรัพสินที่อยู่ในช่อง
    $stmt = $db->prepare("
        SELECT ss.*, a.asset_code, a.asset_name, a.status
        FROM storage_slots ss
        LEFT JOIN assets a ON ss.id = a.current_location_slot_id
        WHERE ss.cabinet_id = ?
        ORDER BY ss.slot_number
    ");
    $stmt->execute([$cabinet_id]);
    $slots = $stmt->fetchAll();
}

$page_title = 'จัดการตู้จัดเก็บ';
ob_start();
?>

<div class="space-y-6">
    <!-- ส่วนหัว -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">จัดการตู้จัดเก็บ</h1>
                <p class="text-gray-600">จัดการตู้และช่องจัดเก็บทรัพสิน</p>
            </div>
            <?php if ($action === 'list'): ?>
            <a href="?action=add_cabinet" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-md font-medium transition duration-150">
                <i class="fas fa-plus mr-2"></i>เพิ่มตู้ใหม่
            </a>
            <?php elseif ($action === 'view'): ?>
            <a href="storage.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-md font-medium transition duration-150">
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
    <!-- รายการตู้จัดเก็บ -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        <?php foreach ($cabinets as $cabinet): ?>
        <?php
        $occupied = $cabinet['occupied_slots'];
        $total = $cabinet['total_slots_count'];
        $percentage = $total > 0 ? ($occupied / $total) * 100 : 0;
        $available = $total - $occupied;
        ?>
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 hover:shadow-md transition duration-150">
            <div class="p-6">
                <div class="flex items-start justify-between mb-4">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900"><?php echo htmlspecialchars($cabinet['cabinet_name']); ?></h3>
                        <p class="text-sm text-gray-600">รหัส: <?php echo htmlspecialchars($cabinet['cabinet_code']); ?></p>
                    </div>
                    <div class="flex space-x-2">
                        <a href="?action=view&id=<?php echo $cabinet['id']; ?>" 
                           class="text-blue-600 hover:text-blue-800">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="?action=edit_cabinet&id=<?php echo $cabinet['id']; ?>" 
                           class="text-indigo-600 hover:text-indigo-800">
                            <i class="fas fa-edit"></i>
                        </a>
                        <?php if (canEdit()): ?>
                        <a href="?action=delete_cabinet&id=<?php echo $cabinet['id']; ?>" 
                           class="text-red-600 hover:text-red-800 confirm-delete">
                            <i class="fas fa-trash"></i>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="mb-4">
                    <div class="flex justify-between items-center mb-2">
                        <span class="text-sm font-medium text-gray-700">การใช้งานช่อง</span>
                        <span class="text-sm text-gray-600"><?php echo $occupied; ?>/<?php echo $total; ?></span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-2">
                        <div class="bg-indigo-600 h-2 rounded-full" style="width: <?php echo $percentage; ?>%"></div>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4 text-sm">
                    <div class="text-center p-2 bg-green-50 rounded">
                        <div class="font-semibold text-green-800"><?php echo $available; ?></div>
                        <div class="text-green-600">ช่องว่าง</div>
                    </div>
                    <div class="text-center p-2 bg-red-50 rounded">
                        <div class="font-semibold text-red-800"><?php echo $occupied; ?></div>
                        <div class="text-red-600">ช่องใช้งาน</div>
                    </div>
                </div>

                <?php if ($cabinet['location']): ?>
                <div class="mt-4 pt-4 border-t border-gray-200">
                    <p class="text-sm text-gray-600">
                        <i class="fas fa-map-marker-alt mr-1"></i>
                        <?php echo htmlspecialchars($cabinet['location']); ?>
                    </p>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <?php elseif ($action === 'add_cabinet' || $action === 'edit_cabinet'): ?>
    <!-- ฟอร์มเพิ่ม/แก้ไขตู้จัดเก็บ -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="mb-6">
            <h2 class="text-xl font-bold text-gray-900">
                <?php echo $action === 'add_cabinet' ? 'เพิ่มตู้จัดเก็บใหม่' : 'แก้ไขตู้จัดเก็บ'; ?>
            </h2>
        </div>

        <form method="POST" class="space-y-6">
            <?php if ($action === 'edit_cabinet'): ?>
            <input type="hidden" name="id" value="<?php echo $edit_cabinet['id']; ?>">
            <?php endif; ?>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">รหัสตู้ *</label>
                    <input type="text" name="cabinet_code" required 
                           value="<?php echo $edit_cabinet ? htmlspecialchars($edit_cabinet['cabinet_code']) : ''; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ชื่อตู้ *</label>
                    <input type="text" name="cabinet_name" required 
                           value="<?php echo $edit_cabinet ? htmlspecialchars($edit_cabinet['cabinet_name']) : ''; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ตำแหน่ง</label>
                    <input type="text" name="location" 
                           value="<?php echo $edit_cabinet ? htmlspecialchars($edit_cabinet['location']) : ''; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">จำนวนช่อง *</label>
                    <input type="number" name="total_slots" required min="1" max="100"
                           value="<?php echo $edit_cabinet ? $edit_cabinet['total_slots'] : ''; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">หมายเหตุ</label>
                <textarea name="description" rows="3" 
                          class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"><?php echo $edit_cabinet ? htmlspecialchars($edit_cabinet['description']) : ''; ?></textarea>
            </div>

            <div class="flex justify-end space-x-4">
                <a href="storage.php" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50 transition duration-150">
                    ยกเลิก
                </a>
                <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-md transition duration-150">
                    <?php echo $action === 'add_cabinet' ? 'เพิ่มตู้จัดเก็บ' : 'บันทึกการแก้ไข'; ?>
                </button>
            </div>
        </form>
    </div>

    <?php elseif ($action === 'view' && $cabinet_details): ?>
    <!-- รายละเอียดตู้และช่องจัดเก็บ -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="mb-6">
            <h2 class="text-xl font-bold text-gray-900"><?php echo htmlspecialchars($cabinet_details['cabinet_name']); ?></h2>
            <p class="text-gray-600">รหัส: <?php echo htmlspecialchars($cabinet_details['cabinet_code']); ?></p>
            <?php if ($cabinet_details['location']): ?>
            <p class="text-gray-600">ตำแหน่ง: <?php echo htmlspecialchars($cabinet_details['location']); ?></p>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8 gap-4">
            <?php foreach ($slots as $slot): ?>
            <div class="relative">
                <div class="aspect-square border-2 rounded-lg p-2 text-center 
                    <?php echo $slot['is_occupied'] ? 'border-red-300 bg-red-50' : 'border-green-300 bg-green-50'; ?>">
                    <div class="text-xs font-medium mb-1
                        <?php echo $slot['is_occupied'] ? 'text-red-700' : 'text-green-700'; ?>">
                        <?php echo htmlspecialchars($slot['slot_number']); ?>
                    </div>
                    <?php if ($slot['is_occupied']): ?>
                    <div class="text-xs text-red-600">
                        <i class="fas fa-box mb-1"></i>
                        <div class="font-medium"><?php echo htmlspecialchars($slot['asset_code']); ?></div>
                        <div class="truncate"><?php echo htmlspecialchars($slot['asset_name']); ?></div>
                    </div>
                    <?php else: ?>
                    <div class="text-xs text-green-600">
                        <i class="fas fa-check-circle text-lg"></i>
                        <div>ว่าง</div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="mt-6 flex justify-between items-center text-sm">
            <div class="flex space-x-4">
                <div class="flex items-center">
                    <div class="w-4 h-4 bg-green-50 border-2 border-green-300 rounded mr-2"></div>
                    <span class="text-gray-600">ช่องว่าง</span>
                </div>
                <div class="flex items-center">
                    <div class="w-4 h-4 bg-red-50 border-2 border-red-300 rounded mr-2"></div>
                    <span class="text-gray-600">ช่องใช้งาน</span>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
