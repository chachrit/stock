<?php
require_once 'config.php';
checkLogin();

$database = new Database();
$db = $database->getConnection();

// ดึงข้อมูลสถิติ
$stats = [];

// จำนวนทรัพสินทั้งหมด
$stmt = $db->query("SELECT COUNT(*) as total FROM assets");
$stats['total_assets'] = $stmt->fetch()['total'];

// จำนวนทรัพสินที่กำลังใช้งาน
$stmt = $db->query("SELECT COUNT(*) as total FROM assets WHERE status = 'in_use'");
$stats['in_use_assets'] = $stmt->fetch()['total'];

// จำนวนทรัพสินที่ว่าง
$stmt = $db->query("SELECT COUNT(*) as total FROM assets WHERE status = 'available'");
$stats['available_assets'] = $stmt->fetch()['total'];

// จำนวนทรัพสินที่อยู่ในการซ่อมบำรุง
$stmt = $db->query("SELECT COUNT(*) as total FROM assets WHERE status = 'maintenance'");
$stats['maintenance_assets'] = $stmt->fetch()['total'];

// ทรัพสินที่เบิกล่าสุด (5 รายการ)
$stmt = $db->prepare("
    SELECT a.asset_code, a.asset_name, at.employee_name, at.department_id, d.dept_name, at.checkout_date
    FROM asset_transactions at
    JOIN assets a ON at.asset_id = a.id
    LEFT JOIN departments d ON at.department_id = d.id
    WHERE at.transaction_type = 'checkout' AND at.actual_return_date IS NULL
    ORDER BY at.checkout_date DESC
    LIMIT 5
");
$stmt->execute();
$recent_checkouts = $stmt->fetchAll();

// ตู้จัดเก็บและจำนวนทรัพสิน
$stmt = $db->prepare("
    SELECT sc.name as cabinet_name, 
           COUNT(a.id) as asset_count,
           d.dept_name as location_name
    FROM storage_cabinets sc
    LEFT JOIN assets a ON sc.id = a.current_location_cabinet_id AND a.status NOT IN ('disposed')
    LEFT JOIN departments d ON sc.location_id = d.id
    GROUP BY sc.id, sc.name, d.dept_name
    ORDER BY d.dept_name, sc.name
");
$stmt->execute();
$cabinet_status = $stmt->fetchAll();

// ทรัพสินแยกตามประเภท
$stmt = $db->prepare("
    SELECT at.name as type_name, COUNT(a.id) as count
    FROM asset_types at
    LEFT JOIN assets a ON at.id = a.asset_type_id
    GROUP BY at.id, at.name
    ORDER BY count DESC
");
$stmt->execute();
$asset_by_type = $stmt->fetchAll();

$page_title = 'แดชบอร์ด';
ob_start();
?>

<!-- ส่วนหัว -->
<div class="bg-white rounded-lg shadow-sm p-6 mb-6">
    <h1 class="text-2xl font-bold text-gray-900 mb-2">แดชบอร์ด</h1>
    <p class="text-gray-600">ภาพรวมระบบจัดการทรัพสินไอที</p>
</div>

<!-- สถิติทั่วไป -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="flex items-center">
            <div class="flex-shrink-0">
                <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center">
                    <i class="fas fa-desktop text-blue-600 text-xl"></i>
                </div>
            </div>
            <div class="ml-4">
                <p class="text-sm font-medium text-gray-600">ทรัพสินทั้งหมด</p>
                <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['total_assets']); ?></p>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="flex items-center">
            <div class="flex-shrink-0">
                <div class="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center">
                    <i class="fas fa-check-circle text-green-600 text-xl"></i>
                </div>
            </div>
            <div class="ml-4">
                <p class="text-sm font-medium text-gray-600">กำลังใช้งาน</p>
                <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['in_use_assets']); ?></p>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="flex items-center">
            <div class="flex-shrink-0">
                <div class="w-12 h-12 bg-yellow-100 rounded-lg flex items-center justify-center">
                    <i class="fas fa-clock text-yellow-600 text-xl"></i>
                </div>
            </div>
            <div class="ml-4">
                <p class="text-sm font-medium text-gray-600">ว่าง</p>
                <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['available_assets']); ?></p>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="flex items-center">
            <div class="flex-shrink-0">
                <div class="w-12 h-12 bg-red-100 rounded-lg flex items-center justify-center">
                    <i class="fas fa-tools text-red-600 text-xl"></i>
                </div>
            </div>
            <div class="ml-4">
                <p class="text-sm font-medium text-gray-600">ซ่อมบำรุง</p>
                <p class="text-2xl font-bold text-gray-900"><?php echo number_format($stats['maintenance_assets']); ?></p>
            </div>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- ทรัพสินที่เบิกล่าสุด -->
    <div class="bg-white rounded-lg shadow-sm">
        <div class="p-6 border-b border-gray-200">
            <h3 class="text-lg font-medium text-gray-900">ทรัพสินที่เบิกล่าสุด</h3>
        </div>
        <div class="p-6">
            <?php if (empty($recent_checkouts)): ?>
            <p class="text-gray-500 text-center py-4">ไม่มีการเบิกทรัพสินในขณะนี้</p>
            <?php else: ?>
            <div class="space-y-4">
                <?php foreach ($recent_checkouts as $checkout): ?>
                <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                    <div>
                        <p class="font-medium text-gray-900"><?php echo htmlspecialchars($checkout['asset_name']); ?></p>
                        <p class="text-sm text-gray-600">รหัส: <?php echo htmlspecialchars($checkout['asset_code']); ?></p>
                        <p class="text-sm text-gray-600">ผู้เบิก: <?php echo htmlspecialchars($checkout['employee_name']); ?> (<?php echo htmlspecialchars($checkout['dept_name']); ?>)</p>
                    </div>
                    <div class="text-right">
                        <p class="text-sm text-gray-500"><?php echo formatDate($checkout['checkout_date']); ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="mt-4 text-center">
                <a href="transactions.php" class="text-indigo-600 hover:text-indigo-800 text-sm font-medium">
                    ดูทั้งหมด <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- สถานะตู้จัดเก็บ -->
    <div class="bg-white rounded-lg shadow-sm">
        <div class="p-6 border-b border-gray-200">
            <h3 class="text-lg font-medium text-gray-900">สถานะตู้จัดเก็บ</h3>
        </div>
        <div class="p-6">
            <?php if (empty($cabinet_status)): ?>
            <p class="text-gray-500 text-center py-4">ไม่มีข้อมูลตู้จัดเก็บ</p>
            <?php else: ?>
            <div class="space-y-4">
                <?php foreach ($cabinet_status as $cabinet): ?>
                <div class="flex justify-between items-center p-3 bg-gray-50 rounded-lg">
                    <div>
                        <span class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($cabinet['cabinet_name']); ?></span>
                        <p class="text-xs text-gray-600"><?php echo htmlspecialchars($cabinet['location_name'] ?? 'ไม่ระบุแผนก'); ?></p>
                    </div>
                    <div class="text-right">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                            <?php echo $cabinet['asset_count']; ?> รายการ
                        </span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="mt-4 text-center">
                <a href="storage.php" class="text-indigo-600 hover:text-indigo-800 text-sm font-medium">
                    จัดการตู้จัดเก็บ <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ทรัพสินแยกตามประเภท -->
