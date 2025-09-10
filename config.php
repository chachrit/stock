<?php
// ไฟล์เชื่อมต่อฐานข้อมูล
class Database {
    private $host = 'localhost';
    private $db_name = 'it_asset_management';
    private $username = 'root';
    private $password = '';
    private $conn = null;

    public function getConnection() {
        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=utf8",
                $this->username,
                $this->password
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        } catch(PDOException $e) {
            echo "Connection Error: " . $e->getMessage();
            return null;
        }
        return $this->conn;
    }
}

// ฟังก์ชันช่วยเหลือ
function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

function formatDate($date) {
    if (empty($date)) return '-';
    return date('d/m/Y', strtotime($date));
}

function formatDateTime($datetime) {
    if (empty($datetime)) return '-';
    return date('d/m/Y H:i', strtotime($datetime));
}

function formatCurrency($amount) {
    if (empty($amount)) return '-';
    return number_format($amount, 2) . ' บาท';
}

// เริ่มต้น session
session_start();

// ตรวจสอบการล็อกอิน
function checkLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit();
    }
}

function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function canEdit() {
    return isset($_SESSION['role']) && in_array($_SESSION['role'], ['admin', 'staff']);
}
?>
