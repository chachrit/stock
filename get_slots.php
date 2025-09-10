<?php
require_once 'config.php';

header('Content-Type: application/json');

if (!isset($_GET['cabinet_id'])) {
    echo json_encode([]);
    exit;
}

$database = new Database();
$db = $database->getConnection();

$cabinet_id = $_GET['cabinet_id'];

$stmt = $db->prepare("
    SELECT id, slot_number, slot_name, is_occupied 
    FROM storage_slots 
    WHERE cabinet_id = ? 
    ORDER BY slot_number
");
$stmt->execute([$cabinet_id]);
$slots = $stmt->fetchAll();

echo json_encode($slots);
?>