<div class="mt-6 bg-white rounded-lg shadow-sm">
    <div class="p-6 border-b border-gray-200">
        <h3 class="text-lg font-medium text-gray-900">ทรัพสินแยกตามประเภท</h3>
    </div>
    <div class="p-6">
        <?php if (empty($asset_by_type)): ?>
        <p class="text-gray-500 text-center py-4">ไม่มีข้อมูลทรัพสิน</p>
        <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php foreach ($asset_by_type as $type): ?>
            <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                <div>
                    <p class="font-medium text-gray-900"><?php echo htmlspecialchars($type['type_name']); ?></p>
                </div>
                <div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-100 text-indigo-800">
                        <?php echo number_format($type['count']); ?> รายการ
                    </span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Quick Actions -->
<div class="mt-6 bg-white rounded-lg shadow-sm">
    <div class="p-6 border-b border-gray-200">
        <h3 class="text-lg font-medium text-gray-900">การดำเนินการด่วน</h3>
    </div>
    <div class="p-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <a href="assets.php?action=add" class="flex items-center p-4 bg-green-50 hover:bg-green-100 rounded-lg transition duration-150">
                <div class="flex-shrink-0">
                    <i class="fas fa-plus text-green-600 text-xl"></i>
                </div>
                <div class="ml-3">
                    <p class="text-sm font-medium text-green-900">เพิ่มทรัพสินใหม่</p>
                    <p class="text-sm text-green-700">บันทึกทรัพสินใหม่เข้าระบบ</p>
                </div>
            </a>

            <a href="transactions.php?action=checkout" class="flex items-center p-4 bg-blue-50 hover:bg-blue-100 rounded-lg transition duration-150">
                <div class="flex-shrink-0">
                    <i class="fas fa-sign-out-alt text-blue-600 text-xl"></i>
                </div>
                <div class="ml-3">
                    <p class="text-sm font-medium text-blue-900">เบิกทรัพสิน</p>
                    <p class="text-sm text-blue-700">บันทึกการเบิกทรัพสิน</p>
                </div>
            </a>

            <a href="transactions.php?action=checkin" class="flex items-center p-4 bg-orange-50 hover:bg-orange-100 rounded-lg transition duration-150">
                <div class="flex-shrink-0">
                    <i class="fas fa-sign-in-alt text-orange-600 text-xl"></i>
                </div>
                <div class="ml-3">
                    <p class="text-sm font-medium text-orange-900">คืนทรัพสิน</p>
                    <p class="text-sm text-orange-700">บันทึกการคืนทรัพสิน</p>
                </div>
            </a>
        </div>
    </div>
</div>

<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
