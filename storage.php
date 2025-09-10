<?php
require_once 'config.php';
checkLogin();

$database = new Database();
$db = $database->getConnection();

$action = $_GET['action'] ?? 'list';
$message = '';
$error = '';

// ดึงข้อมูลสถานที่ทั้งหมด
$stmt = $db->prepare("SELECT * FROM departments ORDER BY dept_name");
$stmt->execute();
$locations = $stmt->fetchAll();

// จัดการการเพิ่ม/แก้ไขตู้จัดเก็บ
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add_cabinet' || $action === 'edit_cabinet') {
        $name = sanitize($_POST['name']);
        $location_id = intval($_POST['location_id']);
        $description = sanitize($_POST['description']);
        
        try {
            if ($action === 'add_cabinet') {
                $stmt = $db->prepare("
                    INSERT INTO storage_cabinets (name, location_id, description)
                    VALUES (?, ?, ?)
                ");
                $stmt->execute([$name, $location_id, $description]);
                $message = 'เพิ่มตู้จัดเก็บสำเร็จ';
                $action = 'list';
            } else {
                $cabinet_id = intval($_POST['cabinet_id']);
                $stmt = $db->prepare("
                    UPDATE storage_cabinets 
                    SET name = ?, location_id = ?, description = ?
                    WHERE id = ?
                ");
                $stmt->execute([$name, $location_id, $description, $cabinet_id]);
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
        
        // ลบตู้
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
    $stmt = $db->prepare("
        SELECT sc.*, d.dept_name as location_name 
        FROM storage_cabinets sc
        LEFT JOIN departments d ON sc.location_id = d.id
        WHERE sc.id = ?
    ");
    $stmt->execute([$_GET['id']]);
    $edit_cabinet = $stmt->fetch();
}

// ดึงข้อมูลตู้จัดเก็บทั้งหมด
if ($action === 'list') {
    $stmt = $db->prepare("
        SELECT sc.*, d.dept_name as location_name,
               COUNT(a.id) as asset_count
        FROM storage_cabinets sc
        LEFT JOIN departments d ON sc.location_id = d.id
        LEFT JOIN assets a ON sc.id = a.current_location_cabinet_id AND a.status NOT IN ('disposed')
        GROUP BY sc.id
        ORDER BY d.dept_name, sc.name
    ");
    $stmt->execute();
    $cabinets = $stmt->fetchAll();
}

ob_start();
?>

<div class="container mx-auto px-4 py-6">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl font-semibold text-gray-900">จัดการสถานที่จัดเก็บ</h1>
        <a href="?action=add_cabinet" class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
            <i class="fas fa-plus mr-2"></i>เพิ่มตู้จัดเก็บ
        </a>
    </div>

    <!-- แสดงข้อความแจ้งเตือน -->
    <?php if ($message): ?>
    <div class="mb-4 bg-green-50 border border-green-200 rounded-md p-4">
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
    <div class="mb-4 bg-red-50 border border-red-200 rounded-md p-4">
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

    <?php if ($action === 'add_cabinet' || $action === 'edit_cabinet'): ?>
    <!-- ฟอร์มเพิ่ม/แก้ไขตู้จัดเก็บ -->
    <div class="bg-white shadow rounded-lg p-6">
        <h2 class="text-lg font-medium text-gray-900 mb-4">
            <?php echo $action === 'add_cabinet' ? 'เพิ่มตู้จัดเก็บใหม่' : 'แก้ไขตู้จัดเก็บ'; ?>
        </h2>
        
        <form method="POST" class="space-y-4">
            <?php if ($action === 'edit_cabinet'): ?>
            <input type="hidden" name="cabinet_id" value="<?php echo $edit_cabinet['id']; ?>">
            <?php endif; ?>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">ชื่อตู้จัดเก็บ</label>
                    <input type="text" name="name" required 
                           value="<?php echo $edit_cabinet ? htmlspecialchars($edit_cabinet['name']) : ''; ?>"
                           class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">สถานที่</label>
                    <select name="location_id" required class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">เลือกสถานที่</option>
                        <?php foreach ($locations as $location): ?>
                        <option value="<?php echo $location['id']; ?>" 
                                <?php echo ($edit_cabinet && $edit_cabinet['location_id'] == $location['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($location['dept_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">คำอธิบาย</label>
                <textarea name="description" rows="3" 
                          class="w-full border border-gray-300 rounded-md px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"><?php echo $edit_cabinet ? htmlspecialchars($edit_cabinet['description']) : ''; ?></textarea>
            </div>

            <div class="flex justify-end space-x-4">
                <a href="storage.php" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                    ยกเลิก
                </a>
                <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-md">
                    <?php echo $action === 'add_cabinet' ? 'เพิ่มตู้จัดเก็บ' : 'บันทึกการแก้ไข'; ?>
                </button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($action === 'list'): ?>
    <!-- รายการตู้จัดเก็บ -->
    <div class="bg-white shadow rounded-lg overflow-hidden">
        <div class="px-6 py-4 bg-gray-50 border-b border-gray-200">
            <h2 class="text-lg font-medium text-gray-900">รายการตู้จัดเก็บ</h2>
        </div>
        
        <?php if (empty($cabinets)): ?>
        <div class="p-8 text-center">
            <i class="fas fa-archive text-gray-400 text-4xl mb-4"></i>
            <p class="text-gray-500">ยังไม่มีตู้จัดเก็บ</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ชื่อตู้</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">สถานที่</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">จำนวนทรัพสิน</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">คำอธิบาย</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">การจัดการ</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($cabinets as $cabinet): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                            <?php echo htmlspecialchars($cabinet['name']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo htmlspecialchars($cabinet['location_name'] ?? 'ไม่ระบุ'); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                <?php echo $cabinet['asset_count']; ?> รายการ
                            </span>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-500">
                            <?php echo htmlspecialchars($cabinet['description'] ?? 'ไม่มีคำอธิบาย'); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                            <a href="?action=edit_cabinet&id=<?php echo $cabinet['id']; ?>" 
                               class="text-indigo-600 hover:text-indigo-900 mr-3">
                                <i class="fas fa-edit"></i> แก้ไข
                            </a>
                            <?php if ($cabinet['asset_count'] == 0): ?>
                            <a href="?action=delete_cabinet&id=<?php echo $cabinet['id']; ?>" 
                               class="text-red-600 hover:text-red-900"
                               onclick="return confirm('คุณแน่ใจหรือไม่ที่จะลบตู้จัดเก็บนี้?')">
                                <i class="fas fa-trash"></i> ลบ
                            </a>
                            <?php else: ?>
                            <span class="text-gray-400">
                                <i class="fas fa-trash"></i> ลบ
                            </span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
