<?php
session_start();
require '../db_connect.php';
require '../includes/hirelock_schema_helpers.php';

// // Only allow AJAX requests
// if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) != 'xmlhttprequest') {
//     header('HTTP/1.0 403 Forbidden');
//     exit;
// }

// Only HR users can access this
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'hr') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Get category from request
$category = isset($_GET['category']) ? trim($_GET['category']) : '';
$job_id = isset($_GET['job_id']) ? (int) $_GET['job_id'] : 0;

if (empty($category)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Category is required']);
    exit;
}

// Get skills for the selected category
$catalog = hirelock_skill_catalog();
$skills = $catalog[$category] ?? [];

// If we have a job ID, also get custom skills that were added for this job and category
if ($job_id > 0) {
    $stmt2 = $conn->prepare("SELECT skills, job_category FROM job_postings WHERE id = ?");
    $stmt2->bind_param("i", $job_id);
    $stmt2->execute();
    $row2 = $stmt2->get_result()->fetch_assoc();

    if ($row2 && ($row2['job_category'] ?? '') === $category) {
        foreach (hirelock_parse_skills($row2['skills'] ?? '') as $skill_name) {
            if (!in_array($skill_name, $skills, true)) {
                $skills[] = $skill_name;
            }
        }
    }
    $stmt2->close();
}

// Remove duplicates and sort
$skills = array_unique($skills);
sort($skills);

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'category' => $category,
    'skills' => $skills,
    'count' => count($skills)
]);
?>
