<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$job_id = isset($_GET['job_id']) ? (int)$_GET['job_id'] : 0;
if ($job_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid Job ID']);
    exit;
}

$filePath = __DIR__ . "/publish_status_{$job_id}.json";
if (file_exists($filePath)) {
    echo file_get_contents($filePath);
} else {
    echo json_encode(['stage' => 0, 'subtext' => 'Ready to begin...']);
}
