<?php
require_once 'config.php';
checkLogin();

$database = new Database();
$db = $database->getConnection();

$report_type = $_GET['type'] ?? 'overview';

$page_title = 'รายงาน';
ob_start();
?>

<div class="space-y-6">
    <!-- ส่วนหัว -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">รายงาน</h1>
                <p class="text-gray-600">รายงานสถิติและข้อมูลการใช้งานระบบ</p>
            </div>
            <div class="flex space-x-3">
                <button onclick="window.print()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md font-medium transition duration-150">
                    <i class="fas fa-print mr-2"></i>พิมพ์รายงาน
                </button>
            </div>
        </div>
    </div>

    <!-- เมนูรายงาน -->
    <div class="bg-white rounded-lg shadow-sm p-6">
        <div class="border-b border-gray-200">
            <nav class="-mb-px flex space-x-8">
                <a href="?type=overview" 
                   class="<?php echo $report_type === 'overview' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?> whitespace-nowrap py-2 px-1 border-b-2 font-medium text-sm">
                    ภาพรวม
                </a>
                <a href="?type=assets" 
                   class="<?php echo $report_type === 'assets' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?> whitespace-nowrap py-2 px-1 border-b-2 font-medium text-sm">
                    รายงานทรัพสิน
                </a>
                <a href="?type=transactions" 
                   class="<?php echo $report_type === 'transactions' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?> whitespace-nowrap py-2 px-1 border-b-2 font-medium text-sm">
                    รายงานการเบิก-คืน
                </a>
                <a href="?type=storage" 
                   class="<?php echo $report_type === 'storage' ? 'border-indigo-500 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?> whitespace-nowrap py-2 px-1 border-b-2 font-medium text-sm">
                    รายงานการจัดเก็บ
                </a>
            </nav>
        </div>
    </div>

    <?php if ($report_type === 'overview'): ?>
    <!-- รายงานภาพรวม -->
    <?php
    // สถิติทั่วไป
    $stmt = $db->query("SELECT COUNT(*) as total FROM assets");
    $total_assets = $stmt->fetch()['total'];

    $stmt = $db->query("SELECT COUNT(*) as total FROM assets WHERE status = 'in_use'");
    $in_use_assets = $stmt->fetch()['total'];

    $stmt = $db->query("SELECT COUNT(*) as total FROM assets WHERE status = 'available'");
    $available_assets = $stmt->fetch()['total'];

    $stmt = $db->query("SELECT COUNT(*) as total FROM assets WHERE status = 'maintenance'");
    $maintenance_assets = $stmt->fetch()['total'];

    // ทรัพสินแยกตามประเภท
    $stmt = $db->prepare("
        SELECT at.name as type_name, 
               COUNT(a.id) as total,
               SUM(CASE WHEN a.status = 'available' THEN 1 ELSE 0 END) as available,
               SUM(CASE WHEN a.status = 'in_use' THEN 1 ELSE 0 END) as in_use,
               SUM(CASE WHEN a.status = 'maintenance' THEN 1 ELSE 0 END) as maintenance
        FROM asset_types at
        LEFT JOIN assets a ON at.id = a.asset_type_id
        GROUP BY at.id, at.name
        ORDER BY total DESC
    ");
    $stmt->execute();
    $assets_by_type = $stmt->fetchAll();

    // การเบิกในเดือนนี้
    $stmt = $db->prepare("
        SELECT COUNT(*) as total 
        FROM asset_transactions 
        WHERE transaction_type = 'checkout' 
        AND MONTH(checkout_date) = MONTH(CURRENT_DATE()) 
        AND YEAR(checkout_date) = YEAR(CURRENT_DATE())
    ");
    $stmt->execute();
    $monthly_checkouts = $stmt->fetch()['total'];

    // การคืนในเดือนนี้
    $stmt = $db->prepare("
        SELECT COUNT(*) as total 
        FROM asset_transactions 
        WHERE transaction_type = 'checkout' 
        AND actual_return_date IS NOT NULL
        AND MONTH(actual_return_date) = MONTH(CURRENT_DATE()) 
        AND YEAR(actual_return_date) = YEAR(CURRENT_DATE())
    ");
    $stmt->execute();
    $monthly_returns = $stmt->fetch()['total'];
    ?>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <div class="bg-white rounded-lg shadow-sm p-6 border-l-4 border-blue-500">
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    <i class="fas fa-desktop text-blue-600 text-2xl"></i>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-600">ทรัพสินทั้งหมด</p>
                    <p class="text-2xl font-bold text-gray-900"><?php echo number_format($total_assets); ?></p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6 border-l-4 border-green-500">
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    <i class="fas fa-check-circle text-green-600 text-2xl"></i>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-600">ทรัพสินว่าง</p>
                    <p class="text-2xl font-bold text-gray-900"><?php echo number_format($available_assets); ?></p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6 border-l-4 border-yellow-500">
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    <i class="fas fa-user text-yellow-600 text-2xl"></i>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-600">กำลังใช้งาน</p>
                    <p class="text-2xl font-bold text-gray-900"><?php echo number_format($in_use_assets); ?></p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6 border-l-4 border-red-500">
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    <i class="fas fa-tools text-red-600 text-2xl"></i>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-600">ซ่อมบำรุง</p>
                    <p class="text-2xl font-bold text-gray-900"><?php echo number_format($maintenance_assets); ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- สถิติการเบิก-คืนเดือนนี้ -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="bg-white rounded-lg shadow-sm p-6">
            <h3 class="text-lg font-medium text-gray-900 mb-4">การเบิก-คืนเดือนนี้</h3>
            <div class="space-y-4">
                <div class="flex justify-between items-center">
                    <span class="text-sm text-gray-600">การเบิกทรัพสิน</span>
                    <span class="text-2xl font-bold text-green-600"><?php echo number_format($monthly_checkouts); ?></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-sm text-gray-600">การคืนทรัพสิน</span>
                    <span class="text-2xl font-bold text-blue-600"><?php echo number_format($monthly_returns); ?></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-sm text-gray-600">คงค้าง (ยังไม่คืน)</span>
                    <span class="text-2xl font-bold text-orange-600"><?php echo number_format($monthly_checkouts - $monthly_returns); ?></span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm p-6">
            <h3 class="text-lg font-medium text-gray-900 mb-4">ทรัพสินแยกตามประเภท</h3>
            <div class="space-y-3">
                <?php foreach ($assets_by_type as $type): ?>
                <?php if ($type['total'] > 0): ?>
                <div class="flex justify-between items-center">
                    <span class="text-sm text-gray-600"><?php echo htmlspecialchars($type['type_name']); ?></span>
                    <div class="flex space-x-2 text-xs">
                        <span class="bg-green-100 text-green-800 px-2 py-1 rounded"><?php echo $type['available']; ?> ว่าง</span>
                        <span class="bg-blue-100 text-blue-800 px-2 py-1 rounded"><?php echo $type['in_use']; ?> ใช้</span>
                        <?php if ($type['maintenance'] > 0): ?>
                        <span class="bg-red-100 text-red-800 px-2 py-1 rounded"><?php echo $type['maintenance']; ?> ซ่อม</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <?php elseif ($report_type === 'assets'): ?>
    <!-- รายงานทรัพสิน -->
    <?php
    $stmt = $db->prepare("
        SELECT a.asset_code, a.asset_name, at.name as type_name, a.brand, a.model, 
               a.serial_number, a.purchase_date, a.purchase_price, a.status,
               sc.cabinet_name, ss.slot_name
        FROM assets a
        LEFT JOIN asset_types at ON a.asset_type_id = at.id
        LEFT JOIN storage_cabinets sc ON a.current_location_cabinet_id = sc.id
        LEFT JOIN storage_slots ss ON a.current_location_slot_id = ss.id
        ORDER BY a.asset_code
    ");
    $stmt->execute();
    $assets = $stmt->fetchAll();
    ?>

    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-medium text-gray-900">รายงานทรัพสินทั้งหมด</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">รหัส</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ชื่อทรัพสิน</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ประเภท</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ยี่ห้อ/รุ่น</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">S/N</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">วันที่ซื้อ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ราคา</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ตำแหน่ง</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">สถานะ</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($assets as $asset): ?>
                    <tr>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                            <?php echo htmlspecialchars($asset['asset_code']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo htmlspecialchars($asset['asset_name']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo htmlspecialchars($asset['type_name']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo htmlspecialchars($asset['brand'] . ' ' . $asset['model']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo htmlspecialchars($asset['serial_number']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo formatDate($asset['purchase_date']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo formatCurrency($asset['purchase_price']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php if ($asset['cabinet_name']): ?>
                            <?php echo htmlspecialchars($asset['cabinet_name'] . ' - ' . $asset['slot_name']); ?>
                            <?php else: ?>
                            -
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <?php
                            $status_colors = [
                                'available' => 'bg-green-100 text-green-800',
                                'in_use' => 'bg-blue-100 text-blue-800',
                                'maintenance' => 'bg-yellow-100 text-yellow-800',
                                'disposed' => 'bg-red-100 text-red-800'
                            ];
                            $status_labels = [
                                'available' => 'ว่าง',
                                'in_use' => 'ใช้งาน',
                                'maintenance' => 'ซ่อม',
                                'disposed' => 'จำหน่าย'
                            ];
                            ?>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $status_colors[$asset['status']]; ?>">
                                <?php echo $status_labels[$asset['status']]; ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif ($report_type === 'transactions'): ?>
    <!-- รายงานการเบิก-คืน -->
    <?php
    $stmt = $db->prepare("
        SELECT at.*, a.asset_code, a.asset_name, atype.name as type_name, d.dept_name
        FROM asset_transactions at
        JOIN assets a ON at.asset_id = a.id
        LEFT JOIN asset_types atype ON a.asset_type_id = atype.id
        LEFT JOIN departments d ON at.department_id = d.id
        WHERE at.transaction_type = 'checkout'
        ORDER BY at.checkout_date DESC
        LIMIT 100
    ");
    $stmt->execute();
    $transactions = $stmt->fetchAll();
    ?>

    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-medium text-gray-900">รายงานการเบิก-คืนทรัพสิน</h3>
            <p class="text-sm text-gray-600">รายการ 100 ธุรกรรมล่าสุด</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ทรัพสิน</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ผู้เบิก</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">แผนก</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">วันที่เบิก</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">กำหนดคืน</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">วันที่คืน</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">สถานะ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">วัตถุประสงค์</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($transactions as $transaction): ?>
                    <tr>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($transaction['asset_code']); ?></div>
                            <div class="text-sm text-gray-500"><?php echo htmlspecialchars($transaction['asset_name']); ?></div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm text-gray-900"><?php echo htmlspecialchars($transaction['employee_name']); ?></div>
                            <?php if ($transaction['employee_id']): ?>
                            <div class="text-sm text-gray-500"><?php echo htmlspecialchars($transaction['employee_id']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo htmlspecialchars($transaction['dept_name']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo formatDate($transaction['checkout_date']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo formatDate($transaction['expected_return_date']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            <?php echo formatDate($transaction['actual_return_date']); ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <?php if ($transaction['actual_return_date']): ?>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                คืนแล้ว
                            </span>
                            <?php else: ?>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                ยังไม่คืน
                            </span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-500">
                            <?php echo htmlspecialchars($transaction['purpose']); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif ($report_type === 'storage'): ?>
    <!-- รายงานการจัดเก็บ -->
    <?php
    $stmt = $db->prepare("
        SELECT sc.cabinet_code, sc.cabinet_name, sc.location, sc.total_slots,
               COUNT(ss.id) as created_slots,
               SUM(CASE WHEN ss.is_occupied = 1 THEN 1 ELSE 0 END) as occupied_slots,
               SUM(CASE WHEN ss.is_occupied = 0 THEN 1 ELSE 0 END) as available_slots
        FROM storage_cabinets sc
        LEFT JOIN storage_slots ss ON sc.id = ss.cabinet_id
        GROUP BY sc.id
        ORDER BY sc.cabinet_code
    ");
    $stmt->execute();
    $cabinet_stats = $stmt->fetchAll();

    // รายละเอียดการจัดเก็บ
    $stmt = $db->prepare("
        SELECT sc.cabinet_name, ss.slot_name, a.asset_code, a.asset_name, at.name as type_name
        FROM storage_slots ss
        JOIN storage_cabinets sc ON ss.cabinet_id = sc.id
        LEFT JOIN assets a ON ss.id = a.current_location_slot_id
        LEFT JOIN asset_types at ON a.asset_type_id = at.id
        WHERE ss.is_occupied = 1
        ORDER BY sc.cabinet_code, ss.slot_number
    ");
    $stmt->execute();
    $storage_details = $stmt->fetchAll();
    ?>

    <div class="space-y-6">
        <!-- สรุปตู้จัดเก็บ -->
        <div class="bg-white rounded-lg shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-medium text-gray-900">สรุปการใช้งานตู้จัดเก็บ</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">รหัสตู้</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ชื่อตู้</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ตำแหน่ง</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ช่องทั้งหมด</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ช่องใช้งาน</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ช่องว่าง</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">% การใช้งาน</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($cabinet_stats as $cabinet): ?>
                        <?php
                        $usage_percentage = $cabinet['created_slots'] > 0 ? 
                            ($cabinet['occupied_slots'] / $cabinet['created_slots']) * 100 : 0;
                        ?>
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                <?php echo htmlspecialchars($cabinet['cabinet_code']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?php echo htmlspecialchars($cabinet['cabinet_name']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?php echo htmlspecialchars($cabinet['location']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?php echo number_format($cabinet['created_slots']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?php echo number_format($cabinet['occupied_slots']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?php echo number_format($cabinet['available_slots']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <div class="flex items-center">
                                    <div class="w-16 bg-gray-200 rounded-full h-2 mr-2">
                                        <div class="bg-indigo-600 h-2 rounded-full" style="width: <?php echo $usage_percentage; ?>%"></div>
                                    </div>
                                    <span><?php echo number_format($usage_percentage, 1); ?>%</span>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- รายละเอียดการจัดเก็บ -->
        <div class="bg-white rounded-lg shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-medium text-gray-900">รายละเอียดทรัพสินในตู้จัดเก็บ</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ตู้จัดเก็บ</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ช่อง</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">รหัสทรัพสิน</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ชื่อทรัพสิน</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">ประเภท</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($storage_details as $detail): ?>
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                <?php echo htmlspecialchars($detail['cabinet_name']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?php echo htmlspecialchars($detail['slot_name']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?php echo htmlspecialchars($detail['asset_code']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?php echo htmlspecialchars($detail['asset_name']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?php echo htmlspecialchars($detail['type_name']); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<style>
@media print {
    .no-print {
        display: none !important;
    }
    
    body {
        -webkit-print-color-adjust: exact;
    }
    
    .bg-gray-50 {
        background-color: #f9fafb !important;
    }
    
    .border {
        border: 1px solid #d1d5db !important;
    }
}
</style>

<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
