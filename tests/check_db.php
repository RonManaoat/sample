<?php
try {
    $pdo = new PDO('mysql:host=localhost;dbname=civiclens;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    echo "DB OK\n";
    
    // Check if shared_cards table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'shared_cards'");
    if ($stmt->rowCount() > 0) {
        echo "TABLE shared_cards EXISTS\n";
    } else {
        echo "TABLE shared_cards MISSING\n";
    }
} catch (Exception $e) {
    echo "DB FAIL: " . $e->getMessage() . "\n";
}
