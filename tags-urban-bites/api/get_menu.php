<?php
// api/get_menu.php
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors, we want clean JSON

require_once '../config/app_config.php';

// Set JSON header
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-cache, must-revalidate');

try {
    // Get database connection - using $conn (not $pdo)
    $conn = getDB();
    
    if (!$conn) {
        throw new Exception('Database connection failed');
    }
    
    // Check which column name is used for availability
    $columns = $conn->query("SHOW COLUMNS FROM menu_items");
    $columnNames = [];
    while ($col = $columns->fetch(PDO::FETCH_ASSOC)) {
        $columnNames[] = $col['Field'];
    }
    
    // Determine correct column names
    $availableCol = in_array('available', $columnNames) ? 'available' : 
                   (in_array('is_available', $columnNames) ? 'is_available' : '1');
    
    // Build query based on actual columns
    $query = "SELECT id, name, description, price, category";
    
    // Add image if column exists
    if (in_array('image_url', $columnNames)) {
        $query .= ", image_url";
    } elseif (in_array('image', $columnNames)) {
        $query .= ", image as image_url";
    }
    
    // Add availability filter if column exists
    if ($availableCol != '1') {
        $query .= " FROM menu_items WHERE $availableCol = 1";
    } else {
        $query .= " FROM menu_items";
    }
    
    $query .= " ORDER BY 
                CASE category
                    WHEN 'Chapati' THEN 1
                    WHEN 'Chicken' THEN 2
                    WHEN 'Fries' THEN 3
                    WHEN 'Smokies' THEN 4
                    WHEN 'Pilau' THEN 5
                    WHEN 'Samosas' THEN 6
                    WHEN 'Smocha' THEN 7
                    WHEN 'Viazi Karai' THEN 8
                    WHEN 'Doughnuts' THEN 9
                    WHEN 'Boiled Eggs' THEN 10
                    WHEN 'Mahamri' THEN 11
                    WHEN 'Beverages' THEN 12
                    WHEN 'Meals' THEN 13
                    ELSE 14
                END,
                name ASC";
    
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format the items
    foreach ($items as &$item) {
        $item['price'] = floatval($item['price']);
        $item['formatted_price'] = 'KES ' . number_format($item['price'], 2);
    }
    
    // Return success response
    echo json_encode([
        'success' => true,
        'items' => $items,
        'count' => count($items),
        'message' => 'Menu loaded successfully'
    ]);
    
} catch (PDOException $e) {
    error_log("Menu API PDO Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Database error',
        'message' => $e->getMessage(),
        'items' => [],
        'count' => 0
    ]);
} catch (Exception $e) {
    error_log("Menu API Error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => 'Failed to load menu',
        'message' => $e->getMessage(),
        'items' => [],
        'count' => 0
    ]);
}
?>