<?php
session_start();
require_once 'db_connect.php'; // Siguraduhin na tama ang pangalan ng connection file mo

// 1. Security Check: Dapat Admin lang ang pwedeng mag-approve
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Admin') {
    die("Unauthorized access.");
}

// 2. Kunin ang ID mula sa URL
if (isset($_GET['id'])) {
    $id = $_GET['id'];
    
    try {
        // 3. I-update ang status sa database
        // Ginagamit natin ang column na 'is_approved' base sa iyong logic
        $stmt = $pdo->prepare("UPDATE items SET is_approved = 1 WHERE id = ?");
        $stmt->execute([$id]);
        
        // 4. I-redirect pabalik sa approvals page pagkatapos
        header("Location: dashboard.php?page=approvals&status=success");
        exit();
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage();
    }
} else {
    header("Location: dashboard.php?page=approvals");
    exit();
}