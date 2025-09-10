<?php
header('Content-Type: application/json');
header('Cache-Control: no-cache, must-revalidate');

require_once 'config.php';

try {
    $database = new Database();
    $db = $database->getConnection();
    
    if (!isset($_GET['location_id']) || empty($_GET['location_id'])) {
        echo json_encode([]);
        exit;
    }
    
    $location_id = (int)$_GET['location_id'];
    
    $stmt = $db->prepare("
        SELECT id, name, description 
        FROM storage_cabinets 
        WHERE location_id = ? 
        ORDER BY name
    ");
    
    $stmt->execute([$location_id]);
    $storage_cabinets = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($storage_cabinets);
    
} catch (Exception $e) {
    error_log("Error in get_storage.php: " . $e->getMessage());
    echo json_encode([]);
}
?>
