<?php
// ไฟล์สำหรับสร้างรหัสผ่านและแก้ไขปัญหาการล็อกอิน
require_once 'config.php';

$database = new Database();
$db = $database->getConnection();

if (!$db) {
    die("ไม่สามารถเชื่อมต่อฐานข้อมูลได้");
}

// สร้างรหัสผ่านใหม่สำหรับ admin
$username = 'admin';
$password = 'admin123';
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

echo "<h2>แก้ไขปัญหาการล็อกอิน</h2>";
echo "<p><strong>Username:</strong> $username</p>";
echo "<p><strong>Password:</strong> $password</p>";
echo "<p><strong>Hashed Password:</strong> $hashed_password</p>";

// ตรวจสอบว่ามีผู้ใช้ admin หรือไม่
$stmt = $db->prepare("SELECT id, username, password FROM users WHERE username = ?");
$stmt->execute([$username]);
$user = $stmt->fetch();

if ($user) {
    echo "<h3>ข้อมูลผู้ใช้ปัจจุบัน:</h3>";
    echo "<p>ID: " . $user['id'] . "</p>";
    echo "<p>Username: " . $user['username'] . "</p>";
    echo "<p>Password Hash: " . $user['password'] . "</p>";
    
    // อัพเดทรหัสผ่านใหม่
    $stmt = $db->prepare("UPDATE users SET password = ? WHERE username = ?");
    $result = $stmt->execute([$hashed_password, $username]);
    
    if ($result) {
        echo "<div style='color: green; font-weight: bold; margin-top: 20px;'>";
        echo "✅ อัพเดทรหัสผ่านสำเร็จ!<br>";
        echo "ตอนนี้คุณสามารถล็อกอินด้วย:<br>";
        echo "Username: <strong>admin</strong><br>";
        echo "Password: <strong>admin123</strong>";
        echo "</div>";
        
        // ทดสอบการล็อกอิน
        echo "<h3>ทดสอบการล็อกอิน:</h3>";
        $stmt = $db->prepare("SELECT id, username, password, full_name, role FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $test_user = $stmt->fetch();
        
        if ($test_user && password_verify($password, $test_user['password'])) {
            echo "<div style='color: green;'>✅ ทดสอบการล็อกอินสำเร็จ!</div>";
        } else {
            echo "<div style='color: red;'>❌ ทดสอบการล็อกอินไม่สำเร็จ</div>";
        }
    } else {
        echo "<div style='color: red;'>❌ ไม่สามารถอัพเดทรหัสผ่านได้</div>";
    }
} else {
    echo "<h3>ไม่พบผู้ใช้ admin - สร้างใหม่</h3>";
    
    $stmt = $db->prepare("INSERT INTO users (username, password, full_name, email, role) VALUES (?, ?, ?, ?, ?)");
    $result = $stmt->execute([$username, $hashed_password, 'ผู้ดูแลระบบ', 'admin@company.com', 'admin']);
    
    if ($result) {
        echo "<div style='color: green; font-weight: bold;'>";
        echo "✅ สร้างผู้ใช้ admin ใหม่สำเร็จ!<br>";
        echo "Username: <strong>admin</strong><br>";
        echo "Password: <strong>admin123</strong>";
        echo "</div>";
    } else {
        echo "<div style='color: red;'>❌ ไม่สามารถสร้างผู้ใช้ได้</div>";
    }
}

echo "<div style='margin-top: 30px; padding: 20px; background-color: #f0f8ff; border: 1px solid #ccc;'>";
echo "<h3>คำแนะนำ:</h3>";
echo "<ol>";
echo "<li>ลองล็อกอินที่ <a href='login.php'>หน้าล็อกอิน</a> ด้วย admin / admin123</li>";
echo "<li>หากยังไม่ได้ ให้ล้าง Cache เบราว์เซอร์</li>";
echo "<li>ตรวจสอบการเชื่อมต่อฐานข้อมูลในไฟล์ config.php</li>";
echo "<li>หลังจากล็อกอินได้แล้ว สามารถลบไฟล์นี้ได้</li>";
echo "</ol>";
echo "</div>";

// แสดงข้อมูลการเชื่อมต่อฐานข้อมูล
echo "<h3>ข้อมูลการเชื่อมต่อฐานข้อมูล:</h3>";
echo "<p>Host: localhost</p>";
echo "<p>Database: it_asset_management</p>";
echo "<p>Username: root</p>";
echo "<p>Password: (ว่าง)</p>";

// ทดสอบฐานข้อมูล
try {
    $stmt = $db->query("SELECT COUNT(*) as count FROM users");
    $count = $stmt->fetch()['count'];
    echo "<p>จำนวนผู้ใช้ในระบบ: <strong>$count</strong></p>";
} catch (Exception $e) {
    echo "<p style='color: red;'>ข้อผิดพลาดฐานข้อมูล: " . $e->getMessage() . "</p>";
}
?>

<style>
body {
    font-family: Arial, sans-serif;
    max-width: 800px;
    margin: 0 auto;
    padding: 20px;
    background-color: #f5f5f5;
}

div {
    margin: 10px 0;
    padding: 10px;
    border-radius: 5px;
}

h2, h3 {
    color: #333;
}

a {
    color: #007cba;
    text-decoration: none;
}

a:hover {
    text-decoration: underline;
}
</style>
